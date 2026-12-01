<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventoryOpening;
use App\Models\ProductMovement;
use App\Services\InventoryService;
use App\Services\NumberingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryOpeningController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly NumberingService $numberingService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = InventoryOpening::with(['location:id,name,code', 'product:id,name,code,unit_of_measure'])
            ->when($request->location_id, fn ($q) => $q->where('location_id', $request->location_id))
            ->when($request->product_id, fn ($q) => $q->where('product_id', $request->product_id))
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->orderBy('opening_date', 'desc');

        return response()->json($query->paginate($request->per_page ?? 25));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'location_id' => ['required', 'exists:locations,id'],
            'product_id' => ['required', 'exists:products,id'],
            'quantity' => ['required', 'numeric', 'min:0.001'],
            'opening_date' => ['required', 'date'],
            'remarks' => ['nullable', 'string'],
        ]);

        $opening = DB::transaction(function () use ($validated, $request) {
            $opening = InventoryOpening::create([
                ...$validated,
                'opening_number' => $this->numberingService->next('OPENING'),
                'status' => 'DRAFT',
                'created_by' => $request->user()->id,
            ]);
            $this->postOpening($opening, $request->user()->id);

            return $opening;
        });

        return response()->json($opening->fresh()->load(['location:id,name', 'product:id,name,code']), 201);
    }

    public function show(InventoryOpening $opening): JsonResponse
    {
        return response()->json($opening->load(['location', 'product', 'createdBy:id,name']));
    }

    /**
     * Edits an opening. A posted opening's stock is moved with it: the old quantity leaves the old
     * warehouse balance, the new quantity is added to the new one and its movement is rewritten.
     */
    public function update(Request $request, InventoryOpening $opening): JsonResponse
    {
        if (! in_array($opening->status, ['DRAFT', 'POSTED'], true)) {
            return response()->json(['message' => 'Cancelled openings cannot be edited.'], 422);
        }

        $validated = $request->validate([
            'location_id' => ['sometimes', 'exists:locations,id'],
            'product_id' => ['sometimes', 'exists:products,id'],
            'quantity' => ['sometimes', 'numeric', 'min:0.001'],
            'opening_date' => ['sometimes', 'date'],
            'remarks' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($opening, $validated) {
            if ($opening->status !== 'POSTED') {
                $opening->update($validated);

                return;
            }

            $old = $opening->only(['product_id', 'location_id', 'quantity']);
            $opening->fill($validated);
            $this->ensureNoOtherOpening($opening);

            $sameBalance = (int) $old['product_id'] === (int) $opening->product_id && (int) $old['location_id'] === (int) $opening->location_id;
            $leaving = $sameBalance ? (float) $old['quantity'] - (float) $opening->quantity : (float) $old['quantity'];

            if ($leaving > 0) {
                $balance = $this->inventoryService->lockBalance($old['product_id'], 'WAREHOUSE', $old['location_id']);
                if ((float) $balance->quantity_on_hand < $leaving) {
                    throw ValidationException::withMessages([
                        'quantity' => ['Only '.(float) $balance->quantity_on_hand.' of this opening is still in the warehouse; the rest has already gone out, so it cannot be reduced or moved by '.$leaving.'.'],
                    ]);
                }
            }

            if ($sameBalance) {
                $delta = (float) $opening->quantity - (float) $old['quantity'];
                if ($delta > 0) {
                    $this->inventoryService->incrementBalance($opening->product_id, 'WAREHOUSE', $opening->location_id, $delta);
                } elseif ($delta < 0) {
                    $this->inventoryService->decrementBalance($opening->product_id, 'WAREHOUSE', $opening->location_id, -$delta);
                }
            } else {
                $this->inventoryService->decrementBalance($old['product_id'], 'WAREHOUSE', $old['location_id'], (float) $old['quantity']);
                $this->inventoryService->incrementBalance($opening->product_id, 'WAREHOUSE', $opening->location_id, (float) $opening->quantity);
            }

            $opening->save();

            ProductMovement::where('source_type', InventoryOpening::class)
                ->where('source_id', $opening->id)
                ->where('movement_type', 'OPENING')
                ->update([
                    'product_id' => $opening->product_id,
                    'to_location_id' => $opening->location_id,
                    'quantity' => $opening->quantity,
                    'movement_date' => $opening->opening_date,
                ]);
        });

        return response()->json($opening->fresh()->load(['location:id,name', 'product:id,name,code,unit_of_measure']));
    }

    public function destroy(InventoryOpening $opening): JsonResponse
    {
        if ($opening->status !== 'DRAFT') {
            return response()->json(['message' => 'Only DRAFT openings can be deleted.'], 422);
        }

        $opening->delete();

        return response()->json(null, 204);
    }

    public function post(Request $request, InventoryOpening $opening): JsonResponse
    {
        if ($opening->status !== 'DRAFT') {
            return response()->json(['message' => 'Opening is already posted or cancelled.'], 422);
        }

        DB::transaction(fn () => $this->postOpening($opening, $request->user()->id));

        return response()->json($opening->fresh()->load(['location:id,name', 'product:id,name,code']));
    }

    public function cancel(Request $request, InventoryOpening $opening): JsonResponse
    {
        if ($opening->status !== 'DRAFT') {
            return response()->json(['message' => 'Only DRAFT openings can be cancelled.'], 422);
        }

        $opening->update(['status' => 'CANCELLED']);

        return response()->json($opening->fresh());
    }

    /**
     * Adds the opening quantity to the warehouse balance and records the movement.
     *
     * @throws ValidationException when this product already has an opening at this location
     */
    private function postOpening(InventoryOpening $opening, int $userId): void
    {
        $this->ensureNoOtherOpening($opening);

        $this->inventoryService->incrementBalance(
            $opening->product_id, 'WAREHOUSE', $opening->location_id, $opening->quantity
        );

        $this->inventoryService->createMovement([
            'product_id' => $opening->product_id,
            'movement_type' => 'OPENING',
            'source_type' => InventoryOpening::class,
            'source_id' => $opening->id,
            'to_location_type' => 'WAREHOUSE',
            'to_location_id' => $opening->location_id,
            'quantity' => $opening->quantity,
            'movement_date' => $opening->opening_date,
            'status' => 'POSTED',
            'created_by' => $userId,
            'posted_by' => $userId,
        ]);

        $opening->update([
            'status' => 'POSTED',
            'posted_by' => $userId,
            'posted_at' => now(),
        ]);
    }

    /**
     * @throws ValidationException when another posted opening exists for this product at this location
     */
    private function ensureNoOtherOpening(InventoryOpening $opening): void
    {
        $existing = InventoryOpening::where('product_id', $opening->product_id)
            ->where('location_id', $opening->location_id)
            ->where('status', 'POSTED')
            ->when($opening->exists, fn ($q) => $q->whereKeyNot($opening->id))
            ->exists();

        if ($existing) {
            throw ValidationException::withMessages([
                'product_id' => ['An opening already exists for this product at this location.'],
            ]);
        }
    }
}
