<?php

namespace App\Services;

use App\Models\DamageDetail;
use App\Models\Dispatch;
use App\Models\InvoiceDetail;
use App\Models\LossDetail;
use App\Models\ProductMovement;
use App\Models\RentalPeriod;
use App\Models\ReturnDetail;
use App\Models\TransferDetail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DispatchService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly NumberingService $numberingService,
    ) {}

    public function post(Dispatch $dispatch, int $postedBy): void
    {
        DB::transaction(function () use ($dispatch, $postedBy) {
            if (in_array($dispatch->status, ['POSTED', 'CANCELLED'], true)) {
                throw ValidationException::withMessages(['status' => ["A {$dispatch->status} dispatch cannot be posted."]]);
            }

            if (! in_array($dispatch->project->status, ['ACTIVE'])) {
                throw ValidationException::withMessages(['project' => ['Project must be ACTIVE to dispatch equipment.']]);
            }

            foreach ($dispatch->dispatchDetails as $detail) {
                $warehouseBalance = $this->inventoryService->lockBalance(
                    $detail->product_id,
                    'WAREHOUSE',
                    $dispatch->source_location_id
                );

                if ($warehouseBalance->quantity_on_hand < $detail->quantity) {
                    throw ValidationException::withMessages([
                        'quantity' => [sprintf(
                            'Not enough stock for %s. Requested %s, only %s %s available in the warehouse.',
                            $detail->product->name,
                            $this->formatQuantity($detail->quantity),
                            $this->formatQuantity($warehouseBalance->quantity_on_hand),
                            $detail->product->unit_of_measure,
                        )],
                    ]);
                }

                $this->inventoryService->decrementBalance(
                    $detail->product_id, 'WAREHOUSE', $dispatch->source_location_id, $detail->quantity
                );
                $this->inventoryService->incrementBalance(
                    $detail->product_id, 'PROJECT', $dispatch->project_id, $detail->quantity
                );

                $this->inventoryService->createMovement([
                    'product_id' => $detail->product_id,
                    'movement_type' => 'DISPATCH',
                    'source_type' => Dispatch::class,
                    'source_id' => $dispatch->id,
                    'source_detail_id' => $detail->id,
                    'from_location_type' => 'WAREHOUSE',
                    'from_location_id' => $dispatch->source_location_id,
                    'to_location_type' => 'PROJECT',
                    'to_location_id' => $dispatch->project_id,
                    'quantity' => $detail->quantity,
                    'movement_date' => $dispatch->dispatch_date,
                    'status' => 'POSTED',
                    'created_by' => $postedBy,
                    'posted_by' => $postedBy,
                ]);

                RentalPeriod::create([
                    'source_dispatch_detail_id' => $detail->id,
                    'customer_id' => $dispatch->customer_id,
                    'project_id' => $dispatch->project_id,
                    'product_id' => $detail->product_id,
                    'quantity' => $detail->quantity,
                    'rental_start_date' => $dispatch->dispatch_date,
                    'minimum_rental_days_snapshot' => $detail->minimum_rental_days_snapshot,
                    'minimum_rental_amount_snapshot' => $detail->minimum_rental_amount_snapshot,
                    'addon_amount_per_day_snapshot' => $detail->addon_amount_per_day_snapshot,
                    'tax_rate_snapshot' => $detail->tax_rate_snapshot,
                    'status' => 'OPEN',
                ]);
            }

            $dispatch->update([
                'status' => 'POSTED',
                'posted_by' => $postedBy,
                'posted_at' => now(),
            ]);
        });
    }

    /**
     * Undo a posted dispatch: stock goes back to the source warehouse, its movements and
     * rental periods are removed, and the dispatch returns to DRAFT. Only allowed while
     * nothing downstream (return, transfer, loss, damage, invoice) references it.
     */
    public function unpost(Dispatch $dispatch): void
    {
        DB::transaction(function () use ($dispatch) {
            if ($dispatch->status !== 'POSTED') {
                return;
            }

            $this->assertNotUsedDownstream($dispatch);
            $detailIds = $dispatch->dispatchDetails->pluck('id');

            foreach ($dispatch->dispatchDetails as $detail) {
                $this->inventoryService->lockBalance($detail->product_id, 'PROJECT', $dispatch->project_id);
                $this->inventoryService->decrementBalance(
                    $detail->product_id, 'PROJECT', $dispatch->project_id, $detail->quantity
                );
                $this->inventoryService->incrementBalance(
                    $detail->product_id, 'WAREHOUSE', $dispatch->source_location_id, $detail->quantity
                );
            }

            ProductMovement::where('source_type', Dispatch::class)->where('source_id', $dispatch->id)->delete();
            RentalPeriod::whereIn('source_dispatch_detail_id', $detailIds)->delete();

            $dispatch->update(['status' => 'DRAFT', 'posted_by' => null, 'posted_at' => null]);
        });
    }

    /** Why a posted dispatch can no longer be changed, or null if it still can. */
    public function lockReason(Dispatch $dispatch): ?string
    {
        if ($dispatch->status !== 'POSTED') {
            return null;
        }

        $detailIds = $dispatch->dispatchDetails()->pluck('id');
        $periods = RentalPeriod::whereIn('source_dispatch_detail_id', $detailIds)->get(['id', 'status']);

        $checks = [
            'returned' => ReturnDetail::whereIn('dispatch_detail_id', $detailIds)
                ->whereHas('equipmentReturn', fn ($q) => $q->where('status', '!=', 'CANCELLED'))->exists(),
            'transferred' => TransferDetail::whereIn('source_dispatch_detail_id', $detailIds)
                ->whereHas('transfer', fn ($q) => $q->where('status', '!=', 'CANCELLED'))->exists(),
            'recorded as lost' => LossDetail::whereIn('source_dispatch_detail_id', $detailIds)
                ->whereHas('loss', fn ($q) => $q->where('status', '!=', 'CANCELLED'))->exists(),
            'recorded as damaged' => DamageDetail::whereIn('source_dispatch_detail_id', $detailIds)
                ->whereHas('damage', fn ($q) => $q->where('status', '!=', 'CANCELLED'))->exists(),
            'invoiced' => InvoiceDetail::where(fn ($q) => $q
                ->whereIn('dispatch_detail_id', $detailIds)
                ->orWhereIn('rental_period_id', $periods->pluck('id')))->exists(),
            'partly closed' => $periods->contains(fn ($p) => $p->status !== 'OPEN'),
        ];

        foreach ($checks as $what => $hit) {
            if ($hit) {
                return "Items on this dispatch have already been {$what}, so it can no longer be edited or cancelled.";
            }
        }

        return null;
    }

    private function assertNotUsedDownstream(Dispatch $dispatch): void
    {
        if ($reason = $this->lockReason($dispatch)) {
            throw ValidationException::withMessages(['dispatch' => [$reason]]);
        }
    }

    private function formatQuantity(float|string $quantity): string
    {
        return rtrim(rtrim(number_format((float) $quantity, 3, '.', ''), '0'), '.');
    }
}
