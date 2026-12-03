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

class ReturnableDispatchDetailsTest extends TestCase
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
    }

    public function test_posted_dispatch_lines_are_returnable_with_available_quantity(): void
    {
        $dispatchId = $this->createDispatch(100);

        $this->getJson("/api/v1/dispatch-details?project_id={$this->project->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product.code', 'SCAF-002')
            ->assertJsonPath('data.0.open_quantity', 100)
            ->assertJsonPath('data.0.pending_return_quantity', 0)
            ->assertJsonPath('data.0.available_quantity', 100);
    }

    public function test_saving_a_return_posts_it_and_reduces_balance(): void
    {
        $dispatchId = $this->createDispatch(100);
        $detailId = $this->getJson("/api/v1/dispatches/{$dispatchId}")->json('dispatch_details.0.id');

        $returnId = $this->createReturn($detailId, 30);
        $this->getJson("/api/v1/returns/{$returnId}")->assertJsonPath('status', 'POSTED');

        $this->getJson("/api/v1/dispatch-details?project_id={$this->project->id}")
            ->assertJsonPath('data.0.dispatched_quantity', 100)
            ->assertJsonPath('data.0.returned_quantity', 30)
            ->assertJsonPath('data.0.open_quantity', 70)
            ->assertJsonPath('data.0.pending_return_quantity', 0)
            ->assertJsonPath('data.0.available_quantity', 70);

        $this->createReturn($detailId, 20);
        $this->getJson("/api/v1/dispatch-details?project_id={$this->project->id}")
            ->assertJsonPath('data.0.returned_quantity', 50)
            ->assertJsonPath('data.0.available_quantity', 50);
    }

    public function test_return_over_balance_is_rejected(): void
    {
        $dispatchId = $this->createDispatch(10);
        $detailId = $this->getJson("/api/v1/dispatches/{$dispatchId}")->json('dispatch_details.0.id');
        $this->createReturn($detailId, 6);

        $this->postJson('/api/v1/returns', $this->returnPayload($detailId, 5))->assertUnprocessable();
    }

    public function test_fully_returned_lines_are_not_listed(): void
    {
        $dispatchId = $this->createDispatch(10);
        $detailId = $this->getJson("/api/v1/dispatches/{$dispatchId}")->json('dispatch_details.0.id');

        $this->createReturn($detailId, 10);

        $this->getJson("/api/v1/dispatch-details?project_id={$this->project->id}")
            ->assertExactJson(['data' => []]);
    }

    public function test_project_id_is_required(): void
    {
        $this->getJson('/api/v1/dispatch-details')->assertUnprocessable()->assertJsonValidationErrors('project_id');
    }

    private function createDispatch(float $quantity): int
    {
        return $this->postJson('/api/v1/dispatches', [
            'customer_id' => $this->customer->id,
            'project_id' => $this->project->id,
            'source_location_id' => $this->warehouse->id,
            'dispatch_date' => '2026-11-20',
            'details' => [['product_id' => $this->product->id, 'quantity' => $quantity]],
        ])->assertCreated()->json('id');
    }

    private function createReturn(int $dispatchDetailId, float $quantity): int
    {
        return $this->postJson('/api/v1/returns', $this->returnPayload($dispatchDetailId, $quantity))->assertCreated()->json('id');
    }

    private function returnPayload(int $dispatchDetailId, float $quantity): array
    {
        return [
            'customer_id' => $this->customer->id,
            'project_id' => $this->project->id,
            'return_date' => '2026-11-25',
            'warehouse_location_id' => $this->warehouse->id,
            'details' => [[
                'dispatch_detail_id' => $dispatchDetailId, 'product_id' => $this->product->id,
                'quantity_returned' => $quantity, 'condition' => 'GOOD',
            ]],
        ];
    }
}
