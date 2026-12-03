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

class ProjectDeleteTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
        $this->customer = Customer::create(['code' => 'CUST-001', 'name' => 'Arjun Menon']);
    }

    public function test_new_project_defaults_to_active(): void
    {
        $this->postJson('/api/v1/projects', [
            'customer_id' => $this->customer->id, 'code' => 'PRJ-001', 'name' => 'Site 1', 'start_date' => '2026-11-01',
        ])->assertCreated()->assertJsonPath('status', 'ACTIVE');
    }

    public function test_project_without_transactions_can_be_deleted(): void
    {
        $project = $this->makeProject('PRJ-001');

        $this->getJson('/api/v1/projects')->assertJsonPath('data.0.has_transactions', false);
        $this->deleteJson("/api/v1/projects/{$project->id}")->assertNoContent();
        $this->assertModelMissing($project);
    }

    public function test_project_with_a_dispatch_cannot_be_deleted(): void
    {
        $project = $this->makeProject('PRJ-001');
        $category = Category::create(['code' => 'SCAF', 'name' => 'Scaffolding']);
        $product = Product::create([
            'category_id' => $category->id, 'code' => 'SCAF-002', 'name' => 'Adjustable Prop',
            'unit_of_measure' => 'Piece', 'minimum_rental_days' => 1, 'minimum_rental_amount' => 15, 'addon_amount_per_day' => 15,
        ]);
        $warehouse = Location::create(['code' => 'WH-KOC', 'name' => 'Kochi Main Warehouse', 'location_type' => 'WAREHOUSE']);
        InventoryBalance::create([
            'product_id' => $product->id, 'location_type' => 'WAREHOUSE', 'location_id' => $warehouse->id,
            'quantity_on_hand' => 50, 'quantity_reserved' => 0,
        ]);
        $this->postJson('/api/v1/dispatches', [
            'customer_id' => $this->customer->id, 'project_id' => $project->id,
            'source_location_id' => $warehouse->id, 'dispatch_date' => '2026-11-20',
            'details' => [['product_id' => $product->id, 'quantity' => 5]],
        ])->assertCreated();

        $this->getJson('/api/v1/projects')->assertJsonPath('data.0.has_transactions', true);
        $this->deleteJson("/api/v1/projects/{$project->id}")->assertUnprocessable();
        $this->assertModelExists($project);
    }

    private function makeProject(string $code): Project
    {
        return Project::create([
            'customer_id' => $this->customer->id, 'code' => $code, 'name' => 'Site 1',
            'start_date' => '2026-11-01', 'status' => 'ACTIVE',
        ]);
    }
}
