<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PricingScenario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PricingScenarioController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = PricingScenario::query()
            ->when($request->search, fn ($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('name');

        return response()->json($query->paginate($request->per_page ?? 200));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:pricing_scenarios,name'],
            'is_active' => ['boolean'],
        ]);

        $validated['created_by'] = $request->user()->id;

        return response()->json(PricingScenario::create($validated), 201);
    }

    public function update(Request $request, PricingScenario $pricingScenario): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255', 'unique:pricing_scenarios,name,'.$pricingScenario->id],
            'is_active' => ['boolean'],
        ]);

        $pricingScenario->update($validated);

        return response()->json($pricingScenario->fresh());
    }
}
