<?php

namespace App\Models;

use App\Enums\ReimbursementStatus;
use App\Models\Concerns\BelongsToContractor;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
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

    /** Office means overheads that are not tied to any project. */
    #[Scope]
    protected function section(Builder $query, ?string $section): void
    {
        match ($section) {
            'office' => $query->whereNull('project_id'),
            'projects' => $query->whereNotNull('project_id'),
            default => null,
        };
    }

    /** Bulk payroll writes a summary expense; salaries are read from salary payments instead. */
    #[Scope]
    protected function withoutPayrollSummaries(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('reference_number')->orWhere('reference_number', 'not like', 'PAYROLL-%'));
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
