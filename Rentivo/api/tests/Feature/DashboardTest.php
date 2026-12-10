<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\DispatchDetail;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Project $project;

    private Location $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 10:00:00');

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

    public function test_dashboard_shows_customer_dues_running_rent_and_top_items(): void
    {
        $this->getJson('/api/v1/dashboard/stats?days=30')->assertOk()
            ->assertJsonPath('kpis.outstanding', 200)
            ->assertJsonPath('kpis.outstanding_customers', 1)
            ->assertJsonPath('kpis.billed_this_month', 300)
            ->assertJsonPath('kpis.collected_this_month', 100)
            ->assertJsonPath('kpis.equipment_at_sites', 6)
            ->assertJsonPath('kpis.warehouse_stock', 494)
            // 6 props out since 20/11: 11 days = 15 minimum + 10 x 15 = 165 each
            ->assertJsonPath('kpis.running_rent', 990)
            ->assertJsonPath('customers.0.name', 'Arjun Menon')
            ->assertJsonPath('customers.0.outstanding', 200)
            ->assertJsonPath('customers.0.running_rent', 990)
            ->assertJsonPath('customers.0.unpaid_invoices', 1)
            ->assertJsonPath('customers.0.quantity_at_sites', 6)
            ->assertJsonPath('top_items.0.name', 'Adjustable Prop')
            ->assertJsonPath('top_items.0.dispatched', 10)
            ->assertJsonPath('top_items.0.at_sites', 6)
            ->assertJsonPath('top_items.0.revenue', 300)
            ->assertJsonPath('sites.0.name', 'Site 1')
            ->assertJsonPath('sites.0.days', 11)
            ->assertJsonCount(3, 'recent');
    }

    public function test_operations_dashboard_lists_equipment_still_out_with_days_running(): void
    {
        $this->getJson('/api/v1/dashboard/operations')
            ->assertOk()
            ->assertJsonCount(1, 'running')
            ->assertJsonPath('running.0.quantity', 6)
            ->assertJsonPath('running.0.days', 11)
            ->assertJsonPath('running.0.project.name', 'Site 1')
            ->assertJsonPath('running.0.customer.name', 'Arjun Menon')
            ->assertJsonPath('running.0.dispatch.dispatch_number', fn ($n) => filled($n))
            ->assertJsonPath('kpis.sites_with_equipment', 1)
            ->assertJsonPath('recent_dispatches.0.quantity', 10)
            ->assertJsonPath('recent_dispatches.0.customer', 'Arjun Menon')
            ->assertJsonPath('recent_dispatches.0.is_verified', false)
            ->assertJsonPath('recent_returns.0.quantity', 4)
            ->assertJsonPath('recent_returns.0.project', 'Site 1')
            ->assertJsonMissingPath('kpis.outstanding');
    }

    public function test_operations_dashboard_flags_equipment_past_its_expected_return_date(): void
    {
        DispatchDetail::query()->update(['expected_return_date' => '2026-11-27']);
        $this->getJson('/api/v1/dashboard/operations')
            ->assertJsonPath('running.0.expected_return_date', '2026-11-27')
            ->assertJsonPath('running.0.overdue_days', 3);

        DispatchDetail::query()->update(['expected_return_date' => '2026-12-05']);
        $this->getJson('/api/v1/dashboard/operations')->assertJsonPath('running.0.overdue_days', 0);

        DispatchDetail::query()->update(['expected_return_date' => null]);
        $this->getJson('/api/v1/dashboard/operations')
            ->assertJsonPath('running.0.expected_return_date', null)
            ->assertJsonPath('running.0.overdue_days', 0);
    }

    public function test_an_operations_only_user_gets_the_operations_dashboard_but_not_the_money_one(): void
    {
        Role::findOrCreate('Operations User', 'web');
        $user = User::factory()->create();
        $user->assignRole('Operations User');
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/dashboard/stats')->assertForbidden();
        $this->getJson('/api/v1/dashboard/operations')->assertOk();
    }

    public function test_top_items_respect_the_period(): void
    {
        Carbon::setTestNow('2027-06-30');

        $this->getJson('/api/v1/dashboard/stats?days=30')->assertOk()->assertJsonCount(0, 'top_items');
        $this->getJson('/api/v1/dashboard/stats?days=0')->assertOk()->assertJsonPath('top_items.0.dispatched', 10);
    }
}
