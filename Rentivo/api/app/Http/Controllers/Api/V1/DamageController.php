<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Damage;
use App\Services\DamageService;
use App\Services\NumberingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Damaged equipment: saved and posted in one step, like a return. Rental stops and is billed,
 * plus the damage charge typed per item, on one DAMAGE_RECOVERY invoice.
 */
class DamageController extends Controller
{
    public function __construct(
        private readonly DamageService $damageService,
        private readonly NumberingService $numberingService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Damage::with(['customer:id,name', 'project:id,name', 'invoice:id,invoice_number,grand_total,amount_paid,status'])
            ->withCount('damageDetails')
            ->when($request->customer_id, fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->project_id, fn ($q) => $q->where('project_id', $request->project_id))
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->when($request->search, fn ($q) => $q->where('damage_number', 'like', "%{$request->search}%"))
            ->orderByDesc('damage_date')
            ->orderByDesc('id');

        return response()->json($query->paginate($request->per_page ?? 25));
    }

    /** Live rental price for the damage form, up to the damage date. */
    public function quote(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => ['required', 'exists:projects,id'],
            'damage_date' => ['required', 'date'],
            'details' => ['present', 'array'],
            'details.*.dispatch_detail_id' => ['required', 'exists:dispatch_details,id'],
            'details.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'exclude_damage_id' => ['nullable', 'integer', 'exists:damages,id'],
        ]);

        return response()->json($this->damageService->quote(
            (int) $validated['project_id'],
            $validated['damage_date'],
            collect($validated['details'])->map(fn ($d) => ['dispatch_detail_id' => $d['dispatch_detail_id'], 'quantity' => $d['quantity']])->all(),
            isset($validated['exclude_damage_id']) ? (int) $validated['exclude_damage_id'] : null,
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());

        $damage = DB::transaction(function () use ($validated, $request) {
            $damage = Damage::create([
                ...$this->headerAttributes($validated),
                'damage_number' => $this->numberingService->next('DAMAGE'),
                'customer_id' => $validated['customer_id'],
                'project_id' => $validated['project_id'],
                'status' => 'DRAFT',
                'created_by' => $request->user()->id,
            ]);

            return $this->saveAndPost($damage, $validated, $request->user()->id);
        });

        return response()->json($damage->load(['customer:id,name', 'project:id,name', 'damageDetails.product:id,name,code']), 201);
    }

    public function show(Damage $damage): JsonResponse
    {
        $damage->load([
            'customer', 'project', 'warehouseLocation:id,name',
            'damageDetails.product:id,name,code,unit_of_measure',
            'damageDetails.sourceDispatchDetail.dispatch:id,dispatch_number,dispatch_date',
            'createdBy:id,name', 'postedBy:id,name',
            'invoice:id,invoice_number,invoice_date,subtotal,discount_total,tax_total,grand_total,amount_paid,status',
            'invoice.paymentAllocations.payment:id,receipt_number,payment_date,payment_method,reference_number',
        ]);

        return response()->json([...$damage->toArray(), 'lock_reason' => $this->damageService->lockReason($damage)]);
    }

    /**
     * Full edit: the posted damage is undone (stock, rental, invoice, payment) and saved again.
     * Customer and project cannot change.
     */
    public function update(Request $request, Damage $damage): JsonResponse
    {
        if ($damage->status === 'CANCELLED') {
            return response()->json(['message' => 'A cancelled damage cannot be edited.'], 422);
        }
        if ($reason = $this->damageService->lockReason($damage)) {
            return response()->json(['message' => $reason], 422);
        }

        $validated = $request->validate($this->rules(editing: true));

        $damage = DB::transaction(function () use ($damage, $validated, $request) {
            $numbers = $this->damageService->unpost($damage);

            $damage->update($this->headerAttributes($validated));
            $damage->damageDetails()->delete();

            return $this->saveAndPost($damage->fresh(), $validated, $request->user()->id, $numbers);
        });

        return response()->json($damage->load(['customer:id,name', 'project:id,name', 'damageDetails.product:id,name,code']));
    }

    public function destroy(Damage $damage): JsonResponse
    {
        if ($damage->status !== 'DRAFT') {
            return response()->json(['message' => 'Only DRAFT damages can be deleted.'], 422);
        }

        $damage->damageDetails()->delete();
        $damage->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function rules(bool $editing = false): array
    {
        return [
            'customer_id' => [$editing ? 'sometimes' : 'required', 'exists:customers,id'],
            'project_id' => [$editing ? 'sometimes' : 'required', 'exists:projects,id'],
            'damage_date' => ['required', 'date'],
            'warehouse_location_id' => ['required', 'exists:locations,id'],
            'remarks' => ['nullable', 'string'],
            'details' => ['required', 'array', 'min:1'],
            'details.*.source_dispatch_detail_id' => ['required', 'exists:dispatch_details,id'],
            'details.*.product_id' => ['required', 'exists:products,id'],
            'details.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'details.*.damage_amount' => ['required', 'numeric', 'min:0'],
            'details.*.disposition' => ['required', 'in:REPAIR,WRITE_OFF,RETURN_TO_AVAILABLE'],
            'details.*.damage_description' => ['nullable', 'string'],
            'amount_collected' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['nullable', 'in:CASH,BANK,UPI,CHEQUE,OTHER'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function headerAttributes(array $validated): array
    {
        return [
            'damage_date' => $validated['damage_date'],
            'warehouse_location_id' => $validated['warehouse_location_id'],
            'remarks' => $validated['remarks'] ?? null,
        ];
    }

    /**
     * @param  array{invoice_number?: ?string, receipt_number?: ?string}  $numbers
     */
    private function saveAndPost(Damage $damage, array $validated, int $userId, array $numbers = []): Damage
    {
        foreach ($validated['details'] as $detail) {
            $damage->damageDetails()->create($detail);
        }

        return $this->damageService->post(
            $damage,
            $userId,
            (float) ($validated['amount_collected'] ?? 0),
            $validated['payment_method'] ?? 'CASH',
            $validated['payment_reference'] ?? null,
            $numbers,
        );
    }
}
