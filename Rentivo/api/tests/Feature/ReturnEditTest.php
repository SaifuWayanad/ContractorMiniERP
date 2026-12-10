<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\InventoryBalance;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Project;
use App\Models\RentalPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReturnEditTest extends TestCase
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

    // Dispatched 20 Nov, returned 25 Nov = 6 days @ 15 = 90 per piece.

    public function test_editing_a_return_rebuilds_stock_rental_and_invoice(): void
    {
        $detailId = $this->dispatch(10);
        $returnId = $this->postJson('/api/v1/returns', $this->payload($detailId, 4, ['amount_collected' => 100]))->assertCreated()->json('id');
        $invoiceNumber = Invoice::sole()->invoice_number;
        $receiptNumber = Payment::sole()->receipt_number;

        $this->getJson("/api/v1/returns/{$returnId}")->assertJsonPath('lock_reason', null);

        $payload = $this->payload($detailId, 6, ['amount_collected' => 200, 'payment_method' => 'UPI']);
        $payload['details'][0]['final_amount'] = 500; // calculated 540
        $this->putJson("/api/v1/returns/{$returnId}", $payload)->assertOk();

        $this->getJson("/api/v1/returns/{$returnId}")
            ->assertJsonPath('status', 'POSTED')
            ->assertJsonPath('return_details.0.quantity_returned', '6.000')
            ->assertJsonPath('calculated_amount', '540.00')
            ->assertJsonPath('actual_amount', '500.00')
            ->assertJsonPath('invoice.invoice_number', $invoiceNumber)
            ->assertJsonPath('invoice.grand_total', '500.00')
            ->assertJsonPath('invoice.amount_paid', '200.00')
            ->assertJsonPath('invoice.payment_allocations.0.payment.receipt_number', $receiptNumber)
            ->assertJsonPath('invoice.payment_allocations.0.payment.payment_method', 'UPI');

        $this->assertSame(1, Invoice::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame(6.0, $this->balance('WAREHOUSE', $this->warehouse->id));
        $this->assertSame(4.0, $this->balance('PROJECT', $this->project->id));
        // Exactly 4 left open, from the original dispatch date.
        $open = RentalPeriod::where('status', 'OPEN')->get();
        $this->assertSame(4.0, (float) $open->sum('quantity'));
        $this->assertSame('2026-11-20', $open->first()->rental_start_date->toDateString());
    }

    public function test_returnable_items_include_the_edited_returns_own_quantities(): void
    {
        $detailId = $this->dispatch(10);
        $returnId = $this->postJson('/api/v1/returns', $this->payload($detailId, 10))->assertCreated()->json('id');

        $this->getJson("/api/v1/dispatch-details?project_id={$this->project->id}")->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/dispatch-details?project_id={$this->project->id}&exclude_return_id={$returnId}")
            ->assertJsonPath('data.0.available_quantity', 10)
            ->assertJsonPath('data.0.returned_quantity', 0);

        // The live price treats the return's own items as still at the site.
        $quote = ['project_id' => $this->project->id, 'return_date' => '2026-11-25',
            'details' => [['dispatch_detail_id' => $detailId, 'quantity_returned' => 10]]];
        $this->postJson('/api/v1/returns/quote', $quote)->assertUnprocessable();
        $this->postJson('/api/v1/returns/quote', [...$quote, 'exclude_return_id' => $returnId])->assertOk()->assertJsonPath('total', 900);
    }

    public function test_a_return_can_be_verified_revoked_and_loses_its_verification_when_edited(): void
    {
        $detailId = $this->dispatch(10);
        $returnId = $this->postJson('/api/v1/returns', $this->payload($detailId, 4))->assertCreated()->json('id');

        $this->postJson("/api/v1/returns/{$returnId}/verify")
            ->assertOk()
            ->assertJsonPath('is_verified', true)
            ->assertJsonPath('verified_by.id', auth()->id())
            ->assertJsonPath('status', 'POSTED');
        $this->postJson("/api/v1/returns/{$returnId}/verify")->assertUnprocessable();
        $this->getJson("/api/v1/returns/{$returnId}")->assertJsonPath('verified_by.id', auth()->id());
        $this->getJson('/api/v1/returns?verified=1')->assertJsonCount(1, 'data');

        $this->postJson("/api/v1/returns/{$returnId}/unverify")
            ->assertOk()
            ->assertJsonPath('is_verified', false)
            ->assertJsonPath('verified_at', null);
        $this->postJson("/api/v1/returns/{$returnId}/unverify")->assertUnprocessable();

        $this->postJson("/api/v1/returns/{$returnId}/verify")->assertOk();
        $this->putJson("/api/v1/returns/{$returnId}", $this->payload($detailId, 3))->assertOk();
        $this->getJson("/api/v1/returns/{$returnId}")->assertJsonPath('is_verified', false)->assertJsonPath('verified_by', null);
    }

    public function test_return_is_locked_once_a_later_return_takes_the_rest(): void
    {
        $detailId = $this->dispatch(10);
        $firstId = $this->postJson('/api/v1/returns', $this->payload($detailId, 4))->assertCreated()->json('id');
        $this->postJson('/api/v1/returns', $this->payload($detailId, 6))->assertCreated();

        $this->getJson("/api/v1/returns/{$firstId}")->assertJsonPath('lock_reason', fn ($reason) => str_contains($reason, 'since been returned'));
        $this->putJson("/api/v1/returns/{$firstId}", $this->payload($detailId, 3))->assertUnprocessable();
    }

    public function test_return_is_locked_when_its_stock_was_dispatched_again(): void
    {
        $detailId = $this->dispatch(10);
        $returnId = $this->postJson('/api/v1/returns', $this->payload($detailId, 10))->assertCreated()->json('id');
        $this->dispatch(10);

        $this->getJson("/api/v1/returns/{$returnId}")->assertJsonPath('lock_reason', fn ($reason) => str_contains($reason, 'dispatched again'));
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

    private function payload(int $detailId, float $quantity, array $billing = []): array
    {
        return [
            'customer_id' => $this->customer->id, 'project_id' => $this->project->id,
            'return_date' => '2026-11-25', 'warehouse_location_id' => $this->warehouse->id,
            'details' => [['dispatch_detail_id' => $detailId, 'product_id' => $this->product->id, 'quantity_returned' => $quantity, 'condition' => 'GOOD']],
            ...$billing,
        ];
    }

    private function balance(string $type, int $locationId): float
    {
        return (float) InventoryBalance::where('product_id', $this->product->id)
            ->where('location_type', $type)->where('location_id', $locationId)->value('quantity_on_hand');
    }
}
