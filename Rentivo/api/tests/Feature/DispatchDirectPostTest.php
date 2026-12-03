<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\DispatchDetail;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Operator;
use App\Models\PricingScenario;
use App\Models\Product;
use App\Models\ProductMovement;
use App\Models\Project;
use App\Models\RentalPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DispatchDirectPostTest extends TestCase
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

    public function test_creating_a_dispatch_posts_it_immediately(): void
    {
        $id = $this->createDispatch(100);

        $this->getJson("/api/v1/dispatches/{$id}")
            ->assertJsonPath('status', 'POSTED')
            ->assertJsonPath('lock_reason', null);
        $this->assertSame(400.0, $this->balance('WAREHOUSE', $this->warehouse->id));
        $this->assertSame(100.0, $this->balance('PROJECT', $this->project->id));
        $this->getJson("/api/v1/dispatch-details?project_id={$this->project->id}")
            ->assertJsonPath('data.0.available_quantity', 100);
    }

    public function test_insufficient_stock_rejects_and_creates_nothing(): void
    {
        $this->postJson('/api/v1/dispatches', $this->payload(600))->assertUnprocessable();

        $this->assertSame(0, Dispatch::count());
        $this->assertSame(500.0, $this->balance('WAREHOUSE', $this->warehouse->id));
    }

    public function test_editing_a_posted_dispatch_reposts_with_new_quantity(): void
    {
        $id = $this->createDispatch(100);
        $detailId = $this->getJson("/api/v1/dispatches/{$id}")->json('dispatch_details.0.id');

        $payload = $this->payload(60);
        $payload['details'][0]['id'] = $detailId;
        $this->putJson("/api/v1/dispatches/{$id}", $payload)->assertOk()->assertJsonPath('status', 'POSTED');

        $this->assertSame(440.0, $this->balance('WAREHOUSE', $this->warehouse->id));
        $this->assertSame(60.0, $this->balance('PROJECT', $this->project->id));
        $this->assertSame(1, RentalPeriod::count());
        $this->assertSame(1, ProductMovement::count());
        $this->getJson("/api/v1/dispatch-details?project_id={$this->project->id}")
            ->assertJsonPath('data.0.id', $detailId)
            ->assertJsonPath('data.0.available_quantity', 60);
    }

    public function test_cancelling_a_posted_dispatch_returns_stock(): void
    {
        $id = $this->createDispatch(100);

        $this->postJson("/api/v1/dispatches/{$id}/cancel")->assertOk()->assertJsonPath('status', 'CANCELLED');

        $this->assertSame(500.0, $this->balance('WAREHOUSE', $this->warehouse->id));
        $this->assertSame(0.0, $this->balance('PROJECT', $this->project->id));
        $this->assertSame(0, RentalPeriod::count());
    }

    public function test_dispatch_with_a_return_is_locked(): void
    {
        $id = $this->createDispatch(100);
        $detailId = $this->getJson("/api/v1/dispatches/{$id}")->json('dispatch_details.0.id');
        $this->postJson('/api/v1/returns', [
            'customer_id' => $this->customer->id, 'project_id' => $this->project->id,
            'return_date' => '2026-11-25', 'warehouse_location_id' => $this->warehouse->id,
            'details' => [['dispatch_detail_id' => $detailId, 'product_id' => $this->product->id, 'quantity_returned' => 10, 'condition' => 'GOOD']],
        ])->assertCreated();

        $this->assertNotNull($this->getJson("/api/v1/dispatches/{$id}")->json('lock_reason'));
        $this->putJson("/api/v1/dispatches/{$id}", $this->payload(50))->assertUnprocessable();
        $this->postJson("/api/v1/dispatches/{$id}/cancel")->assertUnprocessable();
        $this->assertSame(90.0, $this->balance('PROJECT', $this->project->id));
    }

    public function test_vehicle_is_typed_in_and_the_operators_name_and_phone_are_kept_on_the_dispatch(): void
    {
        $operator = Operator::create(['name' => 'Rajesh Kumar', 'phone' => '98470 12345']);

        $id = $this->postJson('/api/v1/dispatches', [
            ...$this->payload(10),
            'vehicle_number' => ' kl 07 ab 1234 ',
            'operator_id' => $operator->id,
        ])->assertCreated()->json('id');

        $operator->update(['phone' => '90000 00000']);

        $this->getJson("/api/v1/dispatches/{$id}")
            ->assertJsonPath('vehicle_number', 'KL 07 AB 1234')
            ->assertJsonPath('operator_id', $operator->id)
            ->assertJsonPath('operator_name', 'Rajesh Kumar')
            ->assertJsonPath('operator_phone', '98470 12345');

        $this->putJson("/api/v1/dispatches/{$id}", [...$this->payload(10), 'vehicle_number' => '', 'operator_id' => ''])->assertOk();

        $this->getJson("/api/v1/dispatches/{$id}")
            ->assertJsonPath('vehicle_number', null)
            ->assertJsonPath('operator_id', null)
            ->assertJsonPath('operator_name', null);
    }

    public function test_each_line_is_priced_from_its_chosen_scenario(): void
    {
        $standard = PricingScenario::create(['name' => 'Standard']);
        $longTerm = PricingScenario::create(['name' => 'Long term']);
        $this->product->prices()->createMany([
            ['pricing_scenario_id' => $standard->id, 'minimum_rental_days' => 1, 'minimum_rental_amount' => 15, 'addon_amount_per_day' => 15, 'sort_order' => 0],
            ['pricing_scenario_id' => $longTerm->id, 'minimum_rental_days' => 30, 'minimum_rental_amount' => 300, 'addon_amount_per_day' => 8, 'sort_order' => 1],
        ]);

        $id = $this->postJson('/api/v1/dispatches', [...$this->payload(10), 'details' => [
            ['product_id' => $this->product->id, 'quantity' => 10, 'pricing_scenario_id' => $longTerm->id],
            ['product_id' => $this->product->id, 'quantity' => 5],
        ]])->assertCreated()->json('id');

        $lines = DispatchDetail::where('dispatch_id', $id)->orderBy('id')->get();
        $this->assertSame([$longTerm->id, 30.0, 300.0, 8.0], [$lines[0]->pricing_scenario_id, (float) $lines[0]->minimum_rental_days_snapshot, (float) $lines[0]->minimum_rental_amount_snapshot, (float) $lines[0]->addon_amount_per_day_snapshot]);
        $this->assertSame([$standard->id, 15.0], [$lines[1]->pricing_scenario_id, (float) $lines[1]->minimum_rental_amount_snapshot]);
        $this->assertSame(300.0, (float) RentalPeriod::where('source_dispatch_detail_id', $lines[0]->id)->value('minimum_rental_amount_snapshot'));

        $this->putJson("/api/v1/dispatches/{$id}", [...$this->payload(10), 'details' => [
            ['id' => $lines[0]->id, 'product_id' => $this->product->id, 'quantity' => 10, 'pricing_scenario_id' => $standard->id],
        ]])->assertOk();
        $this->assertSame(15.0, (float) $lines[0]->fresh()->minimum_rental_amount_snapshot);
    }

    public function test_a_scenario_the_product_has_no_price_for_is_rejected(): void
    {
        $weekend = PricingScenario::create(['name' => 'Weekend']);

        $this->postJson('/api/v1/dispatches', [...$this->payload(10), 'details' => [
            ['product_id' => $this->product->id, 'quantity' => 10, 'pricing_scenario_id' => $weekend->id],
        ]])->assertUnprocessable()->assertJsonValidationErrors(['details']);

        $this->assertSame(0, DispatchDetail::count());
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
