<?php

namespace App\Services;

use App\Models\Damage;
use App\Models\InventoryBalance;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\ProductMovement;
use App\Models\RentalPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Damaged equipment works like a return: the items leave the site, their rental stops and is billed,
 * and a damage charge typed per item is added to the same invoice. Each item either goes back to the
 * warehouse (REPAIR / RETURN_TO_AVAILABLE) or is written off (WRITE_OFF).
 */
class DamageService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly ReturnService $returnService,
        private readonly NumberingService $numberingService,
    ) {}

    /**
     * Price the rental for damaged lines up to the damage date (same rules as a return).
     *
     * @param  array<int, array{dispatch_detail_id: int, quantity: float}>  $lines
     * @return array{lines: array, subtotal: float, tax_total: float, total: float}
     */
    public function quote(int $projectId, string $damageDate, array $lines, ?int $excludeDamageId = null): array
    {
        return $this->returnService->quote($projectId, $damageDate, $lines, excludeDamageId: $excludeDamageId);
    }

    /**
     * @param  array{invoice_number?: ?string, receipt_number?: ?string}  $numbers  reused when an edited damage is re-posted
     */
    public function post(Damage $damage, int $userId, float $collected, string $paymentMethod, ?string $paymentReference, array $numbers = []): Damage
    {
        return DB::transaction(function () use ($damage, $userId, $collected, $paymentMethod, $paymentReference, $numbers) {
            if (in_array($damage->status, ['POSTED', 'CANCELLED'], true)) {
                throw ValidationException::withMessages(['status' => ["A {$damage->status} damage cannot be posted."]]);
            }

            $details = $damage->damageDetails()->with('product')->get()->values();
            $date = $damage->damage_date->toDateString();
            $quote = $this->quote((int) $damage->project_id, $date, $details->map(fn ($d) => [
                'dispatch_detail_id' => $d->source_dispatch_detail_id,
                'quantity' => (float) $d->quantity,
            ])->all());

            foreach ($details as $index => $detail) {
                $writeOff = $detail->disposition === 'WRITE_OFF';

                $this->inventoryService->decrementBalance($detail->product_id, 'PROJECT', $damage->project_id, $detail->quantity);
                if (! $writeOff) {
                    $this->inventoryService->incrementBalance($detail->product_id, 'WAREHOUSE', $damage->warehouse_location_id, $detail->quantity);
                }

                $this->inventoryService->createMovement([
                    'product_id' => $detail->product_id,
                    'movement_type' => $writeOff ? 'WRITE_OFF' : 'ADJUSTMENT',
                    'source_type' => Damage::class,
                    'source_id' => $damage->id,
                    'source_detail_id' => $detail->id,
                    'from_location_type' => 'PROJECT',
                    'from_location_id' => $damage->project_id,
                    'to_location_type' => $writeOff ? null : 'WAREHOUSE',
                    'to_location_id' => $writeOff ? null : $damage->warehouse_location_id,
                    'quantity' => $detail->quantity,
                    'movement_date' => $date,
                    'reference_dispatch_detail_id' => $detail->source_dispatch_detail_id,
                    'status' => 'POSTED',
                    'remarks' => $writeOff ? 'Damaged – written off' : ($detail->disposition === 'REPAIR' ? 'Damaged – sent for repair' : 'Damaged – back to stock'),
                    'created_by' => $userId,
                    'posted_by' => $userId,
                ]);

                $this->returnService->closePeriods(
                    (int) $detail->source_dispatch_detail_id, (int) $damage->project_id, (float) $detail->quantity, $date,
                    'DAMAGE', ['closed_by_damage_detail_id' => $detail->id],
                );

                $detail->update(['rental_amount' => $quote['lines'][$index]['total_amount']]);
            }

            $damageTotal = round((float) $details->sum('damage_amount'), 2);
            $total = round($quote['total'] + $damageTotal, 2);
            $collected = round($collected, 2);

            if ($collected > $total) {
                throw ValidationException::withMessages(['amount_collected' => ['Amount collected cannot be more than the total amount.']]);
            }

            $damage->update([
                'status' => 'POSTED',
                'posted_by' => $userId,
                'posted_at' => now(),
                'rental_amount' => $quote['total'],
                'damage_amount' => $damageTotal,
                'total_amount' => $total,
            ]);

            if ($total > 0) {
                $this->bill($damage, $details, $quote, $damageTotal, $total, $collected, $paymentMethod, $paymentReference, $userId, $numbers);
            }

            return $damage->fresh();
        });
    }

    private function bill(
        Damage $damage, $details, array $quote, float $damageTotal, float $total,
        float $collected, string $paymentMethod, ?string $paymentReference, int $userId, array $numbers = [],
    ): void {
        $invoice = Invoice::create([
            'invoice_number' => $numbers['invoice_number'] ?? $this->numberingService->next('INVOICE'),
            'customer_id' => $damage->customer_id,
            'project_id' => $damage->project_id,
            'invoice_date' => $damage->damage_date,
            'due_date' => $damage->damage_date,
            'invoice_type' => 'DAMAGE_RECOVERY',
            'subtotal' => round($quote['subtotal'] + $damageTotal, 2),
            'discount_total' => 0,
            'tax_total' => $quote['tax_total'],
            'grand_total' => $total,
            'amount_paid' => 0,
            'status' => 'POSTED',
            'notes' => "Damage {$damage->damage_number}",
            'created_by' => $userId,
            'posted_by' => $userId,
            'posted_at' => now(),
        ]);

        foreach ($quote['lines'] as $index => $line) {
            $detail = $details[$index];

            // Rental up to the damage date.
            foreach ($line['pieces'] as $piece) {
                $invoice->invoiceDetails()->create([
                    'rental_period_id' => $piece['rental_period_id'],
                    'dispatch_detail_id' => $line['dispatch_detail_id'],
                    'product_id' => $detail->product_id,
                    'description_snapshot' => $detail->product->name,
                    'quantity' => $piece['quantity'],
                    'rental_days' => $piece['days'],
                    'minimum_days_snapshot' => $piece['minimum_days'],
                    'minimum_amount_snapshot' => $piece['minimum_amount'],
                    'addon_per_day_snapshot' => $piece['addon_per_day'],
                    'unit_amount' => $piece['unit_amount'],
                    'line_amount' => $piece['line_amount'],
                    'tax_rate_snapshot' => $piece['tax_rate'],
                    'tax_amount' => $piece['tax_amount'],
                    'discount_amount' => 0,
                    'total_amount' => $piece['total_amount'],
                ]);
            }

            // The damage charge typed for this item.
            if ((float) $detail->damage_amount > 0) {
                $invoice->invoiceDetails()->create([
                    'dispatch_detail_id' => $line['dispatch_detail_id'],
                    'product_id' => $detail->product_id,
                    'description_snapshot' => "Damage charge – {$detail->product->name}",
                    'quantity' => $detail->quantity,
                    'rental_days' => 0,
                    'minimum_days_snapshot' => 0,
                    'minimum_amount_snapshot' => 0,
                    'addon_per_day_snapshot' => 0,
                    'unit_amount' => round((float) $detail->damage_amount / (float) $detail->quantity, 2),
                    'line_amount' => $detail->damage_amount,
                    'tax_rate_snapshot' => 0,
                    'tax_amount' => 0,
                    'discount_amount' => 0,
                    'total_amount' => $detail->damage_amount,
                ]);
            }
        }

        if ($collected > 0) {
            $payment = Payment::create([
                'receipt_number' => $numbers['receipt_number'] ?? $this->numberingService->next('PAYMENT'),
                'customer_id' => $damage->customer_id,
                'payment_date' => $damage->damage_date,
                'payment_method' => $paymentMethod,
                'reference_number' => $paymentReference,
                'amount' => $collected,
                'allocated_amount' => $collected,
                'status' => 'POSTED',
                'notes' => "Collected on damage {$damage->damage_number}",
                'received_by' => $userId,
                'posted_by' => $userId,
                'posted_at' => now(),
            ]);

            PaymentAllocation::create(['payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'allocated_amount' => $collected]);

            $invoice->update(['amount_paid' => $collected, 'status' => $collected >= $total ? 'PAID' : 'PART_PAID']);
        }

        $damage->update(['invoice_id' => $invoice->id]);
    }

    /**
     * Why a posted damage can no longer be edited, or null when it can be undone safely.
     */
    public function lockReason(Damage $damage): ?string
    {
        if ($damage->status !== 'POSTED') {
            return null;
        }

        if (in_array($damage->project?->status, ['CLOSED', 'CANCELLED'], true)) {
            return 'The project has been closed, so this damage can no longer be edited.';
        }

        $details = $damage->damageDetails()->get();
        $periods = RentalPeriod::whereIn('closed_by_damage_detail_id', $details->pluck('id'))->get();

        if ($periods->sum('quantity') + 0.0005 < $details->sum('quantity')) {
            return 'This damage was saved before damages could be edited, so it cannot be changed.';
        }

        if ($this->returnService->remainderMoved($periods)) {
            return 'Items left at the site after this damage have since been returned or transferred, so it can no longer be edited.';
        }

        // Items sent back to the warehouse must still be there to move them back to the site.
        $toWarehouse = $details->where('disposition', '!=', 'WRITE_OFF');
        foreach ($toWarehouse->groupBy('product_id') as $productId => $lines) {
            $inWarehouse = (float) InventoryBalance::where('product_id', $productId)
                ->where('location_type', 'WAREHOUSE')
                ->where('location_id', $damage->warehouse_location_id)
                ->value('quantity_on_hand');
            if ($inWarehouse + 0.0005 < (float) $lines->sum('quantity')) {
                return 'Some of the damaged items have since been dispatched again, so this damage can no longer be edited.';
            }
        }

        if ($damage->invoice_id) {
            $paymentIds = Invoice::find($damage->invoice_id)?->paymentAllocations()->pluck('payment_id') ?? collect();
            $shared = Payment::whereIn('id', $paymentIds)
                ->whereHas('paymentAllocations', fn ($q) => $q->where('invoice_id', '!=', $damage->invoice_id))
                ->exists();
            if ($shared) {
                return 'A payment on this damage also covers other invoices, so it can no longer be edited.';
            }
        }

        return null;
    }

    /**
     * Reverses a posted damage: stock goes back to the site, rental periods reopen, and the invoice and
     * payments are removed. The damage becomes a DRAFT.
     *
     * @return array{invoice_number: ?string, receipt_number: ?string}
     */
    public function unpost(Damage $damage): array
    {
        return DB::transaction(function () use ($damage) {
            $numbers = ['invoice_number' => null, 'receipt_number' => null];
            if ($damage->status !== 'POSTED') {
                return $numbers;
            }
            if ($reason = $this->lockReason($damage)) {
                throw ValidationException::withMessages(['damage' => [$reason]]);
            }

            $details = $damage->damageDetails()->get();
            foreach ($details as $detail) {
                if ($detail->disposition !== 'WRITE_OFF') {
                    $this->inventoryService->lockBalance($detail->product_id, 'WAREHOUSE', $damage->warehouse_location_id);
                    $this->inventoryService->decrementBalance($detail->product_id, 'WAREHOUSE', $damage->warehouse_location_id, $detail->quantity);
                }
                $this->inventoryService->incrementBalance($detail->product_id, 'PROJECT', $damage->project_id, $detail->quantity);
            }
            ProductMovement::where('source_type', Damage::class)->where('source_id', $damage->id)->delete();

            $this->returnService->reopenPeriods(
                RentalPeriod::whereIn('closed_by_damage_detail_id', $details->pluck('id'))->lockForUpdate()->get()
            );

            if ($damage->invoice_id && ($invoice = Invoice::find($damage->invoice_id))) {
                $numbers['invoice_number'] = $invoice->invoice_number;
                $payments = Payment::whereIn('id', $invoice->paymentAllocations()->pluck('payment_id'))->get();
                $numbers['receipt_number'] = $payments->first()?->receipt_number;

                $invoice->paymentAllocations()->delete();
                Payment::whereIn('id', $payments->pluck('id'))->delete();
                $invoice->invoiceDetails()->delete();
                $damage->update(['invoice_id' => null]);
                $invoice->delete();
            }

            $damage->update([
                'status' => 'DRAFT',
                'posted_by' => null,
                'posted_at' => null,
                'rental_amount' => null,
                'damage_amount' => null,
                'total_amount' => null,
            ]);

            return $numbers;
        });
    }
}
