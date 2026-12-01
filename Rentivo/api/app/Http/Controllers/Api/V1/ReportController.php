<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Damage;
use App\Models\InventoryBalance;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Loss;
use App\Models\ProductMovement;
use App\Models\Project;
use App\Models\ProjectClosure;
use App\Models\RentalPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Every report returns flat, display-ready rows: { data: [...], totals: {...} }.
 * Common filters: customer_id, project_id, product_id, from_date, to_date.
 */
class ReportController extends Controller
{
    private const BILLED = ['POSTED', 'PART_PAID', 'PAID'];

    /** Equipment currently out at project sites. */
    public function projectOutstanding(Request $request): JsonResponse
    {
        $balances = InventoryBalance::with('product:id,name,code,unit_of_measure')
            ->where('location_type', 'PROJECT')
            ->where('quantity_on_hand', '>', 0)
            ->when($request->project_id, fn ($q) => $q->where('location_id', $request->project_id))
            ->when($request->product_id, fn ($q) => $q->where('product_id', $request->product_id))
            ->when($request->customer_id, fn ($q) => $q->whereIn('location_id', Project::where('customer_id', $request->customer_id)->pluck('id')))
            ->get();

        $projects = Project::with('customer:id,name')->whereIn('id', $balances->pluck('location_id'))->get()->keyBy('id');
        $oldestOpen = RentalPeriod::where('status', 'OPEN')
            ->whereIn('project_id', $balances->pluck('location_id'))
            ->get(['project_id', 'product_id', 'rental_start_date'])
            ->groupBy(fn ($p) => $p->project_id.'-'.$p->product_id)
            ->map(fn ($g) => $g->min('rental_start_date'));

        $today = Carbon::today();
        $rows = $balances->map(function ($b) use ($projects, $oldestOpen, $today) {
            $project = $projects[$b->location_id] ?? null;
            $since = $oldestOpen[$b->location_id.'-'.$b->product_id] ?? null;

            return [
                'customer_name' => $project?->customer?->name,
                'project_name' => $project?->name,
                'product_name' => $b->product?->name,
                'product_code' => $b->product?->code,
                'unit' => $b->product?->unit_of_measure,
                'quantity' => (float) $b->quantity_on_hand,
                'out_since' => $since ? Carbon::parse($since)->toDateString() : null,
                'days_out' => $since ? (int) Carbon::parse($since)->diffInDays($today) + 1 : null,
            ];
        })->sortBy([['customer_name', 'asc'], ['project_name', 'asc'], ['product_name', 'asc']])->values();

        return $this->respond($rows, ['quantity']);
    }

    /** Equipment out, summarised per customer. */
    public function customerOutstanding(Request $request): JsonResponse
    {
        $balances = InventoryBalance::where('location_type', 'PROJECT')->where('quantity_on_hand', '>', 0)->get();
        $projects = Project::whereIn('id', $balances->pluck('location_id'))->get(['id', 'customer_id'])->keyBy('id');

        $rows = Customer::whereIn('id', $projects->pluck('customer_id'))
            ->when($request->customer_id, fn ($q) => $q->where('id', $request->customer_id))
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(function ($customer) use ($balances, $projects) {
                $mine = $balances->filter(fn ($b) => ($projects[$b->location_id]->customer_id ?? null) === $customer->id);

                return [
                    'customer_name' => $customer->name,
                    'customer_code' => $customer->code,
                    'projects' => $mine->pluck('location_id')->unique()->count(),
                    'products' => $mine->pluck('product_id')->unique()->count(),
                    'total_quantity' => (float) $mine->sum('quantity_on_hand'),
                ];
            })->values();

        return $this->respond($rows, ['projects', 'products', 'total_quantity']);
    }

