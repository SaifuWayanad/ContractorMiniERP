<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollDueTodayTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_employees_due_today_are_preselected_from_the_alert(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 12));
        [, $owner] = $this->contractorWithOwner();
        $this->actingAs($owner);
        $make = fn (string $name, int $day) => Employee::create(['name' => $name, 'status' => 'active', 'salary_type' => 'monthly', 'salary_amount' => 1000, 'salary_date' => $day]);
        $due = $make('Due', 12);
        $make('Later', 20);

        $this->get(route('dashboard'))->assertOk()->assertSee('due_today=1');
        $this->get(route('salary-payments.bulk', ['due_today' => 1]))->assertOk()->assertViewHas('dueTodayIds', [$due->id]);
        $this->get(route('salary-payments.bulk'))->assertOk()->assertViewHas('dueTodayIds', null);
    }

    public function test_typed_reimbursement_is_saved(): void
    {
        [, $owner] = $this->contractorWithOwner();
        $this->actingAs($owner);
        $employee = Employee::create(['name' => 'One', 'status' => 'active', 'salary_type' => 'monthly', 'salary_amount' => 1000]);

        $this->get(route('salary-payments.bulk'))->assertOk()->assertSee("rows[{$employee->id}][reimbursements]", false);
        $this->post(route('salary-payments.bulk.save'), [
            'month' => 12, 'year' => 2026, 'payment_date' => '2026-12-12', 'status' => 'paid', 'payment_method' => 'Cash',
            'rows' => [$employee->id => ['include' => 1, 'amount' => 1250, 'reimbursements' => 250, 'notes' => '']],
        ])->assertRedirect(route('salary-payments.index', ['month' => '2026-12']));

        $payment = \App\Models\SalaryPayment::sole();
        $this->assertSame(['1250.00', '250.00'], [$payment->amount, $payment->reimbursements]);

        $this->get(route('salary-payments.bulk', ['month' => 12, 'year' => 2026]))
            ->assertSee('Payment Completed')->assertSee("revoke-{$payment->id}", false)->assertDontSee("rows[{$employee->id}][include]", false);

        $expense = \App\Models\Expense::create(['heading' => 'Fuel', 'amount' => 50, 'expense_date' => '2026-12-01', 'paid_by_employee_id' => $employee->id,
            'reimbursement_status' => 'paid', 'reimbursed_in_salary_payment_id' => $payment->id]);

        $this->delete(route('salary-payments.destroy', $payment))->assertRedirect();
        $this->assertModelMissing($payment);
        $this->assertNull($expense->fresh()->reimbursed_in_salary_payment_id);
        $this->assertSame('pending', $expense->fresh()->reimbursement_status->value);
        $this->assertNull(\App\Models\Expense::where('reference_number', 'PAYROLL-2026-12')->first());
    }
}
