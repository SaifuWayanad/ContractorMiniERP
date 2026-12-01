<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryBalance;
use App\Models\InventoryOpening;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductMovement;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryOpeningTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private Location $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
        $category = Category::create(['code' => 'SCAF', 'name' => 'Scaffolding']);
        $this->product = Product::create([
            'category_id' => $category->id, 'code' => 'SCAF-002', 'name' => 'Adjustable Prop',
            'unit_of_measure' => 'Piece', 'minimum_rental_days' => 1, 'minimum_rental_amount' => 15, 'addon_amount_per_day' => 15,
        ]);
        $this->warehouse = Location::create(['code' => 'WH-KOC', 'name' => 'Kochi Main Warehouse', 'location_type' => 'WAREHOUSE']);
    }

    public function test_adding_an_opening_puts_the_stock_in_the_warehouse_balance_at_once(): void
    {
        $this->postJson('/api/v1/inventory/openings', $this->payload(120))
            ->assertCreated()
            ->assertJsonPath('status', 'POSTED');

        $this->assertSame(120.0, (float) InventoryBalance::where('product_id', $this->product->id)
            ->where('location_type', 'WAREHOUSE')->where('location_id', $this->warehouse->id)->value('quantity_on_hand'));
        $this->assertSame(1, ProductMovement::where('movement_type', 'OPENING')->count());
        $this->getJson('/api/v1/inventory/balances')->assertJsonPath('data.0.quantity_on_hand', '120.000');
    }

    public function test_a_second_opening_for_the_same_product_and_location_is_rejected_and_saves_nothing(): void
    {
        $this->postJson('/api/v1/inventory/openings', $this->payload(120))->assertCreated();

        $this->postJson('/api/v1/inventory/openings', $this->payload(50))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['product_id']);

        $this->assertSame(1, InventoryOpening::count());
        $this->assertSame(120.0, (float) InventoryBalance::where('product_id', $this->product->id)->value('quantity_on_hand'));
    }

    public function test_editing_the_quantity_adjusts_the_balance_and_the_movement(): void
    {
        $id = $this->postJson('/api/v1/inventory/openings', $this->payload(120))->json('id');

        $this->putJson("/api/v1/inventory/openings/{$id}", $this->payload(150))->assertOk()->assertJsonPath('quantity', '150.000');
        $this->assertSame(150.0, $this->warehouseQuantity($this->warehouse));

        $this->putJson("/api/v1/inventory/openings/{$id}", $this->payload(90))->assertOk();
        $this->assertSame(90.0, $this->warehouseQuantity($this->warehouse));
        $this->assertSame(90.0, (float) ProductMovement::where('movement_type', 'OPENING')->sole()->quantity);
    }

    public function test_moving_an_opening_to_another_warehouse_moves_its_stock(): void
    {
        $id = $this->postJson('/api/v1/inventory/openings', $this->payload(120))->json('id');
        $other = Location::create(['code' => 'WH-TVM', 'name' => 'Trivandrum Warehouse', 'location_type' => 'WAREHOUSE']);

        $this->putJson("/api/v1/inventory/openings/{$id}", [...$this->payload(100), 'location_id' => $other->id])->assertOk();

        $this->assertSame(0.0, $this->warehouseQuantity($this->warehouse));
        $this->assertSame(100.0, $this->warehouseQuantity($other));
        $this->assertSame($other->id, ProductMovement::where('movement_type', 'OPENING')->sole()->to_location_id);
    }

    public function test_an_opening_cannot_be_reduced_below_the_stock_still_in_the_warehouse(): void
    {
        $id = $this->postJson('/api/v1/inventory/openings', $this->payload(120))->json('id');
        app(InventoryService::class)->decrementBalance($this->product->id, 'WAREHOUSE', $this->warehouse->id, 100);

        $this->putJson("/api/v1/inventory/openings/{$id}", $this->payload(10))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity']);

        $this->assertSame(20.0, $this->warehouseQuantity($this->warehouse));
        $this->assertSame(120.0, (float) InventoryOpening::find($id)->quantity);
    }

    private function warehouseQuantity(Location $location): float
    {
        return (float) InventoryBalance::where('product_id', $this->product->id)
            ->where('location_type', 'WAREHOUSE')->where('location_id', $location->id)->value('quantity_on_hand');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(float $quantity): array
    {
        return [
            'location_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'quantity' => $quantity,
            'opening_date' => '2026-11-30',
        ];
    }
}