    /** Stock movements (all products, or one), newest first. */
    public function itemMovement(Request $request): JsonResponse
    {
        $movements = ProductMovement::with('product:id,name,code')
            ->where('status', 'POSTED')
            ->when($request->product_id, fn ($q) => $q->where('product_id', $request->product_id))
            ->when($request->from_date, fn ($q) => $q->whereDate('movement_date', '>=', $request->from_date))
            ->when($request->to_date, fn ($q) => $q->whereDate('movement_date', '<=', $request->to_date))
            ->when($request->project_id, fn ($q) => $q->where(fn ($w) => $w
                ->where(fn ($s) => $s->where('from_location_type', 'PROJECT')->where('from_location_id', $request->project_id))
                ->orWhere(fn ($s) => $s->where('to_location_type', 'PROJECT')->where('to_location_id', $request->project_id))))
            ->orderByDesc('movement_date')
            ->orderByDesc('id')
            ->limit(2000)
            ->get();

        $names = $this->locationNames($movements);
        $place = fn ($type, $id) => $type ? ($names[$type][$id] ?? "{$type} #{$id}") : '—';

        $rows = $movements->map(fn ($m) => [
            'movement_date' => Carbon::parse($m->movement_date)->toDateString(),
            'movement_number' => $m->movement_number,
            'product_name' => $m->product?->name,
            'product_code' => $m->product?->code,
            'movement_type' => $m->movement_type,
            'from' => $place($m->from_location_type, $m->from_location_id),
            'to' => $place($m->to_location_type, $m->to_location_id),
            'quantity' => (float) $m->quantity,
        ])->values();

        return $this->respond($rows, ['quantity']);
    }

    /** Stock sitting in warehouses, ready to dispatch. */
    public function availableInventory(Request $request): JsonResponse
    {
        $balances = InventoryBalance::with('product.category:id,name')
            ->where('location_type', 'WAREHOUSE')
            ->where('quantity_on_hand', '>', 0)
            ->when($request->location_id, fn ($q) => $q->where('location_id', $request->location_id))
            ->when($request->product_id, fn ($q) => $q->where('product_id', $request->product_id))
            ->get();
        $locations = Location::whereIn('id', $balances->pluck('location_id'))->pluck('name', 'id');

        $rows = $balances->map(fn ($b) => [
            'product_name' => $b->product?->name,
            'product_code' => $b->product?->code,
            'category_name' => $b->product?->category?->name,
            'location_name' => $locations[$b->location_id] ?? "#{$b->location_id}",
            'unit' => $b->product?->unit_of_measure,
            'quantity_on_hand' => (float) $b->quantity_on_hand,
            'quantity_reserved' => (float) $b->quantity_reserved,
            'quantity_available' => (float) $b->quantity_on_hand - (float) $b->quantity_reserved,
        ])->sortBy([['product_name', 'asc'], ['location_name', 'asc']])->values();

        return $this->respond($rows, ['quantity_on_hand', 'quantity_reserved', 'quantity_available']);
    }

    /** Every location (warehouses and project sites) with what it holds. */
    public function inventoryByLocation(Request $request): JsonResponse
    {
        $balances = InventoryBalance::with('product:id,name,code,unit_of_measure')
            ->where('quantity_on_hand', '>', 0)
            ->when($request->location_type, fn ($q) => $q->where('location_type', $request->location_type))
            ->when($request->product_id, fn ($q) => $q->where('product_id', $request->product_id))
            ->get();
        $warehouses = Location::whereIn('id', $balances->where('location_type', 'WAREHOUSE')->pluck('location_id'))->pluck('name', 'id');
        $projects = Project::whereIn('id', $balances->where('location_type', 'PROJECT')->pluck('location_id'))->pluck('name', 'id');

        $rows = $balances->map(fn ($b) => [
            'location_type' => $b->location_type,
            'location_name' => ($b->location_type === 'PROJECT' ? $projects : $warehouses)[$b->location_id] ?? "#{$b->location_id}",
            'product_name' => $b->product?->name,
            'product_code' => $b->product?->code,
            'unit' => $b->product?->unit_of_measure,
            'quantity' => (float) $b->quantity_on_hand,
        ])->sortBy([['location_type', 'desc'], ['location_name', 'asc'], ['product_name', 'asc']])->values();

        return $this->respond($rows, ['quantity']);
    }

