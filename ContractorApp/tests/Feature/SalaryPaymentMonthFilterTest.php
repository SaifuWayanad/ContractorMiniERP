<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\SalaryPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalaryPaymentMonthFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_shows_current_month_by_default(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 12));
        [, $owner] = $this->contractorWithOwner();
        $this->actingAs($owner);
        $employee = Employee::create(['name' => 'One', 'status' => 'active', 'salary_type' => 'monthly']);
        foreach ([11 => 1111, 12 => 2222] as $month => $amount) {
            SalaryPayment::create(['employee_id' => $employee->id, 'period_month' => $month, 'period_year' => 2026, 'amount' => $amount, 'status' => 'paid', 'payment_date' => "2026-{$month}-05"]);
        }

        $this->get(route('salary-payments.index'))->assertOk()->assertSee('2,222.00')->assertDontSee('1,111.00');
        $this->get(route('salary-payments.index', ['month' => '2026-11']))->assertSee('1,111.00')->assertDontSee('2,222.00');
        $this->get(route('salary-payments.index', ['month' => '']))->assertSee('1,111.00')->assertSee('2,222.00');
    }
}
