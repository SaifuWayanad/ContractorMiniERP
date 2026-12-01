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

class TransferSameCustomerTest extends TestCase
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

    public function test_transfer_between_projects_of_same_customer_posts_immediately(): void
    {
        $siteTwo = $this->makeProject($this->customer, 'PRJ-002');
        $detailId = $this->dispatchAndGetDetail(100);

        $id = $this->postJson('/api/v1/transfers', $this->transferPayload($this->customer->id, $siteTwo->id, $detailId, 40))
            ->assertCreated()->json('id');

        $this->getJson("/api/v1/transfers/{$id}")
            ->assertJsonPath('status', 'POSTED')
            ->assertJsonPath('from_customer_id', $this->customer->id)
            ->assertJsonPath('to_customer_id', $this->customer->id);
        $this->assertSame(60.0, $this->balance('PROJECT', $this->project->id));
        $this->assertSame(40.0, $this->balance('PROJECT', $siteTwo->id));
        $this->getJson("/api/v1/dispatch-details?project_id={$siteTwo->id}")->assertJsonPath('data.0.available_quantity', 40);
    }

    public function test_transfer_to_another_customers_project_is_rejected(): void
    {
        $other = Customer::create(['code' => 'CUST-002', 'name' => 'Other']);
        $otherSite = $this->makeProject($other, 'PRJ-009');
        $detailId = $this->dispatchAndGetDetail(100);

        $this->postJson('/api/v1/transfers', $this->transferPayload($this->customer->id, $otherSite->id, $detailId, 10))
            ->assertUnprocessable()->assertJsonValidationErrors('to_project_id');
        $this->assertSame(100.0, $this->balance('PROJECT', $this->project->id));
    }

    public function test_transfer_more_than_at_site_is_rejected(): void
    {
        $siteTwo = $this->makeProject($this->customer, 'PRJ-002');
        $detailId = $this->dispatchAndGetDetail(10);

        $this->postJson('/api/v1/transfers', $this->transferPayload($this->customer->id, $siteTwo->id, $detailId, 11))
            ->assertUnprocessable();
        $this->assertSame(10.0, $this->balance('PROJECT', $this->project->id));
    }

    private function makeProject(Customer $customer, string $code): Project
    {
        return Project::create([
            'customer_id' => $customer->id, 'code' => $code, 'name' => $code,
            'start_date' => '2026-11-01', 'status' => 'ACTIVE',
        ]);
    }

    private function dispatchAndGetDetail(float $quantity): int
    {
        $id = $this->postJson('/api/v1/dispatches', $this->payload($quantity))->assertCreated()->json('id');

        return $this->getJson("/api/v1/dispatches/{$id}")->json('dispatch_details.0.id');
    }

    private function transferPayload(int $customerId, int $toProjectId, int $detailId, float $quantity): array
    {
        return [
            'customer_id' => $customerId,
            'from_project_id' => $this->project->id,
            'to_project_id' => $toProjectId,
            'transfer_date' => '2026-11-22',
            'details' => [['source_dispatch_detail_id' => $detailId, 'product_id' => $this->product->id, 'quantity_transferred' => $quantity]],
        ];
    }

    private function payload(float $quantity): array
    {
        return [
            'customer_id' => $this->customer->id,
            'project_id' => $this->project->id,
            'source_location_id' => $this->warehouse->id,
            'dispatch_date' => '2026-11-20',
            'details' => [['product_id' => $this->product->id, 'quantity' => $quantity]],
        ];
    }

    private function balance(string $type, int $locationId): float
    {
        return (float) InventoryBalance::where('product_id', $this->product->id)
            ->where('location_type', $type)->where('location_id', $locationId)->value('quantity_on_hand');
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
}
