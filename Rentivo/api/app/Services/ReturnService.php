<?php

namespace App\Services;

use App\Models\DamageDetail;
use App\Models\EquipmentReturn;
use App\Models\InventoryBalance;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ProductMovement;
use App\Models\RentalPeriod;
use App\Models\ReturnDetail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly RentalCalculationService $calculationService,
        private readonly AdvanceService $advanceService,
    ) {}

    /**
     * Price returning `$lines` ([dispatch_detail_id, quantity]) from a project on a date,
     * without changing anything. Open rental periods are consumed oldest first, exactly
     * as posting closes them, so the quote equals what the invoice will charge.
     *
     * @return array{lines: array, subtotal: float, tax_total: float, total: float}
     */
    public function quote(int $projectId, string $returnDate, array $lines, ?int $excludeReturnId = null, ?int $excludeDamageId = null): array
    {
        $consumed = [];
        $quoted = [];
        // When editing a posted return or damage, price as if it had not been posted yet.
        $reopenPeriodIds = RentalPeriod::query()
            ->where(fn ($q) => $q
                ->whereIn('closed_by_return_detail_id', ReturnDetail::where('return_id', $excludeReturnId ?? 0)->select('id'))
                ->orWhereIn('closed_by_damage_detail_id', DamageDetail::where('damage_id', $excludeDamageId ?? 0)->select('id')))
            ->pluck('id');

        foreach ($lines as $index => $line) {
            $remaining = (float) $line['quantity'];
            $pieces = [];

            $periods = $this->quotablePeriods((int) $line['dispatch_detail_id'], $projectId, $reopenPeriodIds);

            foreach ($periods as $period) {
                $free = (float) $period->quantity - ($consumed[$period->id] ?? 0);
                if ($remaining <= 0 || $free <= 0) {
                    continue;
                }

                $quantity = min($free, $remaining);
                $consumed[$period->id] = ($consumed[$period->id] ?? 0) + $quantity;
                $remaining -= $quantity;

                $days = max(1, $this->calculationService->calculateDays($period->rental_start_date->toDateString(), $returnDate));
                $unit = $this->calculationService->calculateUnitAmount(
                    $days,
                    (float) $period->minimum_rental_days_snapshot,
                    (float) $period->minimum_rental_amount_snapshot,
                    (float) $period->addon_amount_per_day_snapshot,
                );
                $amount = round($quantity * $unit, 2);
                $taxRate = (float) $period->tax_rate_snapshot;
                $tax = round($amount * $taxRate / 100, 2);

                $pieces[] = [
                    'rental_period_id' => $period->id,
                    'quantity' => $quantity,
                    'rental_start_date' => $period->rental_start_date->toDateString(),
                    'days' => $days,
                    'minimum_days' => (float) $period->minimum_rental_days_snapshot,
                    'minimum_amount' => (float) $period->minimum_rental_amount_snapshot,
                    'addon_per_day' => (float) $period->addon_amount_per_day_snapshot,
                    'unit_amount' => $unit,
                    'line_amount' => $amount,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $tax,
                    'total_amount' => $amount + $tax,
                ];
            }

            if ($remaining > 0.0005) {
                throw ValidationException::withMessages([
                    "details.{$index}.quantity_returned" => ['Return quantity exceeds what is still at this project.'],
                ]);
            }

            $quoted[] = [
                'dispatch_detail_id' => (int) $line['dispatch_detail_id'],
                'quantity' => (float) $line['quantity'],
                'pieces' => $pieces,
                'line_amount' => round(collect($pieces)->sum('line_amount'), 2),
                'tax_amount' => round(collect($pieces)->sum('tax_amount'), 2),
                'total_amount' => round(collect($pieces)->sum('total_amount'), 2),
            ];
        }

        $subtotal = round(collect($quoted)->sum('line_amount'), 2);
        $taxTotal = round(collect($quoted)->sum('tax_amount'), 2);

        return ['lines' => $quoted, 'subtotal' => $subtotal, 'tax_total' => $taxTotal, 'total' => round($subtotal + $taxTotal, 2)];
    }

    /** Posts the return and returns its price quote (computed before periods are closed). */
    public function post(EquipmentReturn $return, int $postedBy): array
    {
        return DB::transaction(function () use ($return, $postedBy) {
            if (in_array($return->status, ['POSTED', 'CANCELLED'], true)) {
                throw ValidationException::withMessages(['status' => ["A {$return->status} return cannot be posted."]]);
            }

            $quote = $this->quote(
                (int) $return->project_id,
                $return->return_date->toDateString(),
                $return->returnDetails->map(fn ($d) => ['dispatch_detail_id' => $d->dispatch_detail_id, 'quantity' => $d->quantity_returned])->all(),
            );

            foreach ($return->returnDetails as $detail) {

                $this->inventoryService->decrementBalance(
                    $detail->product_id, 'PROJECT', $return->project_id, $detail->quantity_returned
                );
                $this->inventoryService->incrementBalance(
                    $detail->product_id, 'WAREHOUSE', $return->warehouse_location_id, $detail->quantity_returned
                );

                $this->inventoryService->createMovement([
                    'product_id' => $detail->product_id,
                    'movement_type' => 'RETURN',
                    'source_type' => EquipmentReturn::class,
                    'source_id' => $return->id,
                    'source_detail_id' => $detail->id,
                    'from_location_type' => 'PROJECT',
                    'from_location_id' => $return->project_id,
                    'to_location_type' => 'WAREHOUSE',
                    'to_location_id' => $return->warehouse_location_id,
                    'quantity' => $detail->quantity_returned,
                    'movement_date' => $return->return_date,
                    'reference_dispatch_detail_id' => $detail->dispatch_detail_id,
                    'status' => 'POSTED',
                    'created_by' => $postedBy,
                    'posted_by' => $postedBy,
                ]);

                $this->closeRentalPeriods($detail, (int) $return->project_id, $return->return_date->toDateString());
            }

            $return->update([
                'status' => 'POSTED',
                'posted_by' => $postedBy,
                'posted_at' => now(),
                'calculated_amount' => $quote['total'],
            ]);

            return $quote;
        });
    }

    private function closeRentalPeriods(ReturnDetail $detail, int $projectId, string $returnDate): void
    {
        $this->closePeriods(
            (int) $detail->dispatch_detail_id, $projectId, (float) $detail->quantity_returned, $returnDate,
            'RETURN', ['closed_by_return_detail_id' => $detail->id],
        );
    }

    /**
     * Ends the rental for `$quantity` of a dispatch line at a project, oldest periods first, splitting a
     * period when only part of it leaves. `$link` records what closed it (return or damage line).
     *
     * @param  array<string, int>  $link
     */
    public function closePeriods(int $dispatchDetailId, int $projectId, float $quantity, string $endDate, string $reason, array $link): void
    {
        $remaining = $quantity;

        // Only this project's periods: after a transfer the same dispatch line can be open at two sites.
        $openPeriods = RentalPeriod::where('source_dispatch_detail_id', $dispatchDetailId)
            ->where('project_id', $projectId)
            ->where('status', 'OPEN')
            ->orderBy('created_at')->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($openPeriods as $period) {
            if ($remaining <= 0) {
                break;
            }

            $closed = [
                'rental_end_date' => $endDate,
                'end_reason' => $reason,
                'status' => 'CLOSED',
                'closed_at' => now(),
                ...$link,
            ];

            if ($period->quantity <= $remaining) {
                $period->update($closed);
                $remaining -= $period->quantity;

                continue;
            }

            // Split: close the leaving portion, keep a new open period for the rest.
            $openQuantity = $period->quantity - $remaining;
            $period->update([...$closed, 'quantity' => $remaining]);

            RentalPeriod::create([
                'source_dispatch_detail_id' => $period->source_dispatch_detail_id,
                'customer_id' => $period->customer_id,
                'project_id' => $period->project_id,
                'product_id' => $period->product_id,
                'quantity' => $openQuantity,
                'rental_start_date' => $period->rental_start_date,
                'minimum_rental_days_snapshot' => $period->minimum_rental_days_snapshot,
                'minimum_rental_amount_snapshot' => $period->minimum_rental_amount_snapshot,
                'addon_amount_per_day_snapshot' => $period->addon_amount_per_day_snapshot,
                'tax_rate_snapshot' => $period->tax_rate_snapshot,
                'parent_rental_period_id' => $period->id,
                'status' => 'OPEN',
            ]);

            $remaining = 0;
        }
    }

    /**
     * Why a posted return can no longer be edited, or null when it can be undone safely.
     */
    public function lockReason(EquipmentReturn $return): ?string
    {
        if ($return->status !== 'POSTED') {
            return null;
        }

        if (in_array($return->project?->status, ['CLOSED', 'CANCELLED'], true)) {
            return 'The project has been closed, so this return can no longer be edited.';
        }

        $details = $return->returnDetails()->get();
        $periods = RentalPeriod::whereIn('closed_by_return_detail_id', $details->pluck('id'))->get();

        if ($periods->isEmpty() || $periods->sum('quantity') + 0.0005 < $details->sum('quantity_returned')) {
            return 'This return was saved before returns could be edited, so it cannot be changed.';
        }

        if ($this->remainderMoved($periods)) {
            return 'Items left at the site after this return have since been returned or transferred, so it can no longer be edited.';
        }

        // The returned stock must still be in the warehouse to move it back to the site.
        foreach ($details->groupBy('product_id') as $productId => $lines) {
            $inWarehouse = (float) InventoryBalance::where('product_id', $productId)
                ->where('location_type', 'WAREHOUSE')
                ->where('location_id', $return->warehouse_location_id)
                ->value('quantity_on_hand');
            if ($inWarehouse + 0.0005 < (float) $lines->sum('quantity_returned')) {
                return 'Some of the returned items have since been dispatched again, so this return can no longer be edited.';
            }
        }

        // The receipt collected on this return must not also cover other invoices. (Adjusted
        // advances and other receipts can be shared: undoing only takes them off this invoice.)
        if ($return->invoice_id) {
            $paymentIds = Invoice::find($return->invoice_id)?->paymentAllocations()->pluck('payment_id') ?? collect();
            $shared = Payment::whereIn('id', $paymentIds)
                ->where(fn ($q) => $q->where('return_id', $return->id)
                    ->orWhere(fn ($legacy) => $legacy->whereNull('return_id')->whereNull('dispatch_id')
                        ->where('notes', "Collected on return {$return->return_number}")))
                ->whereHas('paymentAllocations', fn ($q) => $q->where('invoice_id', '!=', $return->invoice_id))
                ->exists();
            if ($shared) {
                return 'A payment on this return also covers other invoices, so it can no longer be edited.';
            }
        }

        return null;
    }

    /**
     * Reverses a posted return completely: stock goes back to the site, the rental periods it closed
     * reopen (re-merging any split), and its invoice and payments are removed. The return becomes a DRAFT.
     *
     * @return array{invoice_number: ?string, receipt_number: ?string} numbers to reuse when it is re-posted
     */
    public function unpost(EquipmentReturn $return): array
    {
        return DB::transaction(function () use ($return) {
            if ($return->status !== 'POSTED') {
                return ['invoice_number' => null, 'receipt_number' => null];
            }
            if ($reason = $this->lockReason($return)) {
                throw ValidationException::withMessages(['return' => [$reason]]);
            }

            $numbers = ['invoice_number' => null, 'receipt_number' => null];
            $details = $return->returnDetails()->get();

            foreach ($details as $detail) {
                $this->inventoryService->lockBalance($detail->product_id, 'WAREHOUSE', $return->warehouse_location_id);
                $this->inventoryService->decrementBalance($detail->product_id, 'WAREHOUSE', $return->warehouse_location_id, $detail->quantity_returned);
                $this->inventoryService->incrementBalance($detail->product_id, 'PROJECT', $return->project_id, $detail->quantity_returned);
            }
            ProductMovement::where('source_type', EquipmentReturn::class)->where('source_id', $return->id)->delete();

            $this->reopenPeriods(RentalPeriod::whereIn('closed_by_return_detail_id', $details->pluck('id'))->lockForUpdate()->get());

            if ($return->invoice_id && ($invoice = Invoice::find($return->invoice_id))) {
                $numbers['invoice_number'] = $invoice->invoice_number;
                // The receipt collected on this return goes; adjusted advances and later receipts become credit again.
                $numbers['receipt_number'] = $this->advanceService->releaseFrom($invoice, $return);
                foreach ($invoice->invoiceDetails as $invoiceDetail) {
                    $invoiceDetail->invoiceAllocations()->delete();
                }
                $invoice->invoiceDetails()->delete();
                $return->update(['invoice_id' => null]);
                $invoice->delete();
            }

            $return->returnDetails()->update(['final_amount' => null]);
            $return->update([
                'status' => 'DRAFT',
                'posted_by' => null,
                'posted_at' => null,
                'calculated_amount' => null,
                'actual_amount' => null,
                'advance_adjusted' => 0,
            ]);

            return $numbers;
        });
    }

    /**
     * Open periods for a dispatch line at a project, oldest first. Periods closed by the excluded
     * return lines count as open again, with any split-off remainder merged back in.
     */
    private function quotablePeriods(int $dispatchDetailId, int $projectId, Collection $reopenPeriodIds): Collection
    {
        $base = RentalPeriod::where('source_dispatch_detail_id', $dispatchDetailId)->where('project_id', $projectId);
        $open = (clone $base)->where('status', 'OPEN')->get();

        if ($reopenPeriodIds->isEmpty()) {
            return $open->sortBy([['created_at', 'asc'], ['id', 'asc']])->values();
        }

        $reopened = (clone $base)->whereIn('id', $reopenPeriodIds)->get();
        foreach ($reopened as $period) {
            $child = $open->first(fn ($p) => $p->parent_rental_period_id === $period->id);
            if ($child) {
                $period->quantity = (float) $period->quantity + (float) $child->quantity;
                $open = $open->reject(fn ($p) => $p->id === $child->id);
            }
        }

        return $open->concat($reopened)->sortBy([['created_at', 'asc'], ['id', 'asc']])->values();
    }

    /**
     * True when the remainder split off from any of these closed periods has since been closed or moved,
     * so the periods can no longer be reopened and merged back.
     */
    public function remainderMoved(Collection $periods): bool
    {
        $children = RentalPeriod::whereIn('parent_rental_period_id', $periods->pluck('id'))
            ->whereIn('project_id', $periods->pluck('project_id')->unique())
            ->get();

        return $children->contains(fn ($child) => $child->status !== 'OPEN'
            || RentalPeriod::where('parent_rental_period_id', $child->id)->exists());
    }

    /**
     * Reopens periods closed by a return or damage, merging back the open remainder split off from each.
     */
    public function reopenPeriods(Collection $periods): void
    {
        foreach ($periods as $period) {
            $child = RentalPeriod::where('parent_rental_period_id', $period->id)
                ->where('project_id', $period->project_id)
                ->where('status', 'OPEN')
                ->first();
            $quantity = (float) $period->quantity + (float) ($child?->quantity ?? 0);
            $child?->delete();

            $period->update([
                'quantity' => $quantity,
                'rental_end_date' => null,
                'end_reason' => null,
                'status' => 'OPEN',
                'closed_at' => null,
                'closed_by_return_detail_id' => null,
                'closed_by_damage_detail_id' => null,
            ]);
        }
    }
}
