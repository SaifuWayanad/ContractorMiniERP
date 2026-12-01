<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\PricingScenario;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductPricingTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
        $this->category = Category::create(['code' => 'SCF', 'name' => 'Scaffolding']);
    }

    public function test_scenario_can_be_created_on_the_spot_and_listed(): void
    {
        $this->postJson('/api/v1/pricing-scenarios', ['name' => 'Long term'])
            ->assertCreated()
            ->assertJsonPath('name', 'Long term');

        $this->postJson('/api/v1/pricing-scenarios', ['name' => 'Long term'])->assertUnprocessable();
        $this->getJson('/api/v1/pricing-scenarios')->assertJsonPath('data.0.name', 'Long term');
    }

    public function test_product_saves_several_scenario_prices_and_first_row_is_the_default(): void
    {
        $standard = PricingScenario::create(['name' => 'Standard']);
        $longTerm = PricingScenario::create(['name' => 'Long term']);

        $response = $this->postJson('/api/v1/products', [
            'category_id' => $this->category->id,
            'code' => 'P-1',
            'name' => 'Prop',
            'unit_of_measure' => 'Nos',
            'purchase_rate' => 2500.5,
            'prices' => [
                ['pricing_scenario_id' => $standard->id, 'minimum_rental_days' => 30, 'minimum_rental_amount' => 300, 'addon_amount_per_day' => 10],
                ['pricing_scenario_id' => $longTerm->id, 'minimum_rental_days' => 90, 'minimum_rental_amount' => 720, 'addon_amount_per_day' => 8],
            ],
        ])->assertCreated();

        $product = Product::findOrFail($response->json('id'));
        $this->assertSame('300.00', $product->minimum_rental_amount);
        $this->assertSame('2500.50', $product->purchase_rate);
        $this->assertSame([$standard->id, $longTerm->id], $product->prices->pluck('pricing_scenario_id')->all());

        $this->putJson("/api/v1/products/{$product->id}", [
            'prices' => [
                ['pricing_scenario_id' => $longTerm->id, 'minimum_rental_days' => 60, 'minimum_rental_amount' => 500, 'addon_amount_per_day' => 7],
            ],
        ])->assertOk()->assertJsonCount(1, 'prices')->assertJsonPath('prices.0.scenario.name', 'Long term');

        $product->refresh();
        $this->assertSame('60.00', $product->minimum_rental_days);
        $this->assertSame('7.00', $product->addon_amount_per_day);
    }

    public function test_a_scenario_cannot_be_repeated_on_one_product(): void
    {
        $standard = PricingScenario::create(['name' => 'Standard']);
        $row = ['pricing_scenario_id' => $standard->id, 'minimum_rental_days' => 1, 'minimum_rental_amount' => 0, 'addon_amount_per_day' => 0];

        $this->postJson('/api/v1/products', [
            'category_id' => $this->category->id, 'code' => 'P-2', 'name' => 'Clamp', 'unit_of_measure' => 'Nos',
            'prices' => [$row, $row],
        ])->assertUnprocessable()->assertJsonValidationErrors(['prices.0.pricing_scenario_id']);
    }
}
