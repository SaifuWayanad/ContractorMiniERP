<?php

namespace App\Services;

use App\Models\EquipmentReturn;
use App\Models\Invoice;
use App\Models\InvoiceAllocation;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bills a posted return in one step: a posted RENTAL invoice for the amount actually
 * charged (any gap to the calculated rental is a discount), plus a posted payment for
 * whatever was collected on the spot, allocated to that invoice.
 */
class ReturnBillingService
{
    public function __construct(private readonly NumberingService $numberingService) {}

    /**
     * Applies per-line final amounts to a quote: each line's gap to its calculated total
     * becomes a discount spread over that line's pieces, so the invoice lines show the
     * final prices. Null finals keep the calculated amount.
     */
    public function applyLineFinals(array $quote, array $finals): array
    {
        foreach ($quote['lines'] as $index => &$line) {
            $final = $finals[$index] ?? null;
            $line['final_amount'] = $final === null ? $line['total_amount'] : round($final, 2);
            $discount = round($line['total_amount'] - $line['final_amount'], 2);
            $remaining = $discount;
            $count = count($line['pieces']);

            foreach ($line['pieces'] as $i => &$piece) {
                $share = $i === $count - 1
                    ? $remaining
                    : ($line['total_amount'] > 0 ? round($discount * $piece['total_amount'] / $line['total_amount'], 2) : 0);
                $remaining = round($remaining - $share, 2);
                $piece['discount_amount'] = $share;
                $piece['final_amount'] = round($piece['total_amount'] - $share, 2);
            }
            unset($piece);
        }
        unset($line);

        $quote['final_total'] = round(collect($quote['lines'])->sum('final_amount'), 2);

        return $quote;
    }

    public function bill(
        EquipmentReturn $return,
        array $quote,
        float $actualAmount,
        float $collected,
        string $paymentMethod,
        ?string $paymentReference,
        int $userId,
        ?string $invoiceNumber = null,
        ?string $receiptNumber = null,
    ): ?Invoice {
        $actualAmount = round($actualAmount, 2);
        $collected = round($collected, 2);

        if ($collected > $actualAmount) {
            throw ValidationException::withMessages(['amount_collected' => ['Amount collected cannot be more than the actual amount.']]);
        }

        return DB::transaction(function () use ($return, $quote, $actualAmount, $collected, $paymentMethod, $paymentReference, $userId, $invoiceNumber, $receiptNumber) {
            $return->update(['actual_amount' => $actualAmount]);

            if ($actualAmount <= 0) {
                return null;
            }

            $invoice = Invoice::create([
                // An edited return keeps its original invoice / receipt numbers.
                'invoice_number' => $invoiceNumber ?? $this->numberingService->next('INVOICE'),
                'customer_id' => $return->customer_id,
                'project_id' => $return->project_id,
                'invoice_date' => $return->return_date,
                'due_date' => $return->return_date,
                'invoice_type' => 'RENTAL',
                'subtotal' => $quote['subtotal'],
                'discount_total' => round($quote['total'] - $actualAmount, 2),
                'tax_total' => $quote['tax_total'],
                'grand_total' => $actualAmount,
                'amount_paid' => 0,
                'status' => 'POSTED',
                'notes' => "Return {$return->return_number}",
                'created_by' => $userId,
                'posted_by' => $userId,
                'posted_at' => now(),
            ]);

            $returnDetails = $return->returnDetails()->with('product')->get()->values();
            foreach ($quote['lines'] as $index => $line) {
                $returnDetail = $returnDetails[$index];
                if (isset($line['final_amount'])) {
                    $returnDetail->update(['final_amount' => $line['final_amount']]);
                }

                foreach ($line['pieces'] as $piece) {
                    $invoiceDetail = $invoice->invoiceDetails()->create([
                        'return_detail_id' => $returnDetail->id,
                        'rental_period_id' => $piece['rental_period_id'],
                        'dispatch_detail_id' => $line['dispatch_detail_id'],
                        'product_id' => $returnDetail->product_id,
                        'description_snapshot' => $returnDetail->product->name,
                        'quantity' => $piece['quantity'],
                        'rental_days' => $piece['days'],
                        'minimum_days_snapshot' => $piece['minimum_days'],
                        'minimum_amount_snapshot' => $piece['minimum_amount'],
                        'addon_per_day_snapshot' => $piece['addon_per_day'],
                        'unit_amount' => $piece['unit_amount'],
                        'line_amount' => $piece['line_amount'],
                        'tax_rate_snapshot' => $piece['tax_rate'],
                        'tax_amount' => $piece['tax_amount'],
                        'discount_amount' => $piece['discount_amount'] ?? 0,
                        'total_amount' => $piece['final_amount'] ?? $piece['total_amount'],
                    ]);

                    InvoiceAllocation::create([
                        'return_detail_id' => $returnDetail->id,
                        'invoice_detail_id' => $invoiceDetail->id,
                        'quantity_invoiced' => $piece['quantity'],
                        'amount_allocated' => $piece['final_amount'] ?? $piece['total_amount'],
                    ]);
                }
            }

            if ($collected > 0) {
                $payment = Payment::create([
                    'receipt_number' => $receiptNumber ?? $this->numberingService->next('PAYMENT'),
                    'customer_id' => $return->customer_id,
                    'payment_date' => $return->return_date,
                    'payment_method' => $paymentMethod,
                    'reference_number' => $paymentReference,
                    'amount' => $collected,
                    'allocated_amount' => $collected,
                    'status' => 'POSTED',
                    'notes' => "Collected on return {$return->return_number}",
                    'received_by' => $userId,
                    'posted_by' => $userId,
                    'posted_at' => now(),
                ]);

                PaymentAllocation::create([
                    'payment_id' => $payment->id,
                    'invoice_id' => $invoice->id,
                    'allocated_amount' => $collected,
                ]);

                $invoice->update([
                    'amount_paid' => $collected,
                    'status' => $collected >= $actualAmount ? 'PAID' : 'PART_PAID',
                ]);
            }

            $return->update(['invoice_id' => $invoice->id]);

            return $invoice;
        });
    }
}
