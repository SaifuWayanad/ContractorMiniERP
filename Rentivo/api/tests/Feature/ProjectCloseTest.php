<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectClosure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectCloseTest extends TestCase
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
            'quantity_on_hand' => 50, 'quantity_reserved' => 0,
        ]);
    }

    public function test_project_with_equipment_at_site_cannot_be_closed(): void
    {
        $this->dispatch(5);

        $this->postJson("/api/v1/projects/{$this->project->id}/closure/close")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Return all equipment from the site before closing. Still at site: 5.');

        $this->assertSame('ACTIVE', $this->project->fresh()->status);
        $this->assertSame(0, ProjectClosure::count());
    }

    public function test_project_closes_in_one_step_once_everything_is_returned(): void
    {
        $detailId = $this->dispatch(5);
        $this->postJson('/api/v1/returns', [
            'customer_id' => $this->customer->id, 'project_id' => $this->project->id,
            'return_date' => '2026-11-25', 'warehouse_location_id' => $this->warehouse->id,
            'details' => [['dispatch_detail_id' => $detailId, 'product_id' => $this->product->id, 'quantity_returned' => 5, 'condition' => 'GOOD']],
            'amount_collected' => 100, 'payment_method' => 'CASH',
        ])->assertCreated();

        $this->postJson("/api/v1/projects/{$this->project->id}/closure/close", [
            'closure_date' => '2026-11-26', 'closure_notes' => 'Site handed over',
        ])->assertOk()
            ->assertJsonPath('status', 'CLOSED')
            ->assertJsonPath('total_dispatched_quantity', '5.000')
            ->assertJsonPath('total_returned_quantity', '5.000')
            ->assertJsonPath('total_invoiced_amount', '450.00')
            ->assertJsonPath('financial_outstanding', '350.00')
            ->assertJsonPath('closure_notes', 'Site handed over')
            ->assertJsonPath('project.status', 'CLOSED');

        $this->assertSame('2026-11-26', $this->project->fresh()->actual_closure_date->toDateString());
        $this->postJson("/api/v1/projects/{$this->project->id}/closure/close")->assertUnprocessable();
    }

    private function dispatch(float $quantity): int
    {
        $id = $this->postJson('/api/v1/dispatches', [
            'customer_id' => $this->customer->id, 'project_id' => $this->project->id,
            'source_location_id' => $this->warehouse->id, 'dispatch_date' => '2026-11-20',
            'details' => [['product_id' => $this->product->id, 'quantity' => $quantity]],
        ])->assertCreated()->json('id');

        return $this->getJson("/api/v1/dispatches/{$id}")->json('dispatch_details.0.id');
    }
}
