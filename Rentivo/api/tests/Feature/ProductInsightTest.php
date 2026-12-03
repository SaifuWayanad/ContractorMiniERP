<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductInsightTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_insights_show_stock_split_sites_on_rent_and_history(): void
    {
        Carbon::setTestNow('2026-11-30');
        Sanctum::actingAs(User::factory()->create());

        $category = Category::create(['code' => 'SCAF', 'name' => 'Scaffolding']);
        $product = Product::create([
            'category_id' => $category->id, 'code' => 'SCAF-002', 'name' => 'Adjustable Prop',
            'unit_of_measure' => 'Piece', 'minimum_rental_days' => 5, 'minimum_rental_amount' => 50, 'addon_amount_per_day' => 10, 'purchase_rate' => 1200,
        ]);
        $warehouse = Location::create(['code' => 'WH-KOC', 'name' => 'Kochi Main Warehouse', 'location_type' => 'WAREHOUSE']);
        $customer = Customer::create(['code' => 'CUST-001', 'name' => 'Arjun Menon']);
        $project = Project::create(['customer_id' => $customer->id, 'code' => 'PRJ-001', 'name' => 'Site 1', 'start_date' => '2026-11-01', 'status' => 'ACTIVE']);
        InventoryBalance::create([
            'product_id' => $product->id, 'location_type' => 'WAREHOUSE', 'location_id' => $warehouse->id,
            'quantity_on_hand' => 100, 'quantity_reserved' => 0,
        ]);

        $this->postJson('/api/v1/dispatches', [
            'customer_id' => $customer->id, 'project_id' => $project->id, 'source_location_id' => $warehouse->id,
            'dispatch_date' => '2026-11-21',
            'details' => [['product_id' => $product->id, 'quantity' => 30, 'expected_return_date' => '2026-11-25']],
        ])->assertCreated();

        // 10 days inclusive: ₹50 for 5 days + 5 × ₹10 = ₹100 a piece, × 30 pieces.
        $this->getJson("/api/v1/products/{$product->id}/insights")
            ->assertOk()
            ->assertJsonPath('stock.in_warehouse', 70)
            ->assertJsonPath('stock.at_sites', 30)
            ->assertJsonPath('stock.total', 100)
            ->assertJsonPath('stock.value_at_cost', 120000)
            ->assertJsonPath('stock.warehouses.0.name', 'Kochi Main Warehouse')
            ->assertJsonPath('sites.0.project_name', 'Site 1')
            ->assertJsonPath('sites.0.customer_name', 'Arjun Menon')
            ->assertJsonPath('sites.0.days_on_rent', 10)
            ->assertJsonPath('sites.0.is_overdue', true)
            ->assertJsonPath('sites.0.running_rent', 3000)
            ->assertJsonPath('lifetime.dispatches', 1)
            ->assertJsonPath('lifetime.dispatched_quantity', 30)
            ->assertJsonPath('history.0.movement_type', 'DISPATCH')
            ->assertJsonPath('history.0.from', 'Kochi Main Warehouse')
            ->assertJsonPath('history.0.to', 'Site 1');
    }
}
