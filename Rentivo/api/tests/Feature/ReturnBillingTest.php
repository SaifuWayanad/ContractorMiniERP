<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\EquipmentReturn;
use App\Models\InventoryBalance;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReturnBillingTest extends TestCase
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

    // Product: min 1 day @ 15, then 15/day. Dispatched 20 Nov, returned 25 Nov = 6 days (inclusive) = 90 per piece.

    public function test_quote_prices_items_from_dispatch_to_return_date(): void
    {
        $detailId = $this->dispatchAndGetDetail(10);

        $this->postJson('/api/v1/returns/quote', [
            'project_id' => $this->project->id, 'return_date' => '2026-11-25',
            'details' => [['dispatch_detail_id' => $detailId, 'quantity_returned' => 4]],
        ])->assertOk()
            ->assertJsonPath('lines.0.pieces.0.days', 6)
            ->assertJsonPath('total', 360);
    }

    public function test_return_creates_invoice_with_discount_and_collected_payment(): void
    {
        $detailId = $this->dispatchAndGetDetail(10);

        $id = $this->postJson('/api/v1/returns', $this->returnPayload($detailId, 4, ['actual_amount' => 300, 'amount_collected' => 100, 'payment_method' => 'UPI']))
            ->assertCreated()->json('id');

        $return = $this->getJson("/api/v1/returns/{$id}")
            ->assertJsonPath('calculated_amount', '360.00')
            ->assertJsonPath('actual_amount', '300.00')
            ->assertJsonPath('invoice.grand_total', '300.00')
            ->assertJsonPath('invoice.discount_total', '60.00')
            ->assertJsonPath('invoice.amount_paid', '100.00')
            ->assertJsonPath('invoice.status', 'PART_PAID')
            ->assertJsonPath('invoice.payment_allocations.0.payment.payment_method', 'UPI');

        $this->assertSame(1, Invoice::count());
        $this->assertSame(1, Payment::where('status', 'POSTED')->count());
        // Already invoiced, so it no longer shows up for manual invoicing.
        $this->getJson('/api/v1/billing/uninvoiced-returns')->assertExactJson([]);
    }

    public function test_line_received_amounts_add_up_to_the_payment(): void
    {
        $detailId = $this->dispatchAndGetDetail(10);
        $payload = $this->returnPayload($detailId, 4);
        $payload['details'][0]['amount_received'] = 250;

        $id = $this->postJson('/api/v1/returns', $payload)->assertCreated()->json('id');

        $this->getJson("/api/v1/returns/{$id}")
            ->assertJsonPath('return_details.0.amount_received', '250.00')
            ->assertJsonPath('invoice.amount_paid', '250.00')
            ->assertJsonPath('invoice.status', 'PART_PAID');
    }

    public function test_line_final_amounts_make_the_actual_amount(): void
    {
        $detailId = $this->dispatchAndGetDetail(10);
        $payload = $this->returnPayload($detailId, 4, ['amount_collected' => 100]);
        $payload['details'][0]['final_amount'] = 320; // calculated 360

        $id = $this->postJson('/api/v1/returns', $payload)->assertCreated()->json('id');

        $this->getJson("/api/v1/returns/{$id}")
            ->assertJsonPath('actual_amount', '320.00')
            ->assertJsonPath('return_details.0.final_amount', '320.00')
            ->assertJsonPath('invoice.grand_total', '320.00')
            ->assertJsonPath('invoice.discount_total', '40.00')
            ->assertJsonPath('invoice.amount_paid', '100.00');

        $invoiceId = $this->getJson("/api/v1/returns/{$id}")->json('invoice.id');
        $this->getJson("/api/v1/invoices/{$invoiceId}")
            ->assertJsonPath('invoice_details.0.total_amount', '320.00')
            ->assertJsonPath('invoice_details.0.discount_amount', '40.00');
    }

    public function test_actual_amount_defaults_to_calculated_and_nothing_collected(): void
    {
        $detailId = $this->dispatchAndGetDetail(10);

        $id = $this->postJson('/api/v1/returns', $this->returnPayload($detailId, 10))->assertCreated()->json('id');

        $this->getJson("/api/v1/returns/{$id}")
            ->assertJsonPath('invoice.grand_total', '900.00')
            ->assertJsonPath('invoice.amount_paid', '0.00')
            ->assertJsonPath('invoice.status', 'POSTED');
        $this->assertSame(0, Payment::count());
    }

    public function test_collecting_more_than_actual_is_rejected_and_nothing_is_saved(): void
    {
        $detailId = $this->dispatchAndGetDetail(10);

        $this->postJson('/api/v1/returns', $this->returnPayload($detailId, 4, ['actual_amount' => 100, 'amount_collected' => 150]))
            ->assertUnprocessable();

        $this->assertSame(0, EquipmentReturn::count());
        $this->assertSame(0, Invoice::count());
        $this->assertSame(10.0, $this->balance('PROJECT', $this->project->id));
    }

    public function test_transferred_items_keep_their_rental_running_from_the_dispatch_date(): void
    {
        $siteTwo = Project::create([
            'customer_id' => $this->customer->id, 'code' => 'PRJ-002', 'name' => 'Site 2',
            'start_date' => '2026-11-01', 'status' => 'ACTIVE',
        ]);
        $detailId = $this->dispatchAndGetDetail(10);
        $this->postJson('/api/v1/transfers', [
            'customer_id' => $this->customer->id, 'from_project_id' => $this->project->id, 'to_project_id' => $siteTwo->id,
            'transfer_date' => '2026-11-23',
            'details' => [['source_dispatch_detail_id' => $detailId, 'product_id' => $this->product->id, 'quantity_transferred' => 4]],
        ])->assertCreated();

        // Rental continues across the transfer: 20 -> 25 Nov = 6 days = 90 per piece, billed at Site 2.
        $this->postJson('/api/v1/returns/quote', [
            'project_id' => $siteTwo->id, 'return_date' => '2026-11-25',
            'details' => [['dispatch_detail_id' => $detailId, 'quantity_returned' => 4]],
        ])->assertOk()
            ->assertJsonPath('lines.0.pieces.0.rental_start_date', '2026-11-20')
            ->assertJsonPath('total', 360);
        $this->postJson('/api/v1/returns/quote', [
            'project_id' => $siteTwo->id, 'return_date' => '2026-11-25',
            'details' => [['dispatch_detail_id' => $detailId, 'quantity_returned' => 5]],
        ])->assertUnprocessable();
    }

    private function dispatchAndGetDetail(float $quantity): int
    {
        $id = $this->postJson('/api/v1/dispatches', $this->payload($quantity))->assertCreated()->json('id');

        return $this->getJson("/api/v1/dispatches/{$id}")->json('dispatch_details.0.id');
    }

    private function returnPayload(int $detailId, float $quantity, array $billing = []): array
    {
        return [
            'customer_id' => $this->customer->id, 'project_id' => $this->project->id,
            'return_date' => '2026-11-25', 'warehouse_location_id' => $this->warehouse->id,
            'details' => [['dispatch_detail_id' => $detailId, 'product_id' => $this->product->id, 'quantity_returned' => $quantity, 'condition' => 'GOOD']],
            ...$billing,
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
