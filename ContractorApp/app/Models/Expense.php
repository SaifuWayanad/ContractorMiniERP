<?php

namespace App\Models;

use App\Enums\ReimbursementStatus;
use App\Models\Concerns\BelongsToContractor;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'project_id', 'work_id', 'heading', 'category', 'is_work_related',
    'expense_date', 'amount', 'payment_method', 'reference_number', 'notes',
    'paid_by_employee_id', 'reimbursement_status', 'reimbursed_in_salary_payment_id',
])]
class Expense extends Model
{
    use BelongsToContractor, LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'expense_date'        => 'date',
            'amount'              => 'decimal:2',
            'is_work_related'     => 'boolean',
            'reimbursement_status' => ReimbursementStatus::class,
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<Employee, $this> */
    public function paidByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'paid_by_employee_id')->withTrashed();
    }

    /** @return BelongsTo<SalaryPayment, $this> */
    public function reimbursedInSalaryPayment(): BelongsTo
    {
        return $this->belongsTo(SalaryPayment::class, 'reimbursed_in_salary_payment_id');
    }

    public function isPaidByEmployee(): bool
    {
        return $this->paid_by_employee_id !== null;
    }

    public function activityLabel(): string
    {
        return $this->heading;
    }
}
