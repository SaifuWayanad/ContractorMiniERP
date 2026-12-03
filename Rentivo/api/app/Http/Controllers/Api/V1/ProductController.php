<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventoryBalance;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Product::with(['category:id,name,code', 'prices.scenario:id,name'])
            ->when($request->search, fn ($q) => $q->where('name', 'like', "%{$request->search}%")->orWhere('code', 'like', "%{$request->search}%"))
            ->when($request->category_id, fn ($q) => $q->where('category_id', $request->category_id))
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy($request->sort_by ?? 'name', $request->sort_dir ?? 'asc');

        return response()->json($query->paginate($request->per_page ?? 25));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'code' => ['nullable', 'string', 'max:50', 'unique:products'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'unit_of_measure' => ['required', 'string', 'max:50'],
            'tracking_method' => ['in:QUANTITY,SERIALIZED'],
            'minimum_rental_days' => ['required_without:prices', 'numeric', 'min:0'],
            'minimum_rental_amount' => ['required_without:prices', 'numeric', 'min:0'],
            'addon_amount_per_day' => ['required_without:prices', 'numeric', 'min:0'],
            'purchase_rate' => ['nullable', 'numeric', 'min:0'],
            'default_tax_rate_id' => ['nullable', 'exists:tax_rates,id'],
            'is_active' => ['boolean'],
            ...$this->priceRules(),
        ]);

        $validated['created_by'] = $request->user()->id;

        $product = DB::transaction(function () use ($validated) {
            $product = Product::create($this->withDefaultPrice(Arr::except($validated, 'prices'), $validated['prices'] ?? null));
            $this->syncPrices($product, $validated['prices'] ?? null);

            return $product;
        });

        return response()->json($product->load(['category:id,name', 'prices.scenario:id,name']), 201);
    }

    public function show(Product $product): JsonResponse
    {
        $product->load(['category', 'defaultTaxRate', 'prices.scenario:id,name']);

        $product->current_stock = InventoryBalance::where('product_id', $product->id)
            ->get()
            ->groupBy('location_type')
            ->map(fn ($rows) => $rows->sum('quantity_on_hand'));

        return response()->json($product);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['sometimes', 'exists:categories,id'],
            'code' => ['sometimes', 'string', 'max:50', 'unique:products,code,'.$product->id],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'unit_of_measure' => ['sometimes', 'string', 'max:50'],
            'tracking_method' => ['in:QUANTITY,SERIALIZED'],
            'minimum_rental_days' => ['sometimes', 'numeric', 'min:0'],
            'minimum_rental_amount' => ['sometimes', 'numeric', 'min:0'],
            'addon_amount_per_day' => ['sometimes', 'numeric', 'min:0'],
            'purchase_rate' => ['nullable', 'numeric', 'min:0'],
            'default_tax_rate_id' => ['nullable', 'exists:tax_rates,id'],
            'is_active' => ['boolean'],
            ...$this->priceRules(),
        ]);

        $validated['updated_by'] = $request->user()->id;

        DB::transaction(function () use ($product, $validated) {
            $product->update($this->withDefaultPrice(Arr::except($validated, 'prices'), $validated['prices'] ?? null));
            $this->syncPrices($product, $validated['prices'] ?? null);
        });

        return response()->json($product->fresh()->load(['category:id,name', 'prices.scenario:id,name']));
    }

    public function destroy(Product $product): JsonResponse
    {
        return response()->json(['message' => 'Products cannot be deleted; set is_active to false.'], 422);
    }

    /**
     * Validation rules for the scenario-wise price rows.
     *
     * @return array<string, array<int, string>>
     */
    private function priceRules(): array
    {
        return [
            'prices' => ['sometimes', 'array', 'min:1'],
            'prices.*.pricing_scenario_id' => ['required', 'distinct', 'exists:pricing_scenarios,id'],
            'prices.*.minimum_rental_days' => ['required', 'numeric', 'min:0'],
            'prices.*.minimum_rental_amount' => ['required', 'numeric', 'min:0'],
            'prices.*.addon_amount_per_day' => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * The first price row is the product's default price, which dispatches snapshot.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>|null  $prices
     * @return array<string, mixed>
     */
    private function withDefaultPrice(array $attributes, ?array $prices): array
    {
        if (empty($prices)) {
            return $attributes;
        }

        $default = array_values($prices)[0];

        return array_merge($attributes, Arr::only($default, ['minimum_rental_days', 'minimum_rental_amount', 'addon_amount_per_day']));
    }

    /**
     * Replace the product's price rows with the submitted ones, keeping their order.
     *
     * @param  array<int, array<string, mixed>>|null  $prices
     */
    private function syncPrices(Product $product, ?array $prices): void
    {
        if ($prices === null) {
            return;
        }

        $product->prices()->delete();

        foreach (array_values($prices) as $index => $price) {
            $product->prices()->create([
                'pricing_scenario_id' => $price['pricing_scenario_id'],
                'minimum_rental_days' => $price['minimum_rental_days'],
                'minimum_rental_amount' => $price['minimum_rental_amount'],
                'addon_amount_per_day' => $price['addon_amount_per_day'],
                'sort_order' => $index,
            ]);
        }
    }
}
