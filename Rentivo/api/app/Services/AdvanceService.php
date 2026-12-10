<?php

namespace App\Services;

use App\Models\Dispatch;
use App\Models\EquipmentReturn;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * A customer's credit ("old balance" on the bill): money received but not yet applied to an
 * invoice. It comes from advances taken with a dispatch and from receipts that were more than
 * what was owed. A return's bill can adjust it, which applies those receipts to the return invoice.
 */
class AdvanceService
{
    public function __construct(private readonly NumberingService $numberingService) {}

    /**
     * Receipts with money left to apply that can be used for this project: the project's own
     * and the customer's general ones (no project). Oldest first.
     *
     * @return Collection<int, Payment>
     */
    public function creditPayments(int $customerId, ?int $projectId, bool $lock = false): Collection
    {
        return Payment::where('customer_id', $customerId)
            ->where('status', 'POSTED')
            ->whereColumn('amount', '>', 'allocated_amount')
            ->where(fn ($q) => $q->whereNull('project_id')->when($projectId, fn ($w) => $w->orWhere('project_id', $projectId)))
            ->orderBy('payment_date')->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get();
    }

    public function available(int $customerId, ?int $projectId): float
    {
        return round($this->creditPayments($customerId, $projectId)
            ->sum(fn (Payment $p) => (float) $p->amount - (float) $p->allocated_amount), 2);
    }

    /**
     * Applies up to $amount of credit to the invoice, oldest receipt first.
     */
    public function applyTo(Invoice $invoice, float $amount): void
    {
        $remaining = round($amount, 2);
        $payments = $this->creditPayments($invoice->customer_id, $invoice->project_id, lock: true);
        $available = round($payments->sum(fn (Payment $p) => (float) $p->amount - (float) $p->allocated_amount), 2);

        if ($remaining > $available) {
            throw ValidationException::withMessages(['advance_adjusted' => ['Only ₹'.number_format($available, 2).' advance is available for this site.']]);
        }

        foreach ($payments as $payment) {
            if ($remaining <= 0) {
                break;
            }
            $take = round(min($remaining, (float) $payment->amount - (float) $payment->allocated_amount), 2);

            PaymentAllocation::create(['payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'allocated_amount' => $take]);
            $payment->update(['allocated_amount' => round((float) $payment->allocated_amount + $take, 2)]);
            $remaining = round($remaining - $take, 2);
        }
    }

    /**
     * Takes every payment off an invoice that is being removed. The return's own receipt (collected
     * on the return) is deleted; anything else, such as an adjusted advance or a later receipt,
     * goes back to being the customer's credit.
     *
     * @return ?string the own receipt's number, to reuse when the return is billed again
     */
    public function releaseFrom(Invoice $invoice, ?EquipmentReturn $ownReturn = null): ?string
    {
        $receiptNumber = null;

        foreach ($invoice->paymentAllocations()->with('payment')->get() as $allocation) {
            $payment = $allocation->payment;
            $allocation->delete();
            if (! $payment) {
                continue;
            }

            if ($ownReturn && $this->isCollectedOn($payment, $ownReturn)) {
                $receiptNumber ??= $payment->receipt_number;
                $payment->paymentAllocations()->delete();
                $payment->delete();
            } else {
                $payment->update(['allocated_amount' => max(0, round((float) $payment->allocated_amount - (float) $allocation->allocated_amount, 2))]);
            }
        }

        return $receiptNumber;
    }

    /**
     * Creates, changes or removes the advance receipt taken with a dispatch.
     */
    public function syncDispatchAdvance(Dispatch $dispatch, float $amount, string $method, ?string $reference, int $userId): void
    {
        $amount = round($amount, 2);
        $payment = Payment::where('dispatch_id', $dispatch->id)->where('status', 'POSTED')->lockForUpdate()->first();

        if ($payment && $amount < (float) $payment->allocated_amount) {
            throw ValidationException::withMessages(['advance_amount' => [
                '₹'.number_format((float) $payment->allocated_amount, 2).' of this advance is already adjusted against a bill, so it cannot go below that.',
            ]]);
        }

        if (! $payment) {
            if ($amount > 0) {
                Payment::create([
                    'receipt_number' => $this->numberingService->next('PAYMENT'),
                    'customer_id' => $dispatch->customer_id,
                    'project_id' => $dispatch->project_id,
                    'dispatch_id' => $dispatch->id,
                    'payment_date' => $dispatch->dispatch_date,
                    'payment_method' => $method,
                    'reference_number' => $reference,
                    'amount' => $amount,
                    'allocated_amount' => 0,
                    'status' => 'POSTED',
                    'notes' => "Advance with dispatch {$dispatch->dispatch_number}",
                    'received_by' => $userId,
                    'posted_by' => $userId,
                    'posted_at' => now(),
                ]);
            }

            return;
        }

        if ($amount <= 0) {
            // Nothing of it was adjusted (checked above), so it can simply go.
            $payment->delete();

            return;
        }

        $payment->update([
            'customer_id' => $dispatch->customer_id,
            'project_id' => $dispatch->project_id,
            'payment_date' => $dispatch->dispatch_date,
            'payment_method' => $method,
            'reference_number' => $reference,
            'amount' => $amount,
        ]);
    }

    /** Cancels a dispatch's advance if none of it has been adjusted yet. */
    public function cancelDispatchAdvance(Dispatch $dispatch): void
    {
        Payment::where('dispatch_id', $dispatch->id)->where('status', 'POSTED')->where('allocated_amount', 0)
            ->update(['status' => 'CANCELLED']);
    }

    /** Whether the payment was collected on this return (older ones only carry it in their notes). */
    public function isCollectedOn(Payment $payment, EquipmentReturn $return): bool
    {
        if ($payment->return_id !== null) {
            return $payment->return_id === $return->id;
        }

        return $payment->dispatch_id === null && $payment->notes === "Collected on return {$return->return_number}";
    }
}
