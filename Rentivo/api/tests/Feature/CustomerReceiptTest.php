<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerReceiptTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
        $this->customer = Customer::create(['code' => 'CUST-001', 'name' => 'Anitha Joseph']);
    }

    public function test_a_receipt_is_posted_and_pays_the_chosen_invoices(): void
    {
        $older = $this->invoice('INV-1', 1000, 400);
        $newer = $this->invoice('INV-2', 500);

        $this->postJson('/api/v1/payments', $this->receipt(1000, [
            ['invoice_id' => $older->id, 'amount' => 600],
            ['invoice_id' => $newer->id, 'amount' => 300],
        ]))->assertCreated()
            ->assertJsonPath('status', 'POSTED')
            ->assertJsonPath('allocated_amount', '900.00');

        $this->assertSame(['PAID', 1000.0], [$older->fresh()->status, (float) $older->fresh()->amount_paid]);
        $this->assertSame(['PART_PAID', 300.0], [$newer->fresh()->status, (float) $newer->fresh()->amount_paid]);

        $this->getJson('/api/v1/payments?customer_id='.$this->customer->id)
            ->assertJsonPath('data.0.payment_allocations.0.invoice.invoice_number', 'INV-1');
    }

    public function test_a_receipt_is_applied_to_the_oldest_unpaid_invoices_and_the_rest_kept_as_advance(): void
    {
        $newest = $this->invoice('INV-3', 800, 0, null, '2026-11-25');
        $oldest = $this->invoice('INV-1', 1000, 400, null, '2026-11-10');
        $middle = $this->invoice('INV-2', 500, 0, null, '2026-11-15');

        $this->postJson('/api/v1/payments', collect($this->receipt(1500))->except('allocations')->all())
            ->assertCreated()
            ->assertJsonPath('status', 'POSTED')
            ->assertJsonPath('allocated_amount', '1500.00');

        $this->assertSame(['PAID', 1000.0], [$oldest->fresh()->status, (float) $oldest->fresh()->amount_paid]);
        $this->assertSame(['PAID', 500.0], [$middle->fresh()->status, (float) $middle->fresh()->amount_paid]);
        $this->assertSame(['PART_PAID', 400.0], [$newest->fresh()->status, (float) $newest->fresh()->amount_paid]);

        $this->postJson('/api/v1/payments', collect($this->receipt(1000))->except('allocations')->all())
            ->assertCreated()
            ->assertJsonPath('allocated_amount', '400.00');
        $this->assertSame('PAID', $newest->fresh()->status);
    }

    public function test_paying_more_than_an_invoice_owes_is_rejected_and_saves_nothing(): void
    {
        $invoice = $this->invoice('INV-1', 1000, 400);

        $this->postJson('/api/v1/payments', $this->receipt(1000, [['invoice_id' => $invoice->id, 'amount' => 700]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['allocations']);

        $this->assertSame(0, Payment::count());
        $this->assertSame(400.0, (float) $invoice->fresh()->amount_paid);
    }

    public function test_another_customers_invoice_cannot_be_paid(): void
    {
        $other = Customer::create(['code' => 'CUST-002', 'name' => 'Someone Else']);
        $invoice = $this->invoice('INV-9', 1000, 0, $other);

        $this->postJson('/api/v1/payments', $this->receipt(500, [['invoice_id' => $invoice->id, 'amount' => 500]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['allocations']);

        $this->assertSame(0, Payment::count());
    }

    public function test_a_project_receipt_pays_only_that_projects_invoices_and_shows_on_the_project(): void
    {
        $site1 = Project::create(['customer_id' => $this->customer->id, 'code' => 'PRJ-1', 'name' => 'Site 1', 'start_date' => '2026-11-01', 'status' => 'ACTIVE']);
        $site2 = Project::create(['customer_id' => $this->customer->id, 'code' => 'PRJ-2', 'name' => 'Site 2', 'start_date' => '2026-11-01', 'status' => 'ACTIVE']);
        $olderOnSite1 = $this->invoice('INV-1', 1000, 0, null, '2026-11-10', $site1);
        $onSite2 = $this->invoice('INV-2', 500, 0, null, '2026-11-15', $site2);

        $this->postJson('/api/v1/payments', [...collect($this->receipt(700))->except('allocations')->all(), 'project_id' => $site2->id])
            ->assertCreated()
            ->assertJsonPath('project_id', $site2->id)
            ->assertJsonPath('allocated_amount', '500.00');

        $this->assertSame(0.0, (float) $olderOnSite1->fresh()->amount_paid);
        $this->assertSame('PAID', $onSite2->fresh()->status);
        $this->getJson("/api/v1/payments?project_id={$site2->id}")->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/payments?project_id={$site1->id}")->assertJsonCount(0, 'data');
    }

    public function test_a_receipt_cannot_name_another_customers_project(): void
    {
        $other = Customer::create(['code' => 'CUST-002', 'name' => 'Someone Else']);
        $theirs = Project::create(['customer_id' => $other->id, 'code' => 'PRJ-9', 'name' => 'Theirs', 'start_date' => '2026-11-01', 'status' => 'ACTIVE']);

        $this->postJson('/api/v1/payments', [...$this->receipt(100), 'project_id' => $theirs->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['project_id']);
    }

    public function test_a_receipt_can_be_verified_and_the_verification_revoked(): void
    {
        $id = $this->postJson('/api/v1/payments', $this->receipt(500))->assertCreated()->json('id');

        $this->postJson("/api/v1/payments/{$id}/verify")
            ->assertOk()
            ->assertJsonPath('is_verified', true)
            ->assertJsonPath('verified_by.id', auth()->id());
        $this->postJson("/api/v1/payments/{$id}/verify")->assertUnprocessable();
        $this->getJson('/api/v1/payments?verified=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.verified_by.id', auth()->id());

        $this->postJson("/api/v1/payments/{$id}/unverify")
            ->assertOk()
            ->assertJsonPath('is_verified', false)
            ->assertJsonPath('verified_by', null)
            ->assertJsonPath('status', 'POSTED');
        $this->getJson('/api/v1/payments?verified=1')->assertJsonCount(0, 'data');
    }

    public function test_a_cancelled_receipt_cannot_be_verified(): void
    {
        $id = $this->postJson('/api/v1/payments', $this->receipt(500))->assertCreated()->json('id');
        $this->postJson("/api/v1/payments/{$id}/cancel")->assertOk();

        $this->postJson("/api/v1/payments/{$id}/verify")->assertUnprocessable();
    }

    public function test_receipts_can_be_searched_by_customer_or_reference(): void
    {
        $other = Customer::create(['code' => 'CUST-002', 'name' => 'Biju Varghese']);
        $this->postJson('/api/v1/payments', $this->receipt(100))->assertCreated();
        $this->postJson('/api/v1/payments', [...$this->receipt(200), 'customer_id' => $other->id, 'reference_number' => 'CHQ-55'])->assertCreated();

        $this->getJson('/api/v1/payments?search=Biju')->assertJsonCount(1, 'data')->assertJsonPath('data.0.amount', '200.00');
        $this->getJson('/api/v1/payments?search=CHQ-55')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/payments?search=Anitha')->assertJsonCount(1, 'data')->assertJsonPath('data.0.amount', '100.00');
    }

    private function invoice(string $number, float $total, float $paid = 0, ?Customer $customer = null, string $date = '2026-11-20', ?Project $project = null): Invoice
    {
        return Invoice::create([
            'project_id' => $project?->id,
            'invoice_number' => $number, 'customer_id' => ($customer ?? $this->customer)->id, 'invoice_date' => $date,
            'subtotal' => $total, 'grand_total' => $total, 'amount_paid' => $paid, 'status' => $paid > 0 ? 'PART_PAID' : 'POSTED',
        ]);
    }

    /**
     * @param  array<int, array{invoice_id: int, amount: float|int}>  $allocations
     * @return array<string, mixed>
     */
    private function receipt(float $amount, array $allocations = []): array
    {
        return [
            'customer_id' => $this->customer->id,
            'payment_date' => '2026-12-07',
            'payment_method' => 'UPI',
            'reference_number' => 'UTR123',
            'amount' => $amount,
            'allocations' => $allocations,
        ];
    }
}
