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
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * An advance taken with a dispatch is the customer's credit ("old balance") and is adjusted
 * on the return's bill, which can also carry freight and loading charges.
 */
class DispatchAdvanceTest extends TestCase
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
        // 15 for the first day, then 15 a day: 6 days = 90 a piece.
        $this->product = Product::create([
            'category_id' => $category->id, 'code' => 'SCAF-002', 'name' => 'Adjustable Prop',
            'unit_of_measure' => 'Piece', 'minimum_rental_days' => 1, 'minimum_rental_amount' => 15, 'addon_amount_per_day' => 15,
        ]);
        $this->warehouse = Location::create(['code' => 'WH-KOC', 'name' => 'Kochi Main Warehouse', 'location_type' => 'WAREHOUSE']);
        $this->customer = Customer::create(['code' => 'CUST-001', 'name' => 'Lijesh P']);
        $this->project = Project::create([
            'customer_id' => $this->customer->id, 'code' => 'PRJ-001', 'name' => 'Site 1',
            'start_date' => '2026-11-01', 'status' => 'ACTIVE',
        ]);
        InventoryBalance::create([
            'product_id' => $this->product->id, 'location_type' => 'WAREHOUSE', 'location_id' => $this->warehouse->id,
            'quantity_on_hand' => 500, 'quantity_reserved' => 0,
        ]);
    }

    public function test_an_advance_taken_with_a_dispatch_is_kept_as_credit_for_the_site(): void
    {
        $dispatchId = $this->dispatch(advance: 500);

        $payment = Payment::where('dispatch_id', $dispatchId)->sole();
        $this->assertSame('POSTED', $payment->status);
        $this->assertSame($this->project->id, $payment->project_id);
        $this->assertSame(0.0, (float) $payment->allocated_amount);

        $this->getJson("/api/v1/dispatches/{$dispatchId}")->assertJsonPath('advance_payment.amount', '500.00');
        $this->getJson($this->advanceUrl())->assertJsonPath('available', 500);
    }

    public function test_a_return_bill_adds_freight_and_loading_and_adjusts_the_advance(): void
    {
        $detailId = $this->detailOf($this->dispatch(advance: 500));

        // 4 pieces x 90 = 360, + 50 freight + 100 loading = 510; 300 from the advance, 100 collected.
        $returnId = $this->postJson('/api/v1/returns', $this->returnPayload($detailId, advance: 300, collected: 100))
            ->assertCreated()->json('id');

        $invoice = Invoice::sole();
        $this->assertSame(510.0, (float) $invoice->grand_total);
        $this->assertSame(400.0, (float) $invoice->amount_paid);
        $this->assertSame('PART_PAID', $invoice->status);

        $this->assertSame(300.0, (float) Payment::whereNotNull('dispatch_id')->sole()->allocated_amount);
        $this->assertSame(100.0, (float) Payment::where('return_id', $returnId)->sole()->amount);
        $this->getJson($this->advanceUrl())->assertJsonPath('available', 200);

        $this->getJson("/api/v1/invoices/{$invoice->id}")
            ->assertJsonPath('source_return.freight_amount', '50.00')
            ->assertJsonPath('source_return.loading_amount', '100.00')
            ->assertJsonPath('source_return.advance_adjusted', '300.00');
    }

    public function test_editing_a_return_gives_the_advance_back_and_adjusts_it_again(): void
    {
        $detailId = $this->detailOf($this->dispatch(advance: 500));
        $returnId = $this->postJson('/api/v1/returns', $this->returnPayload($detailId, advance: 300, collected: 100))->json('id');

        // While editing, what this return adjusted counts as available again.
        $this->getJson($this->advanceUrl($returnId))->assertJsonPath('available', 500);

        $this->putJson("/api/v1/returns/{$returnId}", $this->returnPayload($detailId, advance: 360, collected: 0, freight: 0, loading: 0))
            ->assertOk();

        $invoice = Invoice::sole();
        $this->assertSame(360.0, (float) $invoice->grand_total);
        $this->assertSame('PAID', $invoice->status);
        $this->assertSame(360.0, (float) Payment::whereNotNull('dispatch_id')->sole()->allocated_amount);
        // The receipt collected on the first save is gone; the advance receipt stays.
        $this->assertSame(0, Payment::where('return_id', $returnId)->count());
        $this->getJson($this->advanceUrl())->assertJsonPath('available', 140);
    }

    public function test_more_advance_than_is_held_cannot_be_adjusted(): void
    {
        $detailId = $this->detailOf($this->dispatch(advance: 100));

        $this->postJson('/api/v1/returns', $this->returnPayload($detailId, advance: 200, collected: 0))
            ->assertUnprocessable()->assertJsonValidationErrors('advance_adjusted');

        $this->assertSame(0, Invoice::count());
        $this->assertSame(0.0, (float) Payment::sole()->allocated_amount);
    }

    public function test_an_adjusted_advance_cannot_be_reduced_below_what_was_used(): void
    {
        // The advance is credit for the whole site, so another dispatch's return can use it.
        $withAdvance = $this->dispatch(advance: 500);
        $other = $this->dispatch(advance: 0);
        $this->postJson('/api/v1/returns', $this->returnPayload($this->detailOf($other), advance: 300, collected: 0))->assertCreated();

        $this->putJson("/api/v1/dispatches/{$withAdvance}", $this->dispatchPayload(advance: 200))
            ->assertUnprocessable()->assertJsonValidationErrors('advance_amount');
        $this->putJson("/api/v1/dispatches/{$withAdvance}", $this->dispatchPayload(advance: 300))->assertOk();
        $this->assertSame(300.0, (float) Payment::where('dispatch_id', $withAdvance)->sole()->amount);
    }

    public function test_cancelling_a_dispatch_cancels_its_unused_advance(): void
    {
        $dispatchId = $this->dispatch(advance: 500);

        $this->postJson("/api/v1/dispatches/{$dispatchId}/cancel")->assertOk();

        $this->assertSame('CANCELLED', Payment::sole()->status);
        $this->getJson($this->advanceUrl())->assertJsonPath('available', 0);
    }

    private function dispatch(float $advance): int
    {
        return $this->postJson('/api/v1/dispatches', $this->dispatchPayload($advance))->assertCreated()->json('id');
    }

    /**
     * @return array<string, mixed>
     */
    private function dispatchPayload(float $advance, float $quantity = 10): array
    {
        return [
            'customer_id' => $this->customer->id, 'project_id' => $this->project->id,
            'source_location_id' => $this->warehouse->id, 'dispatch_date' => '2026-11-20',
            'details' => [['product_id' => $this->product->id, 'quantity' => $quantity]],
            'advance_amount' => $advance, 'advance_method' => 'UPI', 'advance_reference' => 'UTR1',
        ];
    }

    private function detailOf(int $dispatchId): int
    {
        return $this->getJson("/api/v1/dispatches/{$dispatchId}")->json('dispatch_details.0.id');
    }

    /**
     * @return array<string, mixed>
     */
    private function returnPayload(int $detailId, float $advance, float $collected, float $freight = 50, float $loading = 100): array
    {
        return [
            'customer_id' => $this->customer->id, 'project_id' => $this->project->id,
            'return_date' => '2026-11-25', 'warehouse_location_id' => $this->warehouse->id,
            'details' => [['dispatch_detail_id' => $detailId, 'product_id' => $this->product->id, 'quantity_returned' => 4, 'condition' => 'GOOD']],
            'freight_amount' => $freight, 'loading_amount' => $loading,
            'advance_adjusted' => $advance, 'amount_collected' => $collected, 'payment_method' => 'CASH',
        ];
    }

    private function advanceUrl(?int $excludeReturnId = null): string
    {
        return "/api/v1/returns/advance?customer_id={$this->customer->id}&project_id={$this->project->id}"
            .($excludeReturnId ? "&exclude_return_id={$excludeReturnId}" : '');
    }
}
