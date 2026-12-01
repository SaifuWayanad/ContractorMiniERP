<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\InventoryBalance;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Product;
use App\Models\Project;
use App\Models\RentalPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DamageTest extends TestCase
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
            'quantity_on_hand' => 10, 'quantity_reserved' => 0,
        ]);
    }

    // Dispatched 20 Nov, damaged 25 Nov = 6 days @ 15 = 90 rental per piece.

    public function test_damage_stops_rental_and_bills_rental_plus_damage_charge(): void
    {
        $detailId = $this->dispatch(10);

        $this->postJson('/api/v1/damages/quote', [
            'project_id' => $this->project->id, 'damage_date' => '2026-11-25',
            'details' => [['dispatch_detail_id' => $detailId, 'quantity' => 3]],
        ])->assertOk()->assertJsonPath('total', 270);

        $id = $this->postJson('/api/v1/damages', [
            'customer_id' => $this->customer->id, 'project_id' => $this->project->id,
            'damage_date' => '2026-11-25', 'warehouse_location_id' => $this->warehouse->id,
            'details' => [
                ['source_dispatch_detail_id' => $detailId, 'product_id' => $this->product->id, 'quantity' => 2, 'damage_amount' => 400, 'disposition' => 'REPAIR'],
                ['source_dispatch_detail_id' => $detailId, 'product_id' => $this->product->id, 'quantity' => 1, 'damage_amount' => 1000, 'disposition' => 'WRITE_OFF'],
            ],
            'amount_collected' => 500, 'payment_method' => 'UPI',
        ])->assertCreated()->assertJsonPath('status', 'POSTED')->json('id');

        $this->getJson("/api/v1/damages/{$id}")
            ->assertJsonPath('rental_amount', '270.00')
            ->assertJsonPath('damage_amount', '1400.00')
            ->assertJsonPath('total_amount', '1670.00')
            ->assertJsonPath('invoice.grand_total', '1670.00')
            ->assertJsonPath('invoice.amount_paid', '500.00')
            ->assertJsonPath('invoice.status', 'PART_PAID');

        $this->assertSame('DAMAGE_RECOVERY', Invoice::sole()->invoice_type);
        // 2 back to the warehouse for repair, 1 written off, 7 still at site and renting.
        $this->assertSame(2.0, $this->balance('WAREHOUSE', $this->warehouse->id));
        $this->assertSame(7.0, $this->balance('PROJECT', $this->project->id));
        $this->assertSame(7.0, (float) RentalPeriod::where('status', 'OPEN')->sum('quantity'));
        $this->getJson("/api/v1/dispatch-details?project_id={$this->project->id}")->assertJsonPath('data.0.available_quantity', 7);
    }

    public function test_damage_cannot_exceed_what_is_at_site(): void
    {
        $detailId = $this->dispatch(2);

        $this->postJson('/api/v1/damages', [
            'customer_id' => $this->customer->id, 'project_id' => $this->project->id,
            'damage_date' => '2026-11-25', 'warehouse_location_id' => $this->warehouse->id,
            'details' => [['source_dispatch_detail_id' => $detailId, 'product_id' => $this->product->id, 'quantity' => 5, 'damage_amount' => 100, 'disposition' => 'REPAIR']],
        ])->assertUnprocessable();

        $this->assertSame(2.0, $this->balance('PROJECT', $this->project->id));
    }

    public function test_editing_a_damage_rebuilds_stock_rental_and_invoice(): void
    {
        $detailId = $this->dispatch(10);
        $id = $this->postJson('/api/v1/damages', $this->payload($detailId, 2, 400, 'REPAIR', 100))->assertCreated()->json('id');
        $invoiceNumber = Invoice::sole()->invoice_number;

        $this->getJson("/api/v1/damages/{$id}")->assertJsonPath('lock_reason', null);

        // While editing, the damage's own items count as still at the site.
        $this->getJson("/api/v1/dispatch-details?project_id={$this->project->id}&exclude_damage_id={$id}")
            ->assertJsonPath('data.0.available_quantity', 10);
        $this->postJson('/api/v1/damages/quote', [
            'project_id' => $this->project->id, 'damage_date' => '2026-11-25', 'exclude_damage_id' => $id,
            'details' => [['dispatch_detail_id' => $detailId, 'quantity' => 10]],
        ])->assertOk()->assertJsonPath('total', 900);

        $this->putJson("/api/v1/damages/{$id}", $this->payload($detailId, 3, 600, 'WRITE_OFF', 0))->assertOk();

        $this->getJson("/api/v1/damages/{$id}")
            ->assertJsonPath('status', 'POSTED')
            ->assertJsonPath('rental_amount', '270.00')
            ->assertJsonPath('damage_amount', '600.00')
            ->assertJsonPath('invoice.invoice_number', $invoiceNumber)
            ->assertJsonPath('invoice.grand_total', '870.00')
            ->assertJsonPath('invoice.amount_paid', '0.00');

        $this->assertSame(1, Invoice::count());
        // Written off now, so nothing went back to the warehouse.
        $this->assertSame(0.0, $this->balance('WAREHOUSE', $this->warehouse->id));
        $this->assertSame(7.0, $this->balance('PROJECT', $this->project->id));
        $this->assertSame(7.0, (float) RentalPeriod::where('status', 'OPEN')->sum('quantity'));
    }

    public function test_damage_is_locked_once_the_rest_is_returned(): void
    {
        $detailId = $this->dispatch(10);
        $id = $this->postJson('/api/v1/damages', $this->payload($detailId, 2, 400, 'REPAIR', 0))->assertCreated()->json('id');
        $this->postJson('/api/v1/returns', [
            'customer_id' => $this->customer->id, 'project_id' => $this->project->id,
            'return_date' => '2026-11-26', 'warehouse_location_id' => $this->warehouse->id,
            'details' => [['dispatch_detail_id' => $detailId, 'product_id' => $this->product->id, 'quantity_returned' => 8, 'condition' => 'GOOD']],
        ])->assertCreated();

        $this->getJson("/api/v1/damages/{$id}")->assertJsonPath('lock_reason', fn ($reason) => str_contains($reason, 'since been returned'));
        $this->putJson("/api/v1/damages/{$id}", $this->payload($detailId, 1, 100, 'REPAIR', 0))->assertUnprocessable();
    }

    private function payload(int $detailId, float $quantity, float $amount, string $disposition, float $collected): array
    {
        return [
            'customer_id' => $this->customer->id, 'project_id' => $this->project->id,
            'damage_date' => '2026-11-25', 'warehouse_location_id' => $this->warehouse->id,
            'details' => [['source_dispatch_detail_id' => $detailId, 'product_id' => $this->product->id, 'quantity' => $quantity, 'damage_amount' => $amount, 'disposition' => $disposition]],
            'amount_collected' => $collected,
        ];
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

    private function balance(string $type, int $locationId): float
    {
        return (float) InventoryBalance::where('product_id', $this->product->id)
            ->where('location_type', $type)->where('location_id', $locationId)->value('quantity_on_hand');
    }
}
