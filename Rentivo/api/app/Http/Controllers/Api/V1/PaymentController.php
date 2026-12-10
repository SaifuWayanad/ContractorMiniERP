<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\HandlesVerification;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Services\NumberingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    use HandlesVerification;

    public function __construct(private readonly NumberingService $numberingService) {}

    public function index(Request $request): JsonResponse
    {
        $query = Payment::with(['customer:id,name,code', 'project:id,name,code', 'paymentAllocations.invoice:id,invoice_number', 'verifiedBy:id,name'])
            ->when($request->customer_id, fn ($q) => $q->where('customer_id', $request->customer_id))
            // Payments applied to any of this project's invoices.
            ->when($request->project_id, fn ($q) => $q->where(fn ($p) => $p->where('project_id', $request->project_id)
                ->orWhereHas('paymentAllocations.invoice', fn ($i) => $i->where('project_id', $request->project_id))))
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->when($request->has('verified'), fn ($q) => $q->where('is_verified', $request->boolean('verified')))
            ->when($request->search, fn ($q) => $q->where(fn ($w) => $w->where('receipt_number', 'like', "%{$request->search}%")
                ->orWhere('reference_number', 'like', "%{$request->search}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$request->search}%"))))
            ->orderBy('payment_date', 'desc')->orderByDesc('id');

        return response()->json($query->paginate($request->per_page ?? 25));
    }

    /**
     * Records a receipt: it is posted straight away and applied to the given invoices, or to the
     * customer's oldest unpaid invoices when none are given. Any amount left stays as an advance.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'project_id' => ['nullable', Rule::exists('projects', 'id')->where('customer_id', $request->input('customer_id'))],
            'payment_date' => ['required', 'date'],
            'payment_method' => ['required', 'in:CASH,BANK,UPI,CHEQUE,OTHER'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.invoice_id' => ['required', 'distinct', 'exists:invoices,id'],
            'allocations.*.amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        $payment = DB::transaction(function () use ($validated, $request) {
            $payment = Payment::create([
                ...collect($validated)->except('allocations')->all(),
                'receipt_number' => $this->numberingService->next('PAYMENT'),
                'status' => 'POSTED',
                'received_by' => $request->user()->id,
                'posted_by' => $request->user()->id,
                'posted_at' => now(),
            ]);

            $allocations = $validated['allocations'] ?? $this->oldestFirst($payment);
            if ($allocations !== []) {
                $this->applyAllocations($payment, $allocations);
            }

            return $payment;
        });

        return response()->json($payment->fresh()->load(['customer:id,name', 'project:id,name', 'paymentAllocations.invoice:id,invoice_number']), 201);
    }

    public function show(Payment $payment): JsonResponse
    {
        return response()->json($payment->load(['customer', 'paymentAllocations.invoice', 'verifiedBy:id,name']));
    }

    public function update(Request $request, Payment $payment): JsonResponse
    {
        if ($payment->status !== 'DRAFT') {
            return response()->json(['message' => 'Only DRAFT payments can be edited.'], 422);
        }

        $validated = $request->validate([
            'payment_date' => ['sometimes', 'date'],
            'payment_method' => ['sometimes', 'in:CASH,BANK,UPI,CHEQUE,OTHER'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'amount' => ['sometimes', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string'],
        ]);

        $payment->update($validated);

        return response()->json($payment->fresh());
    }

    public function destroy(Payment $payment): JsonResponse
    {
        if ($payment->status !== 'DRAFT') {
            return response()->json(['message' => 'Only DRAFT payments can be deleted.'], 422);
        }

        $payment->delete();

        return response()->json(null, 204);
    }

    public function post(Request $request, Payment $payment): JsonResponse
    {
        if ($payment->status !== 'DRAFT') {
            return response()->json(['message' => 'Only DRAFT payments can be posted.'], 422);
        }

        $payment->update([
            'status' => 'POSTED',
            'posted_by' => $request->user()->id,
            'posted_at' => now(),
        ]);

        return response()->json($payment->fresh());
    }

    /**
     * Marks a posted receipt as checked, recording who verified it and when.
     */
    public function verify(Request $request, Payment $payment): JsonResponse
    {
        return $this->verifyDocument($payment, $request->user(), 'receipt');
    }

    /**
     * Revokes a verification, taking the receipt back to plain posted.
     */
    public function unverify(Request $request, Payment $payment): JsonResponse
    {
        return $this->unverifyDocument($payment, $request->user(), 'receipt');
    }

    public function cancel(Request $request, Payment $payment): JsonResponse
    {
        if ($payment->status === 'POSTED' && $payment->allocated_amount > 0) {
            return response()->json(['message' => 'Cannot cancel a payment with allocations. Reverse allocations first.'], 422);
        }

        $payment->update(['status' => 'CANCELLED']);

        return response()->json($payment->fresh());
    }

    public function allocate(Request $request, Payment $payment): JsonResponse
    {
        if ($payment->status !== 'POSTED') {
            return response()->json(['message' => 'Only POSTED payments can be allocated.'], 422);
        }

        $validated = $request->validate([
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.invoice_id' => ['required', 'exists:invoices,id'],
            'allocations.*.amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        DB::transaction(fn () => $this->applyAllocations($payment, $validated['allocations']));

        return response()->json($payment->fresh()->load('paymentAllocations.invoice'));
    }

    /**
     * Applies a payment to invoices and moves each invoice to PART_PAID or PAID.
     *
     * @param  array<int, array{invoice_id: int|string, amount: float|int|string}>  $allocations
     *
     * @throws ValidationException when the amounts exceed the payment or an invoice's balance
     */
    private function applyAllocations(Payment $payment, array $allocations): void
    {
        $totalToAllocate = round((float) collect($allocations)->sum('amount'), 2);
        $available = round((float) $payment->amount - (float) $payment->allocated_amount, 2);

        if ($totalToAllocate > $available) {
            throw ValidationException::withMessages([
                'allocations' => ["Allocation total {$totalToAllocate} exceeds available payment balance {$available}."],
            ]);
        }

        foreach ($allocations as $alloc) {
            $invoice = Invoice::lockForUpdate()->findOrFail($alloc['invoice_id']);

            if ((int) $invoice->customer_id !== (int) $payment->customer_id || ! in_array($invoice->status, ['POSTED', 'PART_PAID'], true)) {
                throw ValidationException::withMessages([
                    'allocations' => ["Invoice {$invoice->invoice_number} is not an unpaid invoice of this customer."],
                ]);
            }

            $invoiceOutstanding = round((float) $invoice->grand_total - (float) $invoice->amount_paid, 2);
            if ((float) $alloc['amount'] > $invoiceOutstanding) {
                throw ValidationException::withMessages([
                    'allocations' => ["Amount {$alloc['amount']} exceeds the {$invoiceOutstanding} due on invoice {$invoice->invoice_number}."],
                ]);
            }

            PaymentAllocation::create([
                'payment_id' => $payment->id,
                'invoice_id' => $invoice->id,
                'allocated_amount' => $alloc['amount'],
            ]);

            $invoice->increment('amount_paid', $alloc['amount']);
            $newAmountPaid = (float) $invoice->fresh()->amount_paid;
            $invoice->update(['status' => $newAmountPaid >= (float) $invoice->grand_total ? 'PAID' : 'PART_PAID']);
        }

        $payment->increment('allocated_amount', $totalToAllocate);
    }

    /**
     * Spreads a payment over the customer's unpaid invoices (only the receipt's project's, when it
     * has one), oldest first.
     *
     * @return array<int, array{invoice_id: int, amount: float}>
     */
    private function oldestFirst(Payment $payment): array
    {
        $left = round((float) $payment->amount, 2);
        $allocations = [];

        $invoices = Invoice::where('customer_id', $payment->customer_id)
            ->when($payment->project_id, fn ($q) => $q->where('project_id', $payment->project_id))
            ->whereIn('status', ['POSTED', 'PART_PAID'])
            ->orderBy('invoice_date')->orderBy('id')
            ->get(['id', 'grand_total', 'amount_paid']);

        foreach ($invoices as $invoice) {
            if ($left <= 0) {
                break;
            }
            $apply = min($left, round((float) $invoice->grand_total - (float) $invoice->amount_paid, 2));
            if ($apply > 0) {
                $allocations[] = ['invoice_id' => $invoice->id, 'amount' => $apply];
                $left = round($left - $apply, 2);
            }
        }

        return $allocations;
    }
}
