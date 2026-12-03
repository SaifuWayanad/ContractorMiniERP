<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Damage;
use App\Models\Dispatch;
use App\Models\EquipmentReturn;
use App\Models\InventoryBalance;
use App\Models\InventoryOpening;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductMovement;
use App\Models\Project;
use App\Models\RentalPeriod;
use App\Models\Transfer;
use App\Services\RentalCalculationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Everything about one product in one call: stock by location, where it is on rent now,
 * lifetime totals and its movement history.
 */
class ProductInsightController extends Controller
{
    private const BILLED = ['POSTED', 'PART_PAID', 'PAID'];

    /** @var array<class-string, array{type: string, number: string}> */
    private const DOCUMENTS = [
        Dispatch::class => ['type' => 'DISPATCH', 'number' => 'dispatch_number'],
        EquipmentReturn::class => ['type' => 'RETURN', 'number' => 'return_number'],
        Transfer::class => ['type' => 'TRANSFER', 'number' => 'transfer_number'],
        Damage::class => ['type' => 'DAMAGE', 'number' => 'damage_number'],
        InventoryOpening::class => ['type' => 'OPENING', 'number' => 'opening_number'],
    ];

    public function __construct(private readonly RentalCalculationService $rentals) {}

    public function show(Product $product): JsonResponse
    {
        $sites = $this->sites($product);
        $warehouses = $this->warehouses($product);
        $inWarehouse = (float) $warehouses->sum('quantity');
        $atSites = (float) $sites->sum('quantity');

        return response()->json([
            'stock' => [
                'in_warehouse' => $inWarehouse,
                'at_sites' => $atSites,
                'total' => $inWarehouse + $atSites,
                'value_at_cost' => $product->purchase_rate !== null ? round(($inWarehouse + $atSites) * (float) $product->purchase_rate, 2) : null,
                'utilisation' => $inWarehouse + $atSites > 0 ? round($atSites / ($inWarehouse + $atSites) * 100, 1) : 0,
                'warehouses' => $warehouses,
            ],
            'sites' => $sites,
            'lifetime' => $this->lifetime($product, $sites),
            'history' => $this->history($product),
        ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function warehouses(Product $product): Collection
    {
        $balances = InventoryBalance::where('product_id', $product->id)
            ->where('location_type', 'WAREHOUSE')
            ->where('quantity_on_hand', '>', 0)
            ->get(['location_id', 'quantity_on_hand', 'quantity_reserved']);
        $locations = Location::whereIn('id', $balances->pluck('location_id'))->get(['id', 'code', 'name'])->keyBy('id');

        return $balances->map(fn ($b) => [
            'location_id' => $b->location_id,
            'code' => $locations->get($b->location_id)?->code,
            'name' => $locations->get($b->location_id)?->name ?? 'Unknown location',
            'quantity' => (float) $b->quantity_on_hand,
            'reserved' => (float) $b->quantity_reserved,
        ])->sortByDesc('quantity')->values();
    }

    /**
     * Open rentals grouped by project, with the rent they have run up so far (excl. tax).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function sites(Product $product): Collection
    {
        $today = today();
        $periods = RentalPeriod::with(['project:id,code,name,site_address,status', 'customer:id,name', 'sourceDispatchDetail:id,dispatch_id,expected_return_date', 'sourceDispatchDetail.dispatch:id,dispatch_number'])
            ->where('product_id', $product->id)
            ->where('status', 'OPEN')
            ->whereNull('rental_end_date')
            ->get();

        return $periods->groupBy('project_id')->map(function (Collection $rows) use ($today) {
            $first = $rows->first();
            $start = Carbon::parse($rows->min('rental_start_date'));
            $expected = $rows->map(fn ($r) => $r->sourceDispatchDetail?->expected_return_date)->filter()->min();

            return [
                'project_id' => $first->project_id,
                'project_code' => $first->project?->code,
                'project_name' => $first->project?->name,
                'site_address' => $first->project?->site_address,
                'customer_id' => $first->customer_id,
                'customer_name' => $first->customer?->name,
                'quantity' => (float) $rows->sum('quantity'),
                'since' => $start->toDateString(),
                'days_on_rent' => max(1, $this->rentals->calculateDays($start->toDateString(), $today->toDateString())),
                'expected_return_date' => $expected ? Carbon::parse($expected)->toDateString() : null,
                'is_overdue' => $expected !== null && Carbon::parse($expected)->lt($today),
                'running_rent' => round($rows->sum(fn ($r) => $this->runningRent($r, $today)), 2),
                'dispatches' => $rows->map(fn ($r) => $r->sourceDispatchDetail?->dispatch)->filter()->unique('id')
                    ->map(fn ($d) => ['id' => $d->id, 'number' => $d->dispatch_number])->values(),
            ];
        })->sortByDesc('quantity')->values();
    }

    private function runningRent(RentalPeriod $period, Carbon $today): float
    {
        $days = max(1, $this->rentals->calculateDays($period->rental_start_date, $today->toDateString()));
        $unit = $this->rentals->calculateUnitAmount($days, (float) $period->minimum_rental_days_snapshot,
            (float) $period->minimum_rental_amount_snapshot, (float) $period->addon_amount_per_day_snapshot);

        return (float) $period->quantity * $unit;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $sites
     * @return array<string, float|int>
     */
    private function lifetime(Product $product, Collection $sites): array
    {
        $dispatched = DB::table('dispatch_details as dd')
            ->join('dispatches as d', 'd.id', '=', 'dd.dispatch_id')
            ->where('d.status', 'POSTED')->where('dd.product_id', $product->id)
            ->selectRaw('COALESCE(SUM(dd.quantity), 0) as quantity, COUNT(DISTINCT d.id) as dispatches, COUNT(DISTINCT d.customer_id) as customers, COUNT(DISTINCT d.project_id) as projects')
            ->first();

        $returned = DB::table('return_details as rd')->join('returns as r', 'r.id', '=', 'rd.return_id')
            ->where('r.status', 'POSTED')->where('rd.product_id', $product->id)->sum('rd.quantity_returned');
        $damaged = DB::table('damage_details as dd')->join('damages as d', 'd.id', '=', 'dd.damage_id')
            ->where('d.status', 'POSTED')->where('dd.product_id', $product->id)->sum('dd.quantity');
        $lost = DB::table('loss_details as ld')->join('losses as l', 'l.id', '=', 'ld.loss_id')
            ->where('l.status', 'POSTED')->where('ld.product_id', $product->id)->sum('ld.quantity_lost');

        return [
            'dispatches' => (int) $dispatched->dispatches,
            'dispatched_quantity' => (float) $dispatched->quantity,
            'returned_quantity' => (float) $returned,
            'damaged_quantity' => (float) $damaged,
            'lost_quantity' => (float) $lost,
            'customers' => (int) $dispatched->customers,
            'projects' => (int) $dispatched->projects,
            'billed' => $this->billed($product),
            'running_rent' => round((float) $sites->sum('running_rent'), 2),
        ];
    }

    /**
     * Invoiced amount for this product; invoice-level discounts are spread across lines pro rata.
     */
    private function billed(Product $product): float
    {
        $invoiceIds = DB::table('invoice_details')->where('product_id', $product->id)->distinct()->pluck('invoice_id');
        $lines = DB::table('invoice_details as idt')->join('invoices as i', 'i.id', '=', 'idt.invoice_id')
            ->whereIn('i.status', self::BILLED)->whereIn('idt.invoice_id', $invoiceIds)
            ->get(['idt.invoice_id', 'idt.product_id', 'idt.total_amount', 'i.grand_total']);
        $lineTotals = $lines->groupBy('invoice_id')->map(fn ($l) => (float) $l->sum('total_amount'));

        return round($lines->where('product_id', $product->id)->sum(fn ($line) => $lineTotals[$line->invoice_id] > 0
            ? (float) $line->total_amount * (float) $line->grand_total / $lineTotals[$line->invoice_id]
            : 0), 2);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function history(Product $product): Collection
    {
        $movements = ProductMovement::where('product_id', $product->id)
            ->where('status', 'POSTED')
            ->orderByDesc('movement_date')->orderByDesc('id')
            ->limit(100)
            ->get();

        $documents = $movements->groupBy('source_type')->flatMap(function (Collection $rows, string $class) {
            $config = self::DOCUMENTS[$class] ?? null;
            if (! $config) {
                return [];
            }

            return $class::whereIn('id', $rows->pluck('source_id')->unique())->get(['id', $config['number']])
                ->mapWithKeys(fn ($doc) => ["{$class}:{$doc->id}" => $doc]);
        });

        $projectIds = $movements->flatMap(fn ($m) => [
            $m->from_location_type === 'PROJECT' ? $m->from_location_id : null,
            $m->to_location_type === 'PROJECT' ? $m->to_location_id : null,
        ])->filter()->unique();
        $projects = Project::with('customer:id,name')->whereIn('id', $projectIds)->get(['id', 'code', 'name', 'customer_id'])->keyBy('id');
        $locationIds = $movements->flatMap(fn ($m) => [
            $m->from_location_type === 'WAREHOUSE' ? $m->from_location_id : null,
            $m->to_location_type === 'WAREHOUSE' ? $m->to_location_id : null,
        ])->filter()->unique();
        $locations = Location::whereIn('id', $locationIds)->get(['id', 'name'])->keyBy('id');

        $place = fn (?string $type, ?int $id) => match ($type) {
            'PROJECT' => $projects->get($id)?->name,
            'WAREHOUSE' => $locations->get($id)?->name,
            default => null,
        };

        return $movements->map(function (ProductMovement $m) use ($documents, $projects, $place) {
            $config = self::DOCUMENTS[$m->source_type] ?? null;
            $doc = $documents->get("{$m->source_type}:{$m->source_id}");
            $siteId = $m->to_location_type === 'PROJECT' ? $m->to_location_id : ($m->from_location_type === 'PROJECT' ? $m->from_location_id : null);

            return [
                'id' => $m->id,
                'date' => Carbon::parse($m->movement_date)->toDateString(),
                'movement_type' => $m->movement_type,
                'document_type' => $config['type'] ?? null,
                'document_id' => $m->source_id,
                'document_number' => $doc && $config ? $doc->{$config['number']} : null,
                'from' => $place($m->from_location_type, $m->from_location_id),
                'to' => $place($m->to_location_type, $m->to_location_id),
                'customer_name' => $siteId ? $projects->get($siteId)?->customer?->name : null,
                'quantity' => (float) $m->quantity,
            ];
        })->values();
    }
}
