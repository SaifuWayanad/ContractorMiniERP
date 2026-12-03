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
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Project $project;

    private Location $warehouse;

    private Product $product;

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
        $this->customer = Customer::create(['code' => 'CUST-001', 'name' => 'Arjun Menon']);
        $this->project = Project::create([
            'customer_id' => $this->customer->id, 'code' => 'PRJ-001', 'name' => 'Site 1',
            'start_date' => '2026-11-01', 'status' => 'ACTIVE',
        ]);
        InventoryBalance::create([
            'product_id' => $this->product->id, 'location_type' => 'WAREHOUSE', 'location_id' => $this->warehouse->id,
            'quantity_on_hand' => 500, 'quantity_reserved' => 0,
        ]);

        // Dispatch 10, return 4 (6 days @ 15/day = 90 each => 360), billed at 300 with 100 collected.
        $dispatchId = $this->postJson('/api/v1/dispatches', [
            'customer_id' => $this->customer->id, 'project_id' => $this->project->id,
            'source_location_id' => $this->warehouse->id, 'dispatch_date' => '2026-11-20',
            'details' => [['product_id' => $this->product->id, 'quantity' => 10]],
        ])->assertCreated()->json('id');
        $detailId = $this->getJson("/api/v1/dispatches/{$dispatchId}")->json('dispatch_details.0.id');

        $this->postJson('/api/v1/returns', [
            'customer_id' => $this->customer->id, 'project_id' => $this->project->id,
            'return_date' => '2026-11-25', 'warehouse_location_id' => $this->warehouse->id,
            'details' => [['dispatch_detail_id' => $detailId, 'product_id' => $this->product->id, 'quantity_returned' => 4, 'condition' => 'GOOD']],
            'actual_amount' => 300, 'amount_collected' => 100, 'payment_method' => 'CASH',
        ])->assertCreated();
    }

    public function test_equipment_at_sites_lists_what_is_still_out(): void
    {
        $this->getJson('/api/v1/reports/project-outstanding')->assertOk()
            ->assertJsonPath('data.0.customer_name', 'Arjun Menon')
            ->assertJsonPath('data.0.project_name', 'Site 1')
            ->assertJsonPath('data.0.product_name', 'Adjustable Prop')
            ->assertJsonPath('data.0.quantity', 6)
            ->assertJsonPath('data.0.out_since', '2026-11-20')
            ->assertJsonPath('totals.quantity', 6);

        $this->getJson('/api/v1/reports/customer-outstanding')->assertOk()
            ->assertJsonPath('data.0.customer_name', 'Arjun Menon')
            ->assertJsonPath('data.0.total_quantity', 6);
    }

    public function test_inventory_reports_show_named_locations(): void
    {
        $this->getJson('/api/v1/reports/available-inventory')->assertOk()
            ->assertJsonPath('data.0.location_name', 'Kochi Main Warehouse')
            ->assertJsonPath('data.0.quantity_available', 494);

        $this->getJson('/api/v1/reports/inventory-by-location')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('totals.quantity', 500);
    }

    public function test_item_movement_lists_dispatch_and_return(): void
    {
        $this->getJson('/api/v1/reports/item-movement?product_id='.$this->product->id)->assertOk()
            ->assertJsonPath('data.0.movement_type', 'RETURN')
            ->assertJsonPath('data.1.movement_type', 'DISPATCH')
            ->assertJsonPath('data.1.from', 'Kochi Main Warehouse')
            ->assertJsonPath('data.1.to', 'Site 1');
    }

    public function test_financial_reports_reflect_the_return_invoice(): void
    {
        $this->getJson('/api/v1/reports/invoice-register')->assertOk()
            ->assertJsonPath('data.0.standard_amount', 360)
            ->assertJsonPath('data.0.discount_total', 60)
            ->assertJsonPath('data.0.grand_total', 300)
            ->assertJsonPath('data.0.balance', 200);

        $this->getJson('/api/v1/reports/customer-financial-outstanding')->assertOk()
            ->assertJsonPath('data.0.customer_name', 'Arjun Menon')
            ->assertJsonPath('data.0.outstanding', 200);

        $this->getJson('/api/v1/reports/rental-revenue')->assertOk()
            ->assertJsonPath('data.0.month', '2026-11')
            ->assertJsonPath('data.0.revenue', 300)
            ->assertJsonPath('data.0.collected', 100);

    }

    public function test_reports_without_records_return_empty_lists(): void
    {
        foreach (['lost-equipment', 'damaged-equipment', 'project-closures'] as $report) {
            $this->getJson("/api/v1/reports/{$report}")->assertOk()->assertJsonPath('count', 0);
        }
    }
}
