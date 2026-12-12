<?php

namespace App\Models;

use App\Enums\SalaryPaymentStatus;
use App\Models\Concerns\BelongsToContractor;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'employee_id', 'period_month', 'period_year', 'period_start', 'period_end',
    'amount', 'base_amount', 'deductions', 'reimbursements',
    'payment_date', 'payment_method', 'status', 'notes', 'calculation_notes',
])]
class SalaryPayment extends Model
{
    use BelongsToContractor, LogsActivity;

    protected function casts(): array
    {
        return [
            'status'         => SalaryPaymentStatus::class,
            'payment_date'   => 'date',
            'period_start'   => 'date',
            'period_end'     => 'date',
            'amount'         => 'decimal:2',
            'base_amount'    => 'decimal:2',
            'deductions'     => 'decimal:2',
            'reimbursements' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /** Expenses that were reimbursed as part of this payment */
    public function reimbursedExpenses(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Expense::class, 'reimbursed_in_salary_payment_id');
    }

    public const EXPENSE_CATEGORY = 'Salary & Wages';

    /** Paid salaries, with the reimbursed amount loaded so it is not counted twice. */
    #[Scope]
    protected function asOfficeExpense(Builder $query): void
    {
        $query->where('status', SalaryPaymentStatus::Paid)->withSum('reimbursedExpenses', 'amount');
    }

    /** Salary cost excluding employee expenses, which are already listed on their own. */
    public function officeAmount(): float
    {
        return max(0, (float) $this->amount - (float) $this->reimbursed_expenses_sum_amount);
    }

    /** Human-readable period label, e.g. "Nov 2026" or "5 Nov – 4 Dec 2026" */
    public function periodLabel(): string
    {
        if ($this->period_start && $this->period_end) {
            return $this->period_start->format('d M') . ' – ' . $this->period_end->format('d M Y');
        }
        return \Carbon\Carbon::createFromDate($this->period_year, $this->period_month, 1)->format('M Y');
    }

    public function activityLabel(): string
    {
        return "Salary #{$this->id}";
    }
}