    public function invoiceRegister(Request $request): JsonResponse
    {
        $rows = $this->invoiceQuery($request)
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($i) => [
                'id' => $i->id,
                'invoice_number' => $i->invoice_number,
                'invoice_date' => Carbon::parse($i->invoice_date)->toDateString(),
                'customer_name' => $i->customer?->name,
                'project_name' => $i->project?->name,
                'standard_amount' => (float) $i->subtotal + (float) $i->tax_total,
                'discount_total' => (float) $i->discount_total,
                'grand_total' => (float) $i->grand_total,
                'amount_paid' => (float) $i->amount_paid,
                'balance' => (float) $i->grand_total - (float) $i->amount_paid,
                'status' => $i->status,
            ]);

        return $this->respond($rows, ['standard_amount', 'discount_total', 'grand_total', 'amount_paid', 'balance']);
    }

    /** Money owed per customer (billed invoices minus what has been paid against them). */
    public function customerFinancialOutstanding(Request $request): JsonResponse
    {
        $invoices = Invoice::whereIn('status', self::BILLED)
            ->when($request->customer_id, fn ($q) => $q->where('customer_id', $request->customer_id))
            ->get(['customer_id', 'grand_total', 'amount_paid', 'invoice_date'])
            ->groupBy('customer_id');

        $rows = Customer::whereIn('id', $invoices->keys())->orderBy('name')->get(['id', 'name', 'code', 'phone'])
            ->map(function ($c) use ($invoices) {
                $mine = $invoices[$c->id];
                $invoiced = (float) $mine->sum('grand_total');
                $paid = (float) $mine->sum('amount_paid');

                return [
                    'customer_name' => $c->name,
                    'phone' => $c->phone,
                    'invoices' => $mine->count(),
                    'invoiced' => $invoiced,
                    'paid' => $paid,
                    'outstanding' => round($invoiced - $paid, 2),
                    'last_invoice' => Carbon::parse($mine->max('invoice_date'))->toDateString(),
                ];
            })
            ->when(! $request->boolean('include_settled'), fn ($c) => $c->filter(fn ($r) => $r['outstanding'] > 0))
            ->sortByDesc('outstanding')
            ->values();

        return $this->respond($rows, ['invoices', 'invoiced', 'paid', 'outstanding']);
    }

    public function lostEquipment(Request $request): JsonResponse
    {
        $rows = Loss::with(['customer:id,name', 'project:id,name', 'lossDetails.product:id,name,code'])
            ->where('status', 'POSTED')
            ->when($request->customer_id, fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->project_id, fn ($q) => $q->where('project_id', $request->project_id))
            ->when($request->from_date, fn ($q) => $q->whereDate('loss_date', '>=', $request->from_date))
            ->when($request->to_date, fn ($q) => $q->whereDate('loss_date', '<=', $request->to_date))
            ->orderByDesc('loss_date')
            ->get()
            ->flatMap(fn ($loss) => $loss->lossDetails->map(fn ($d) => [
                'loss_number' => $loss->loss_number,
                'loss_date' => Carbon::parse($loss->loss_date)->toDateString(),
                'customer_name' => $loss->customer?->name,
                'project_name' => $loss->project?->name,
                'product_name' => $d->product?->name,
                'quantity' => (float) $d->quantity_lost,
                'recovery_amount' => (float) $d->recovery_amount,
                'reason' => $loss->reason,
            ]))->values();

        return $this->respond($rows, ['quantity', 'recovery_amount']);
    }

    public function damagedEquipment(Request $request): JsonResponse
    {
        $rows = Damage::with(['customer:id,name', 'project:id,name', 'damageDetails.product:id,name,code'])
            ->where('status', 'POSTED')
            ->when($request->customer_id, fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->project_id, fn ($q) => $q->where('project_id', $request->project_id))
            ->when($request->from_date, fn ($q) => $q->whereDate('damage_date', '>=', $request->from_date))
            ->when($request->to_date, fn ($q) => $q->whereDate('damage_date', '<=', $request->to_date))
            ->orderByDesc('damage_date')
            ->get()
            ->flatMap(fn ($damage) => $damage->damageDetails->map(fn ($d) => [
                'damage_number' => $damage->damage_number,
                'damage_date' => Carbon::parse($damage->damage_date)->toDateString(),
                'customer_name' => $damage->customer?->name,
                'project_name' => $damage->project?->name,
                'product_name' => $d->product?->name,
                'quantity' => (float) $d->quantity,
                'disposition' => $d->disposition,
                'estimated_repair_cost' => (float) $d->estimated_repair_cost,
            ]))->values();

        return $this->respond($rows, ['quantity', 'estimated_repair_cost']);
    }

    public function projectClosures(Request $request): JsonResponse
    {
        $rows = ProjectClosure::with(['customer:id,name', 'project:id,name,code'])
            ->when($request->customer_id, fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->project_id, fn ($q) => $q->where('project_id', $request->project_id))
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->orderByDesc('initiated_date')
            ->get()
            ->map(fn ($c) => [
                'closure_number' => $c->closure_number,
                'customer_name' => $c->customer?->name,
                'project_name' => $c->project?->name,
                'initiated_date' => Carbon::parse($c->initiated_date)->toDateString(),
                'closure_date' => $c->closure_date ? Carbon::parse($c->closure_date)->toDateString() : null,
                'total_invoiced_amount' => (float) $c->total_invoiced_amount,
                'total_paid_amount' => (float) $c->total_paid_amount,
                'financial_outstanding' => (float) $c->financial_outstanding,
                'status' => $c->status,
            ]);

        return $this->respond($rows, ['total_invoiced_amount', 'total_paid_amount', 'financial_outstanding']);
    }

    /** Rental revenue by month: standard rate vs. what was actually billed and collected. */
    public function rentalRevenue(Request $request): JsonResponse
    {
        $rows = $this->invoiceQuery($request)
            ->where('invoice_type', 'RENTAL')
            ->get()
            ->groupBy(fn ($i) => Carbon::parse($i->invoice_date)->format('Y-m'))
            ->map(fn ($group, $month) => [
                'month' => $month,
                'month_label' => Carbon::createFromFormat('Y-m', $month)->format('M Y'),
                'invoices' => $group->count(),
                'standard_amount' => (float) $group->sum(fn ($i) => (float) $i->subtotal + (float) $i->tax_total),
                'discount_total' => (float) $group->sum('discount_total'),
                'revenue' => (float) $group->sum('grand_total'),
                'collected' => (float) $group->sum('amount_paid'),
                'outstanding' => (float) $group->sum(fn ($i) => (float) $i->grand_total - (float) $i->amount_paid),
            ])
            ->sortByDesc('month')
            ->values();

        return $this->respond($rows, ['invoices', 'standard_amount', 'discount_total', 'revenue', 'collected', 'outstanding']);
    }

    private function invoiceQuery(Request $request)
    {
        return Invoice::with(['customer:id,name', 'project:id,name'])
            ->whereIn('status', self::BILLED)
            ->when($request->customer_id, fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->project_id, fn ($q) => $q->where('project_id', $request->project_id))
            ->when($request->from_date, fn ($q) => $q->whereDate('invoice_date', '>=', $request->from_date))
            ->when($request->to_date, fn ($q) => $q->whereDate('invoice_date', '<=', $request->to_date));
    }

    /** @return array{WAREHOUSE: Collection, PROJECT: Collection} */
    private function locationNames(Collection $movements): array
    {
        $ids = fn ($type) => $movements->flatMap(fn ($m) => [
            $m->from_location_type === $type ? $m->from_location_id : null,
            $m->to_location_type === $type ? $m->to_location_id : null,
        ])->filter()->unique();

        return [
            'WAREHOUSE' => Location::whereIn('id', $ids('WAREHOUSE'))->pluck('name', 'id'),
            'PROJECT' => Project::whereIn('id', $ids('PROJECT'))->pluck('name', 'id'),
        ];
    }

    private function respond(Collection $rows, array $sumKeys): JsonResponse
    {
        $rows = $rows->values();
        $totals = collect($sumKeys)->mapWithKeys(fn ($k) => [$k => round((float) $rows->sum($k), 3)]);

        return response()->json(['data' => $rows, 'totals' => $totals, 'count' => $rows->count()]);
    }
}
