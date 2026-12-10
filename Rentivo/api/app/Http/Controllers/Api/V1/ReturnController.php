<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\HandlesVerification;
use App\Http\Controllers\Controller;
use App\Models\EquipmentReturn;
use App\Models\PaymentAllocation;
use App\Services\AdvanceService;
use App\Services\NumberingService;
use App\Services\ReturnBillingService;
use App\Services\ReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReturnController extends Controller
{
    use HandlesVerification;

    public function __construct(
        private readonly ReturnService $returnService,
        private readonly ReturnBillingService $billingService,
        private readonly NumberingService $numberingService,
        private readonly AdvanceService $advanceService,
    ) {}

    /** Live price for the return form: what these items will cost if returned on this date. */
    public function quote(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => ['required', 'exists:projects,id'],
            'return_date' => ['required', 'date'],
            'details' => ['present', 'array'],
            'details.*.dispatch_detail_id' => ['required', 'exists:dispatch_details,id'],
            'details.*.quantity_returned' => ['required', 'numeric', 'min:0.001'],
            'exclude_return_id' => ['nullable', 'integer', 'exists:returns,id'],
        ]);

        return response()->json($this->returnService->quote(
            (int) $validated['project_id'],
            $validated['return_date'],
            collect($validated['details'])->map(fn ($d) => ['dispatch_detail_id' => $d['dispatch_detail_id'], 'quantity' => $d['quantity_returned']])->all(),
            isset($validated['exclude_return_id']) ? (int) $validated['exclude_return_id'] : null,
        ));
    }

    /**
     * Advance the return form can adjust: the customer's credit for this site. When editing,
     * what is on the return's own bill now (other than its own receipt) counts as available too.
     */
    public function advance(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'project_id' => ['required', 'exists:projects,id'],
            'exclude_return_id' => ['nullable', 'exists:returns,id'],
        ]);

        $available = $this->advanceService->available((int) $validated['customer_id'], (int) $validated['project_id']);

        $editing = isset($validated['exclude_return_id']) ? EquipmentReturn::find($validated['exclude_return_id']) : null;
        if ($editing?->invoice_id) {
            $available += (float) PaymentAllocation::where('invoice_id', $editing->invoice_id)->with('payment')->get()
                ->reject(fn (PaymentAllocation $a) => ! $a->payment || $this->advanceService->isCollectedOn($a->payment, $editing))
                ->sum('allocated_amount');
        }

        return response()->json(['available' => round($available, 2)]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = EquipmentReturn::with(['customer:id,name,code', 'project:id,name,code', 'invoice:id,invoice_number,grand_total,amount_paid,status'])
            ->when($request->customer_id, fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->project_id, fn ($q) => $q->where('project_id', $request->project_id))
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->when($request->has('verified'), fn ($q) => $q->where('is_verified', $request->boolean('verified')))
            ->orderBy('return_date', 'desc')
            ->orderBy('id', 'desc');

        return response()->json($query->paginate($request->per_page ?? 25));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());

        $return = DB::transaction(function () use ($validated, $request) {
            $return = EquipmentReturn::create([
                ...$this->headerAttributes($validated),
                'return_number' => $this->numberingService->next('RETURN'),
                'customer_id' => $validated['customer_id'],
                'project_id' => $validated['project_id'],
                'status' => 'DRAFT',
                'created_by' => $request->user()->id,
            ]);

            $this->saveAndPost($return, $validated, $request->user()->id);

            return $return;
        });

        return response()->json($return->fresh()->load(['customer:id,name', 'project:id,name', 'returnDetails.product:id,name,code']), 201);
    }

    public function show(EquipmentReturn $return): JsonResponse
    {
        $return->load([
            'customer', 'project', 'warehouseLocation',
            'vehicle', 'operator',
            'returnDetails.product',
            'returnDetails.dispatchDetail.dispatch:id,dispatch_number,dispatch_date',
            'returnDetails.invoiceAllocations',
            'createdBy:id,name', 'postedBy:id,name', 'verifiedBy:id,name',
            'invoice:id,invoice_number,invoice_date,subtotal,discount_total,tax_total,grand_total,amount_paid,status',
            'invoice.paymentAllocations.payment:id,receipt_number,payment_date,payment_method,reference_number,dispatch_id,return_id',
        ]);

        return response()->json([...$return->toArray(), 'lock_reason' => $this->returnService->lockReason($return)]);
    }

    /**
     * Full edit of a return: the posted return is undone (stock, rental, invoice, payment) and
     * saved again with the new lines and billing. Customer and project cannot change.
     */
    public function update(Request $request, EquipmentReturn $return): JsonResponse
    {
        if ($return->status === 'CANCELLED') {
            return response()->json(['message' => 'A cancelled return cannot be edited.'], 422);
        }
        if ($reason = $this->returnService->lockReason($return)) {
            return response()->json(['message' => $reason], 422);
        }

        $validated = $request->validate($this->rules(editing: true));

        DB::transaction(function () use ($return, $validated, $request) {
            $numbers = $this->returnService->unpost($return);

            // The contents change, so an earlier verification no longer applies.
            $return->update([...$this->headerAttributes($validated), 'is_verified' => false, 'verified_by' => null, 'verified_at' => null]);
            $return->returnDetails()->delete();

            $this->saveAndPost($return->fresh(), $validated, $request->user()->id, $numbers);
        });

        return response()->json($return->fresh()->load(['customer:id,name', 'project:id,name', 'returnDetails.product:id,name,code']));
    }

    public function destroy(EquipmentReturn $return): JsonResponse
    {
        if ($return->status !== 'DRAFT') {
            return response()->json(['message' => 'Only DRAFT returns can be deleted.'], 422);
        }

        $return->returnDetails()->delete();
        $return->delete();

        return response()->json(null, 204);
    }

    public function submit(Request $request, EquipmentReturn $return): JsonResponse
    {
        if ($return->status !== 'DRAFT') {
            return response()->json(['message' => 'Only DRAFT returns can be submitted.'], 422);
        }

        $return->update(['status' => 'SUBMITTED']);

        return response()->json($return->fresh());
    }

    public function approve(Request $request, EquipmentReturn $return): JsonResponse
    {
        if ($return->status !== 'SUBMITTED') {
            return response()->json(['message' => 'Only SUBMITTED returns can be approved.'], 422);
        }

        $return->update([
            'status' => 'APPROVED',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        return response()->json($return->fresh());
    }

    public function post(Request $request, EquipmentReturn $return): JsonResponse
    {
        DB::transaction(function () use ($return, $request) {
            $quote = $this->returnService->post($return->load('returnDetails.dispatchDetail'), $request->user()->id);
            $this->billingService->bill($return, $quote, $quote['total'], 0, 'CASH', null, $request->user()->id);
        });

        return response()->json($return->fresh()->load(['returnDetails.product:id,name,code']));
    }

    /**
     * Marks a posted return as checked, recording who verified it and when.
     */
    public function verify(Request $request, EquipmentReturn $return): JsonResponse
    {
        return $this->verifyDocument($return, $request->user(), 'return');
    }

    /**
     * Revokes a verification, taking the return back to plain posted.
     */
    public function unverify(Request $request, EquipmentReturn $return): JsonResponse
    {
        return $this->unverifyDocument($return, $request->user(), 'return');
    }

    public function cancel(Request $request, EquipmentReturn $return): JsonResponse
    {
        if ($return->status === 'POSTED') {
            return response()->json(['message' => 'Posted returns cannot be directly cancelled.'], 422);
        }

        $return->update(['status' => 'CANCELLED']);

        return response()->json($return->fresh());
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function rules(bool $editing = false): array
    {
        return [
            'customer_id' => [$editing ? 'sometimes' : 'required', 'exists:customers,id'],
            'project_id' => [$editing ? 'sometimes' : 'required', 'exists:projects,id'],
            'return_date' => ['required', 'date'],
            'warehouse_location_id' => ['required', 'exists:locations,id'],
            'vehicle_id' => ['nullable', 'exists:vehicles,id'],
            'operator_id' => ['nullable', 'exists:operators,id'],
            'remarks' => ['nullable', 'string'],
            'details' => ['required', 'array', 'min:1'],
            'details.*.dispatch_detail_id' => ['required', 'exists:dispatch_details,id'],
            'details.*.product_id' => ['required', 'exists:products,id'],
            'details.*.quantity_returned' => ['required', 'numeric', 'min:0.001'],
            'details.*.condition' => ['required', 'in:GOOD,DAMAGED,NEEDS_INSPECTION'],
            'details.*.remarks' => ['nullable', 'string'],
            'details.*.amount_received' => ['nullable', 'numeric', 'min:0'],
            'details.*.final_amount' => ['nullable', 'numeric', 'min:0'],
            'actual_amount' => ['nullable', 'numeric', 'min:0'],
            'amount_collected' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['nullable', 'in:CASH,BANK,UPI,CHEQUE,OTHER'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'freight_amount' => ['nullable', 'numeric', 'min:0'],
            'loading_amount' => ['nullable', 'numeric', 'min:0'],
            'advance_adjusted' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function headerAttributes(array $validated): array
    {
        return [
            'return_date' => $validated['return_date'],
            'warehouse_location_id' => $validated['warehouse_location_id'],
            'vehicle_id' => $validated['vehicle_id'] ?? null,
            'operator_id' => $validated['operator_id'] ?? null,
            'remarks' => $validated['remarks'] ?? null,
        ];
    }

    /**
     * Creates the lines, posts the return (stock back, rental stops) and invoices it.
     *
     * @param  array{invoice_number?: ?string, receipt_number?: ?string}  $numbers
     */
    private function saveAndPost(EquipmentReturn $return, array $validated, int $userId, array $numbers = []): void
    {
        foreach ($validated['details'] as $detailData) {
            $return->returnDetails()->create([...$detailData, 'amount_received' => $detailData['amount_received'] ?? 0]);
        }

        // Collected: the amount entered for the return, else any per-line receipts.
        $lineReceipts = collect($validated['details'])->sum(fn ($d) => (float) ($d['amount_received'] ?? 0));
        $collected = isset($validated['amount_collected']) ? (float) $validated['amount_collected'] : $lineReceipts;

        $quote = $this->returnService->post($return->load('returnDetails.dispatchDetail'), $userId);

        // Per-line final amounts (blank = calculated) add up to the actual amount.
        $finals = collect($validated['details'])->map(fn ($d) => isset($d['final_amount']) ? (float) $d['final_amount'] : null)->all();
        $hasFinals = collect($finals)->contains(fn ($f) => $f !== null);
        $quote = $this->billingService->applyLineFinals($quote, $finals);

        $this->billingService->bill(
            $return,
            $quote,
            $hasFinals ? $quote['final_total'] : (float) ($validated['actual_amount'] ?? $quote['total']),
            $collected,
            $validated['payment_method'] ?? 'CASH',
            $validated['payment_reference'] ?? null,
            $userId,
            $numbers['invoice_number'] ?? null,
            $numbers['receipt_number'] ?? null,
            (float) ($validated['freight_amount'] ?? 0),
            (float) ($validated['loading_amount'] ?? 0),
            (float) ($validated['advance_adjusted'] ?? 0),
        );
    }
}
