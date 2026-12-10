<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Damage;
use App\Models\Dispatch;
use App\Models\EquipmentReturn;
use App\Models\InventoryBalance;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Project;
use App\Models\RentalPeriod;
use App\Models\Transfer;
use App\Services\RentalCalculationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    private const BILLED = ['POSTED', 'PART_PAID', 'PAID'];

    public function __construct(private RentalCalculationService $rentals) {}

    /** Everything the dashboard shows, in one request. */
    public function stats(Request $request): JsonResponse
    {
        if ($request->user()->isOperationsOnly()) {
            return response()->json(['message' => 'Use the operations dashboard.'], 403);
        }

        $today = today();
        $monthStart = $today->copy()->startOfMonth();
        $openPeriods = $this->openPeriodsWithRunningRent($today);

        $customers = $this->customerOutstanding($openPeriods);
        $atSites = (float) InventoryBalance::where('location_type', 'PROJECT')->sum('quantity_on_hand');
        $inWarehouse = (float) InventoryBalance::where('location_type', 'WAREHOUSE')->sum('quantity_on_hand');

        return response()->json([
            'kpis' => [
                'outstanding' => round($customers->sum('outstanding'), 2),
                'outstanding_customers' => $customers->where('outstanding', '>', 0)->count(),
                'running_rent' => round($openPeriods->sum('running_rent'), 2),
                'billed_this_month' => (float) Invoice::whereIn('status', self::BILLED)->whereDate('invoice_date', '>=', $monthStart)->sum('grand_total'),
                'collected_this_month' => (float) Payment::where('status', 'POSTED')->whereDate('payment_date', '>=', $monthStart)->sum('amount'),
                'equipment_at_sites' => $atSites,
                'warehouse_stock' => $inWarehouse,
                'utilisation' => $atSites + $inWarehouse > 0 ? round($atSites / ($atSites + $inWarehouse) * 100, 1) : 0,
                'active_projects' => Project::whereIn('status', ['ACTIVE', 'CLOSURE_IN_PROGRESS'])->count(),
                'sites_with_equipment' => $openPeriods->pluck('project_id')->unique()->count(),
                'dispatches_this_month' => Dispatch::where('status', 'POSTED')->whereDate('dispatch_date', '>=', $monthStart)->count(),
                'returns_this_month' => EquipmentReturn::where('status', 'POSTED')->whereDate('return_date', '>=', $monthStart)->count(),
            ],
            'customers' => $customers->values(),
            'top_items' => $this->topItems((int) $request->query('days', 90)),
            'sites' => $this->sites($openPeriods),
            'low_stock' => $this->lowStock(),
            'recent' => $this->recentActivity(),
        ]);
    }

    /**
     * The Operations User's dashboard: no money, just what is out at sites and for how long,
     * so long-running equipment can be followed up for return.
     */
    public function operations(): JsonResponse
    {
        $today = today();
        $monthStart = $today->copy()->startOfMonth();

        $running = RentalPeriod::where('status', 'OPEN')->whereNull('rental_end_date')
            ->with(['customer:id,name,phone', 'project:id,name,code', 'product:id,name,code,unit_of_measure',
                'sourceDispatchDetail:id,dispatch_id,expected_return_date', 'sourceDispatchDetail.dispatch:id,dispatch_number'])
            ->get()
            ->map(fn (RentalPeriod $p) => [
                'id' => $p->id,
                'customer' => $p->customer?->only(['id', 'name', 'phone']),
                'project' => $p->project?->only(['id', 'name', 'code']),
                'product' => $p->product?->only(['id', 'name', 'code', 'unit_of_measure']),
                'quantity' => (float) $p->quantity,
                'start' => $p->rental_start_date->toDateString(),
                'days' => max(1, $this->rentals->calculateDays($p->rental_start_date->toDateString(), $today->toDateString())),
                'dispatch' => $p->sourceDispatchDetail?->dispatch?->only(['id', 'dispatch_number']),
                'expected_return_date' => $p->sourceDispatchDetail?->expected_return_date?->toDateString(),
                // Days past the expected return date; 0 when not yet due or no date was given.
                'overdue_days' => $p->sourceDispatchDetail?->expected_return_date?->lt($today)
                    ? (int) $p->sourceDispatchDetail->expected_return_date->diffInDays($today)
                    : 0,
            ])
            ->sortByDesc('days')
            ->values();

        return response()->json([
            'kpis' => [
                'equipment_at_sites' => (float) InventoryBalance::where('location_type', 'PROJECT')->sum('quantity_on_hand'),
                'sites_with_equipment' => $running->pluck('project.id')->unique()->count(),
                'dispatches_this_month' => Dispatch::where('status', 'POSTED')->whereDate('dispatch_date', '>=', $monthStart)->count(),
                'returns_this_month' => EquipmentReturn::where('status', 'POSTED')->whereDate('return_date', '>=', $monthStart)->count(),
            ],
            'running' => $running,
            'recent_dispatches' => Dispatch::with(['customer:id,name', 'project:id,name'])
                ->withSum('dispatchDetails as quantity', 'quantity')->withCount('dispatchDetails as lines')
                ->where('status', 'POSTED')->latest('dispatch_date')->latest('id')->take(6)
                ->get(['id', 'dispatch_number', 'dispatch_date', 'customer_id', 'project_id', 'status', 'is_verified'])
                ->map(fn (Dispatch $d) => $this->recentMovement($d->id, $d->dispatch_number, $d->dispatch_date, $d, $d->is_verified)),
            'recent_returns' => EquipmentReturn::with(['customer:id,name', 'project:id,name'])
                ->withSum('returnDetails as quantity', 'quantity_returned')->withCount('returnDetails as lines')
                ->where('status', 'POSTED')->latest('return_date')->latest('id')->take(6)
                ->get(['id', 'return_number', 'return_date', 'customer_id', 'project_id', 'status', 'is_verified'])
                ->map(fn (EquipmentReturn $r) => $this->recentMovement($r->id, $r->return_number, $r->return_date, $r, $r->is_verified)),
        ]);
    }

    /**
     * One row of the operations dashboard's recent dispatches / returns.
     *
     * @return array<string, mixed>
     */
    private function recentMovement(int $id, string $number, Carbon $date, Dispatch|EquipmentReturn $doc, bool $verified): array
    {
        return [
            'id' => $id,
            'number' => $number,
            'date' => $date->toDateString(),
            'customer' => $doc->customer?->name,
            'project' => $doc->project?->name,
            'quantity' => (float) $doc->quantity,
            'lines' => (int) $doc->lines,
            'status' => $doc->status,
            'is_verified' => $verified,
        ];
    }

    /** Open rental periods with the rent they have earned so far at standard rates (incl. tax). */
    private function openPeriodsWithRunningRent(Carbon $today): Collection
    {
        return RentalPeriod::where('status', 'OPEN')->whereNull('rental_end_date')
            ->get(['id', 'customer_id', 'project_id', 'product_id', 'quantity', 'rental_start_date', 'minimum_rental_days_snapshot',
                'minimum_rental_amount_snapshot', 'addon_amount_per_day_snapshot', 'tax_rate_snapshot'])
            ->map(function (RentalPeriod $p) use ($today) {
                $start = Carbon::parse($p->rental_start_date);
                $days = max(1, $this->rentals->calculateDays($start->toDateString(), $today->toDateString()));
                $unit = $this->rentals->calculateUnitAmount($days, (float) $p->minimum_rental_days_snapshot,
                    (float) $p->minimum_rental_amount_snapshot, (float) $p->addon_amount_per_day_snapshot);
                $rent = (float) $p->quantity * $unit * (1 + (float) $p->tax_rate_snapshot / 100);

                return [
                    'customer_id' => $p->customer_id,
                    'project_id' => $p->project_id,
                    'product_id' => $p->product_id,
                    'quantity' => (float) $p->quantity,
                    'start' => $start->toDateString(),
                    'running_rent' => round($rent, 2),
                ];
            });
    }

    /** Per customer: unpaid invoices, rent still running at their sites, and equipment out. */
    private function customerOutstanding(Collection $openPeriods): Collection
    {
        $invoices = Invoice::whereIn('status', self::BILLED)
            ->get(['customer_id', 'grand_total', 'amount_paid', 'invoice_date'])
            ->groupBy('customer_id');
        $lastPayments = Payment::where('status', 'POSTED')->groupBy('customer_id')
            ->select('customer_id', DB::raw('MAX(payment_date) as last_payment'))->pluck('last_payment', 'customer_id');
        $rentByCustomer = $openPeriods->groupBy('customer_id');

        $ids = $invoices->keys()->merge($rentByCustomer->keys())->unique();

        return Customer::whereIn('id', $ids)->get(['id', 'name', 'code', 'phone'])
            ->map(function (Customer $c) use ($invoices, $rentByCustomer, $lastPayments) {
                $mine = $invoices->get($c->id, collect());
                $unpaid = $mine->filter(fn ($i) => (float) $i->grand_total - (float) $i->amount_paid > 0.005);
                $periods = $rentByCustomer->get($c->id, collect());
                $invoiced = (float) $mine->sum('grand_total');
                $paid = (float) $mine->sum('amount_paid');
                $oldestUnpaid = $unpaid->min('invoice_date');

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'code' => $c->code,
                    'phone' => $c->phone,
                    'invoiced' => round($invoiced, 2),
                    'paid' => round($paid, 2),
                    'outstanding' => round($invoiced - $paid, 2),
                    'unpaid_invoices' => $unpaid->count(),
                    'oldest_unpaid_days' => $oldestUnpaid ? (int) Carbon::parse($oldestUnpaid)->diffInDays(today()) : null,
                    'running_rent' => round($periods->sum('running_rent'), 2),
                    'quantity_at_sites' => $periods->sum('quantity'),
                    'sites' => $periods->pluck('project_id')->unique()->count(),
                    'last_payment' => isset($lastPayments[$c->id]) ? Carbon::parse($lastPayments[$c->id])->toDateString() : null,
                ];
            })
            ->filter(fn ($r) => $r['outstanding'] > 0.005 || $r['running_rent'] > 0)
            ->sortByDesc(fn ($r) => $r['outstanding'] + $r['running_rent'])
            ->values();
    }

    /** Most-used products over the last $days (0 = all time), by quantity dispatched. */
    private function topItems(int $days): Collection
    {
        $from = $days > 0 ? today()->subDays($days - 1)->toDateString() : null;

        $dispatched = DB::table('dispatch_details as dd')
            ->join('dispatches as d', 'd.id', '=', 'dd.dispatch_id')
            ->where('d.status', 'POSTED')
            ->when($from, fn ($q) => $q->whereDate('d.dispatch_date', '>=', $from))
            ->groupBy('dd.product_id')
            ->select('dd.product_id', DB::raw('SUM(dd.quantity) as quantity'), DB::raw('COUNT(DISTINCT d.id) as dispatches'),
                DB::raw('COUNT(DISTINCT d.customer_id) as customers'))
            ->orderByDesc('quantity')
            ->limit(8)
            ->get();

        if ($dispatched->isEmpty()) {
            return collect();
        }

        $ids = $dispatched->pluck('product_id');
        $products = Product::whereIn('id', $ids)->get(['id', 'name', 'code', 'unit_of_measure'])->keyBy('id');
        $balances = InventoryBalance::whereIn('product_id', $ids)
            ->groupBy('product_id', 'location_type')
            ->select('product_id', 'location_type', DB::raw('SUM(quantity_on_hand) as qty'))
            ->get()->groupBy('product_id');
        // A discount can sit on the invoice as a whole, so each line is scaled to the invoice's grand total.
        $lines = DB::table('invoice_details as idt')
            ->join('invoices as i', 'i.id', '=', 'idt.invoice_id')
            ->whereIn('i.status', self::BILLED)
            ->when($from, fn ($q) => $q->whereDate('i.invoice_date', '>=', $from))
            ->whereIn('idt.invoice_id', fn ($q) => $q->select('invoice_id')->from('invoice_details')->whereIn('product_id', $ids))
            ->get(['idt.invoice_id', 'idt.product_id', 'idt.total_amount', 'i.grand_total']);
        $lineTotals = $lines->groupBy('invoice_id')->map(fn ($l) => (float) $l->sum('total_amount'));
        $revenue = $lines->whereIn('product_id', $ids)->groupBy('product_id')->map(fn ($l) => $l->sum(
            fn ($line) => $lineTotals[$line->invoice_id] > 0
                ? (float) $line->total_amount * (float) $line->grand_total / $lineTotals[$line->invoice_id]
                : 0
        ));

        return $dispatched->map(function ($row) use ($products, $balances, $revenue) {
            $mine = $balances->get($row->product_id, collect());
            $atSites = (float) $mine->where('location_type', 'PROJECT')->sum('qty');
            $warehouse = (float) $mine->where('location_type', 'WAREHOUSE')->sum('qty');
            $product = $products->get($row->product_id);

            return [
                'id' => $row->product_id,
                'name' => $product?->name,
                'code' => $product?->code,
                'unit' => $product?->unit_of_measure,
                'dispatched' => (float) $row->quantity,
                'dispatches' => (int) $row->dispatches,
                'customers' => (int) $row->customers,
                'at_sites' => $atSites,
                'in_warehouse' => $warehouse,
                'utilisation' => $atSites + $warehouse > 0 ? round($atSites / ($atSites + $warehouse) * 100, 1) : 0,
                'revenue' => round((float) ($revenue[$row->product_id] ?? 0), 2),
            ];
        })->values();
    }

    /** Project sites currently holding equipment. */
    private function sites(Collection $openPeriods): Collection
    {
        $byProject = $openPeriods->groupBy('project_id');
        $projects = Project::with('customer:id,name')->whereIn('id', $byProject->keys())->get(['id', 'name', 'customer_id'])->keyBy('id');

        return $byProject->map(function (Collection $periods, $projectId) use ($projects) {
            $project = $projects->get($projectId);
            $since = $periods->min('start');

            return [
                'id' => (int) $projectId,
                'name' => $project?->name,
                'customer_id' => $project?->customer_id,
                'customer_name' => $project?->customer?->name,
                'quantity' => $periods->sum('quantity'),
                'items' => $periods->pluck('product_id')->unique()->count(),
                'since' => $since,
                'days' => (int) Carbon::parse($since)->diffInDays(today()) + 1,
                'running_rent' => round($periods->sum('running_rent'), 2),
            ];
        })->sortByDesc('running_rent')->values();
    }

    /** Products whose warehouse stock is gone or nearly gone (10% or less of what we own). */
    private function lowStock(): Collection
    {
        return InventoryBalance::groupBy('product_id')
            ->select('product_id',
                DB::raw("SUM(CASE WHEN location_type = 'WAREHOUSE' THEN quantity_on_hand ELSE 0 END) as warehouse"),
                DB::raw('SUM(quantity_on_hand) as total'))
            ->havingRaw('SUM(quantity_on_hand) > 0')
            ->havingRaw("SUM(CASE WHEN location_type = 'WAREHOUSE' THEN quantity_on_hand ELSE 0 END) <= SUM(quantity_on_hand) * 0.1")
            ->orderBy('warehouse')
            ->limit(6)
            ->get()
            ->map(function ($row) {
                $product = Product::find($row->product_id, ['id', 'name', 'code', 'unit_of_measure']);

                return [
                    'id' => $row->product_id,
                    'name' => $product?->name,
                    'code' => $product?->code,
                    'unit' => $product?->unit_of_measure,
                    'in_warehouse' => (float) $row->warehouse,
                    'total' => (float) $row->total,
                ];
            });
    }

    /** The latest posted documents of every kind, newest first. */
    private function recentActivity(): Collection
    {
        $take = 8;

        $items = collect()
            ->merge(Dispatch::with(['customer:id,name', 'project:id,name'])->withSum('dispatchDetails as quantity', 'quantity')
                ->where('status', 'POSTED')->latest('dispatch_date')->latest('id')->take($take)->get()
                ->map(fn ($d) => $this->activity('DISPATCH', $d->id, $d->dispatch_number, $d->dispatch_date, $d->customer?->name, $d->project?->name, null, (float) $d->quantity, $d->posted_at)))
            ->merge(EquipmentReturn::with(['customer:id,name', 'project:id,name'])
                ->where('status', 'POSTED')->latest('return_date')->latest('id')->take($take)->get()
                ->map(fn ($r) => $this->activity('RETURN', $r->id, $r->return_number, $r->return_date, $r->customer?->name, $r->project?->name, (float) $r->actual_amount, null, $r->posted_at)))
            ->merge(Transfer::with(['fromProject:id,name', 'toProject:id,name', 'fromCustomer:id,name'])
                ->where('status', 'POSTED')->latest('transfer_date')->latest('id')->take($take)->get()
                ->map(fn ($t) => $this->activity('TRANSFER', $t->id, $t->transfer_number, $t->transfer_date, $t->fromCustomer?->name,
                    trim(($t->fromProject?->name ?? '').' → '.($t->toProject?->name ?? '')), null, null, $t->posted_at)))
            ->merge(Damage::with(['customer:id,name', 'project:id,name'])
                ->where('status', 'POSTED')->latest('damage_date')->latest('id')->take($take)->get()
                ->map(fn ($d) => $this->activity('DAMAGE', $d->id, $d->damage_number, $d->damage_date, $d->customer?->name, $d->project?->name, (float) $d->total_amount, null, $d->posted_at)))
            ->merge(Payment::with('customer:id,name')
                ->where('status', 'POSTED')->latest('payment_date')->latest('id')->take($take)->get()
                ->map(fn ($p) => $this->activity('PAYMENT', $p->customer_id, $p->receipt_number, $p->payment_date, $p->customer?->name, $p->payment_method, (float) $p->amount, null, $p->posted_at ?? $p->created_at)));

        return $items->sortByDesc(fn ($a) => $a['date'].' '.$a['sort'])->take($take)->values()
            ->map(fn ($a) => collect($a)->except('sort')->all());
    }

    private function activity(string $type, int $id, ?string $number, $date, ?string $customer, ?string $detail, ?float $amount, ?float $quantity, $postedAt): array
    {
        return [
            'type' => $type,
            'id' => $id,
            'number' => $number,
            'date' => Carbon::parse($date)->toDateString(),
            'customer' => $customer,
            'detail' => $detail,
            'amount' => $amount,
            'quantity' => $quantity,
            'sort' => $postedAt ? Carbon::parse($postedAt)->format('H:i:s') : '00:00:00',
        ];
    }
}
