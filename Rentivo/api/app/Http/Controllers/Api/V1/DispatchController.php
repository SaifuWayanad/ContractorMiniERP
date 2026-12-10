<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\HandlesVerification;
use App\Http\Controllers\Controller;
use App\Models\DamageDetail;
use App\Models\Dispatch;
use App\Models\DispatchDetail;
use App\Models\Operator;
use App\Models\Product;
use App\Models\RentalPeriod;
use App\Models\ReturnDetail;
use App\Services\AdvanceService;
use App\Services\DispatchService;
use App\Services\NumberingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DispatchController extends Controller
{
    use HandlesVerification;

    public function __construct(
        private readonly DispatchService $dispatchService,
        private readonly NumberingService $numberingService,
        private readonly AdvanceService $advanceService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Dispatch::with(['customer:id,name,code', 'project:id,name,code'])
            ->when($request->search, fn ($q) => $q->where('dispatch_number', 'like', "%{$request->search}%"))
            ->when($request->customer_id, fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->project_id, fn ($q) => $q->where('project_id', $request->project_id))
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->when($request->has('verified'), fn ($q) => $q->where('is_verified', $request->boolean('verified')))
            ->when($request->from_date, fn ($q) => $q->where('dispatch_date', '>=', $request->from_date))
            ->when($request->to_date, fn ($q) => $q->where('dispatch_date', '<=', $request->to_date))
            ->orderBy('dispatch_date', 'desc')
            ->orderBy('id', 'desc');

        return response()->json($query->paginate($request->per_page ?? 25));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateDispatch($request);

        $dispatch = DB::transaction(function () use ($validated, $request) {
            $dispatch = Dispatch::create([
                ...$this->headerAttributes($validated),
                'dispatch_number' => $this->numberingService->next('DISPATCH'),
                'status' => 'DRAFT',
                'created_by' => $request->user()->id,
            ]);

            $this->syncDetails($dispatch, $validated['details']);

            // Dispatches go straight out: stock moves and the rental starts on save.
            $this->dispatchService->post($dispatch->load(['dispatchDetails.product', 'project']), $request->user()->id);
            $this->syncAdvance($dispatch, $validated, $request->user()->id);

            return $dispatch;
        });

        return response()->json($dispatch->fresh()->load(['customer:id,name', 'project:id,name', 'dispatchDetails.product:id,name,code']), 201);
    }

    /**
     * Dispatch lines with equipment still out at a project, for the return form.
     *
     * Outstanding quantity comes from OPEN rental periods at the project (posting a
     * dispatch opens them; returns, transfers and losses close them, and transfers
     * open new ones at the destination). Quantities already on unposted, uncancelled
     * returns are subtracted so the same items can't be returned twice.
     */
    public function returnableDetails(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => ['required', 'exists:projects,id'],
            'exclude_return_id' => ['nullable', 'integer'],
            'exclude_damage_id' => ['nullable', 'integer'],
        ]);
        $projectId = (int) $validated['project_id'];

        $openQuantities = RentalPeriod::where('project_id', $projectId)
            ->where('status', 'OPEN')
            ->groupBy('source_dispatch_detail_id')
            ->selectRaw('source_dispatch_detail_id, SUM(quantity) as open_quantity')
            ->pluck('open_quantity', 'source_dispatch_detail_id');

        // Editing a posted return: its own quantities count as still at the site.
        $editedQuantities = ReturnDetail::whereHas('equipmentReturn', fn ($q) => $q
            ->where('id', $validated['exclude_return_id'] ?? 0)
            ->where('project_id', $projectId)
            ->where('status', 'POSTED'))
            ->groupBy('dispatch_detail_id')
            ->selectRaw('dispatch_detail_id, SUM(quantity_returned) as edited_quantity')
            ->pluck('edited_quantity', 'dispatch_detail_id');
        // Editing a posted damage: same idea, keyed by the dispatch line it came from.
        $editedDamage = DamageDetail::whereHas('damage', fn ($q) => $q
            ->where('id', $validated['exclude_damage_id'] ?? 0)
            ->where('project_id', $projectId)
            ->where('status', 'POSTED'))
            ->groupBy('source_dispatch_detail_id')
            ->selectRaw('source_dispatch_detail_id, SUM(quantity) as edited_quantity')
            ->pluck('edited_quantity', 'source_dispatch_detail_id');
        foreach ($editedDamage as $dispatchDetailId => $quantity) {
            $openQuantities[$dispatchDetailId] = (float) ($openQuantities[$dispatchDetailId] ?? 0) + (float) $quantity;
        }

        foreach ($editedQuantities as $dispatchDetailId => $quantity) {
            $openQuantities[$dispatchDetailId] = (float) ($openQuantities[$dispatchDetailId] ?? 0) + (float) $quantity;
        }

        if ($openQuantities->isEmpty()) {
            return response()->json(['data' => []]);
        }

        $pendingQuantities = ReturnDetail::whereIn('dispatch_detail_id', $openQuantities->keys())
            ->whereHas('equipmentReturn', fn ($query) => $query
                ->where('project_id', $projectId)
                ->whereIn('status', ['DRAFT', 'SUBMITTED', 'APPROVED'])
                ->when($validated['exclude_return_id'] ?? null, fn ($q, $returnId) => $q->where('id', '!=', $returnId)))
            ->groupBy('dispatch_detail_id')
            ->selectRaw('dispatch_detail_id, SUM(quantity_returned) as pending_quantity')
            ->pluck('pending_quantity', 'dispatch_detail_id');

        $returnedQuantities = ReturnDetail::whereIn('dispatch_detail_id', $openQuantities->keys())
            ->whereHas('equipmentReturn', fn ($query) => $query->where('status', 'POSTED'))
            ->groupBy('dispatch_detail_id')
            ->selectRaw('dispatch_detail_id, SUM(quantity_returned) as returned_quantity')
            ->pluck('returned_quantity', 'dispatch_detail_id');

        $details = DispatchDetail::with(['product:id,code,name,unit_of_measure', 'dispatch:id,dispatch_number,dispatch_date'])
            ->whereIn('id', $openQuantities->keys())
            ->get()
            ->map(function (DispatchDetail $detail) use ($openQuantities, $pendingQuantities, $returnedQuantities, $editedQuantities) {
                $openQuantity = (float) $openQuantities[$detail->id];
                $pendingQuantity = (float) ($pendingQuantities[$detail->id] ?? 0);

                return [
                    'id' => $detail->id,
                    'product_id' => $detail->product_id,
                    'product' => $detail->product,
                    'dispatch_number' => $detail->dispatch->dispatch_number,
                    'dispatch_date' => $detail->dispatch->dispatch_date?->toDateString(),
                    'dispatched_quantity' => (float) $detail->quantity,
                    'returned_quantity' => (float) ($returnedQuantities[$detail->id] ?? 0) - (float) ($editedQuantities[$detail->id] ?? 0),
                    'open_quantity' => $openQuantity,
                    'pending_return_quantity' => $pendingQuantity,
                    'available_quantity' => max(0, $openQuantity - $pendingQuantity),
                ];
            })
            ->filter(fn (array $detail) => $detail['available_quantity'] > 0)
            ->sortBy([['dispatch_date', 'asc'], ['id', 'asc']])
            ->values();

        return response()->json(['data' => $details]);
    }

    public function show(Dispatch $dispatch): JsonResponse
    {
        $dispatch->load([
            'customer', 'project', 'sourceLocation',
            'vehicle', 'operator', 'dispatchDetails.product', 'dispatchDetails.pricingScenario:id,name',
            'createdBy:id,name', 'approvedBy:id,name', 'postedBy:id,name', 'verifiedBy:id,name',
            'advancePayment:id,dispatch_id,receipt_number,amount,allocated_amount,payment_method,reference_number,payment_date',
        ]);

        return response()->json([
            ...$dispatch->toArray(),
            'lock_reason' => $this->dispatchService->lockReason($dispatch),
        ]);
    }

    /**
     * Full edit. A posted dispatch is reversed (stock back to the warehouse, rental
     * periods removed), changed, and posted again, as long as nothing downstream uses it.
     */
    public function update(Request $request, Dispatch $dispatch): JsonResponse
    {
        if ($dispatch->status === 'CANCELLED') {
            return response()->json(['message' => 'Cancelled dispatches cannot be edited.'], 422);
        }

        $validated = $this->validateDispatch($request);

        DB::transaction(function () use ($dispatch, $validated, $request) {
            $dispatch = Dispatch::whereKey($dispatch->id)->lockForUpdate()->firstOrFail();
            $this->dispatchService->unpost($dispatch->load('dispatchDetails'));

            // The contents change, so an earlier verification no longer applies.
            $dispatch->update([...$this->headerAttributes($validated), 'is_verified' => false, 'verified_by' => null, 'verified_at' => null]);
            $this->syncDetails($dispatch, $validated['details']);

            $this->dispatchService->post($dispatch->fresh()->load(['dispatchDetails.product', 'project']), $request->user()->id);
            $this->syncAdvance($dispatch->fresh(), $validated, $request->user()->id);
        });

        return response()->json($dispatch->fresh()->load(['customer:id,name', 'project:id,name', 'dispatchDetails.product:id,name,code']));
    }

    public function destroy(Dispatch $dispatch): JsonResponse
    {
        if ($dispatch->status !== 'DRAFT') {
            return response()->json(['message' => 'Only DRAFT dispatches can be deleted.'], 422);
        }

        $dispatch->dispatchDetails()->delete();
        $dispatch->delete();

        return response()->json(null, 204);
    }

    public function submit(Request $request, Dispatch $dispatch): JsonResponse
    {
        if ($dispatch->status !== 'DRAFT') {
            return response()->json(['message' => 'Only DRAFT dispatches can be submitted.'], 422);
        }

        $dispatch->update(['status' => 'SUBMITTED']);

        return response()->json($dispatch->fresh());
    }

    public function approve(Request $request, Dispatch $dispatch): JsonResponse
    {
        if ($dispatch->status !== 'SUBMITTED') {
            return response()->json(['message' => 'Only SUBMITTED dispatches can be approved.'], 422);
        }

        $dispatch->update([
            'status' => 'APPROVED',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        return response()->json($dispatch->fresh());
    }

    public function post(Request $request, Dispatch $dispatch): JsonResponse
    {
        $this->dispatchService->post($dispatch->load('dispatchDetails.product'), $request->user()->id);

        return response()->json($dispatch->fresh()->load(['dispatchDetails.product:id,name,code']));
    }

    /**
     * Marks a posted dispatch as checked, recording who verified it and when.
     */
    public function verify(Request $request, Dispatch $dispatch): JsonResponse
    {
        return $this->verifyDocument($dispatch, $request->user(), 'dispatch');
    }

    /**
     * Revokes a verification, taking the dispatch back to plain posted.
     */
    public function unverify(Request $request, Dispatch $dispatch): JsonResponse
    {
        return $this->unverifyDocument($dispatch, $request->user(), 'dispatch');
    }

    public function cancel(Request $request, Dispatch $dispatch): JsonResponse
    {
        if ($dispatch->status === 'CANCELLED') {
            return response()->json(['message' => 'Dispatch is already cancelled.'], 422);
        }

        DB::transaction(function () use ($dispatch) {
            $this->dispatchService->unpost($dispatch->load('dispatchDetails'));
            $dispatch->update(['status' => 'CANCELLED']);
            $this->advanceService->cancelDispatchAdvance($dispatch);
        });

        return response()->json($dispatch->fresh());
    }

    private function validateDispatch(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'project_id' => ['required', 'exists:projects,id'],
            'source_location_id' => ['required', 'exists:locations,id'],
            'dispatch_date' => ['required', 'date'],
            'vehicle_number' => ['nullable', 'string', 'max:50'],
            'operator_id' => ['nullable', 'exists:operators,id'],
            'remarks' => ['nullable', 'string'],
            'details' => ['required', 'array', 'min:1'],
            'details.*.id' => ['nullable', 'integer'],
            'details.*.product_id' => ['required', 'exists:products,id'],
            'details.*.pricing_scenario_id' => ['nullable', 'exists:pricing_scenarios,id'],
            'details.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'details.*.expected_return_date' => ['nullable', 'date'],
            'details.*.remarks' => ['nullable', 'string'],
            // Advance received with the dispatch; kept as the customer's credit for this site.
            'advance_amount' => ['nullable', 'numeric', 'min:0'],
            'advance_method' => ['nullable', 'in:CASH,BANK,UPI,CHEQUE,OTHER'],
            'advance_reference' => ['nullable', 'string', 'max:100'],
        ]);
    }

    /**
     * Saves the advance only when the form sent one, so older clients leave it untouched.
     *
     * @param  array<string, mixed>  $validated
     */
    private function syncAdvance(Dispatch $dispatch, array $validated, int $userId): void
    {
        if (! array_key_exists('advance_amount', $validated)) {
            return;
        }

        $this->advanceService->syncDispatchAdvance(
            $dispatch,
            (float) ($validated['advance_amount'] ?? 0),
            $validated['advance_method'] ?? 'CASH',
            $validated['advance_reference'] ?? null,
            $userId,
        );
    }

    /**
     * The operator's name and phone are copied onto the dispatch so it keeps them if the operator changes later.
     */
    private function headerAttributes(array $validated): array
    {
        $operator = empty($validated['operator_id']) ? null : Operator::find($validated['operator_id']);

        return [
            'customer_id' => $validated['customer_id'],
            'project_id' => $validated['project_id'],
            'source_location_id' => $validated['source_location_id'],
            'dispatch_date' => $validated['dispatch_date'],
            'vehicle_number' => isset($validated['vehicle_number']) ? strtoupper(trim($validated['vehicle_number'])) : null,
            'operator_id' => $operator?->id,
            'operator_name' => $operator?->name,
            'operator_phone' => $operator?->phone,
            'remarks' => $validated['remarks'] ?? null,
        ];
    }

    /**
     * Create, update or delete lines to match the submitted list. Existing lines keep
     * their rate snapshots unless the product changes; new lines snapshot current rates.
     */
    private function syncDetails(Dispatch $dispatch, array $lines): void
    {
        $existing = $dispatch->dispatchDetails()->get()->keyBy('id');
        $keptIds = [];

        foreach ($lines as $line) {
            $detail = isset($line['id']) ? $existing->get($line['id']) : null;
            $attributes = [
                'quantity' => $line['quantity'],
                'expected_return_date' => $line['expected_return_date'] ?? null,
                'remarks' => $line['remarks'] ?? null,
            ];

            $scenarioId = isset($line['pricing_scenario_id']) ? (int) $line['pricing_scenario_id'] : null;
            $productChanged = ! $detail || (int) $detail->product_id !== (int) $line['product_id'];
            $scenarioChanged = $detail && $scenarioId !== null && $scenarioId !== (int) $detail->pricing_scenario_id;

            if ($productChanged || $scenarioChanged) {
                $product = Product::with('prices')->findOrFail($line['product_id']);
                $price = $this->priceFor($product, $scenarioId);
                $attributes += [
                    'product_id' => $product->id,
                    'pricing_scenario_id' => $price['pricing_scenario_id'],
                    'minimum_rental_days_snapshot' => $price['minimum_rental_days'],
                    'minimum_rental_amount_snapshot' => $price['minimum_rental_amount'],
                    'addon_amount_per_day_snapshot' => $price['addon_amount_per_day'],
                    'unit_of_measure_snapshot' => $product->unit_of_measure,
                    'tax_rate_snapshot' => $product->defaultTaxRate?->percentage ?? 0,
                ];
            }

            if ($detail) {
                $detail->update($attributes);
            } else {
                $detail = $dispatch->dispatchDetails()->create($attributes);
            }
            $keptIds[] = $detail->id;
        }

        $dispatch->dispatchDetails()->whereNotIn('id', $keptIds)->delete();
    }

    /**
     * The rates for the chosen scenario, or the product's default (first) scenario when none is chosen.
     *
     * @return array{pricing_scenario_id: int|null, minimum_rental_days: mixed, minimum_rental_amount: mixed, addon_amount_per_day: mixed}
     *
     * @throws ValidationException when the product has no price for the chosen scenario
     */
    private function priceFor(Product $product, ?int $scenarioId): array
    {
        $price = $scenarioId !== null
            ? $product->prices->firstWhere('pricing_scenario_id', $scenarioId)
            : $product->prices->first();

        if ($scenarioId !== null && ! $price) {
            throw ValidationException::withMessages([
                'details' => ["{$product->name} has no price for the chosen scenario."],
            ]);
        }

        return [
            'pricing_scenario_id' => $price?->pricing_scenario_id,
            'minimum_rental_days' => $price->minimum_rental_days ?? $product->minimum_rental_days,
            'minimum_rental_amount' => $price->minimum_rental_amount ?? $product->minimum_rental_amount,
            'addon_amount_per_day' => $price->addon_amount_per_day ?? $product->addon_amount_per_day,
        ];
    }
}
