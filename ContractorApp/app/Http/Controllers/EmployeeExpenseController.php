<?php

namespace App\Http\Controllers;

use App\Enums\ReimbursementStatus;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Project;
use App\Models\ProjectPayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class EmployeeExpenseController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Expense::class);

        $user            = $request->user();
        $linkedEmployee  = $user->linkedEmployee();
        // Employee portal users always see only their own expenses.
        $fixedEmployeeId = $linkedEmployee?->id;

        $filters = [
            'employee_id' => $fixedEmployeeId ?? ($request->integer('employee_id') ?: null),
            'status'      => $request->string('status')->trim()->value() ?: null,
        ];

        $baseQuery = fn () => Expense::query()
            ->whereNotNull('paid_by_employee_id')
            ->when($filters['employee_id'], fn (Builder $q, int $eid) => $q->where('paid_by_employee_id', $eid))
            ->when($filters['status'], fn (Builder $q, string $s) => $q->where('reimbursement_status', $s));

        $expenses = $baseQuery()
            ->with(['paidByEmployee:id,name', 'project:id,name'])
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->paginate($this->perPage())
            ->withQueryString();

        $pendingTotal = $baseQuery()->where('reimbursement_status', ReimbursementStatus::Pending->value)->sum('amount');
        $paidTotal    = $baseQuery()->where('reimbursement_status', ReimbursementStatus::Paid->value)->sum('amount');

        return view('employee-expenses.index', [
            'expenses'        => $expenses,
            'filters'         => $filters,
            'pendingTotal'    => (float) $pendingTotal,
            'paidTotal'       => (float) $paidTotal,
            'allEmployees'    => Employee::where('status', 'active')->orderBy('name')->pluck('name', 'id'),
            'statuses'        => ReimbursementStatus::options(),
            'isEmployeePortal'=> $fixedEmployeeId !== null,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Expense::class);

        $expense = new Expense(['expense_date' => today()->toDateString()]);

        return view('employee-expenses.create', $this->formData($expense));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Expense::class);

        $employee = $request->user()->linkedEmployee();

        $data = $request->validate([
            'project_id'     => ['nullable', 'integer', 'exists:projects,id'],
            'heading'        => ['required', 'string', 'max:200'],
            'amount'         => ['required', 'numeric', 'min:0.01'],
            'expense_date'   => ['nullable', 'date'],
            'payment_method' => ['nullable', 'string', 'max:100'],
        ]);

        $data['expense_date']         = $data['expense_date'] ?: today()->toDateString();
        $data['paid_by_employee_id']  = $employee?->id;
        $data['reimbursement_status'] = ReimbursementStatus::Pending->value;
        $data['contractor_id']        = $request->user()->contractor_id;

        $expense = Expense::create($data);

        return to_route('employee-expenses.index')
            ->with('toast', "Expense \"{$expense->heading}\" recorded.");
    }

    public function edit(Expense $employeeExpense): View
    {
        $this->authorize('update', $employeeExpense);

        abort_if(! $employeeExpense->isPaidByEmployee(), 404);

        return view('employee-expenses.edit', $this->formData($employeeExpense));
    }

    public function update(Request $request, Expense $employeeExpense): RedirectResponse
    {
        $this->authorize('update', $employeeExpense);

        abort_if(! $employeeExpense->isPaidByEmployee(), 404);

        $data = $request->validate([
            'project_id'     => ['nullable', 'integer', 'exists:projects,id'],
            'heading'        => ['required', 'string', 'max:200'],
            'amount'         => ['required', 'numeric', 'min:0.01'],
            'expense_date'   => ['nullable', 'date'],
            'payment_method' => ['nullable', 'string', 'max:100'],
        ]);

        $data['expense_date'] = $data['expense_date'] ?: today()->toDateString();

        $employeeExpense->update($data);

        return to_route('employee-expenses.index')
            ->with('toast', "Expense \"{$employeeExpense->heading}\" updated.");
    }

    public function destroy(Expense $employeeExpense): RedirectResponse
    {
        $this->authorize('delete', $employeeExpense);

        abort_if(! $employeeExpense->isPaidByEmployee(), 404);

        $label = $employeeExpense->heading;
        $employeeExpense->delete();

        return to_route('employee-expenses.index')
            ->with('toast', "Expense \"{$label}\" deleted.");
    }

    public function markPaid(Request $request, Expense $employeeExpense): RedirectResponse
    {
        $this->authorize('update', $employeeExpense);

        abort_if(! $employeeExpense->isPaidByEmployee(), 404);

        if ($employeeExpense->reimbursement_status === ReimbursementStatus::Paid) {
            return back()->with('toast', 'Already marked as paid.');
        }

        $employeeExpense->update(['reimbursement_status' => ReimbursementStatus::Paid->value]);

        return back()->with('toast', "Marked as paid for {$employeeExpense->paidByEmployee?->name}.");
    }

    /** @return array<string, mixed> */
    private function formData(Expense $expense): array
    {
        return [
            'expense'        => $expense,
            'projects'       => Project::orderBy('name')->pluck('name', 'id'),
            'paymentMethods' => $this->paymentMethods(),
        ];
    }

    private function paymentMethods(): Collection
    {
        $defaults = collect(['Bank Transfer', 'Card', 'Cash', 'Cheque', 'UPI']);
        $fromDb   = Expense::whereNotNull('payment_method')->distinct()->pluck('payment_method');
        $fromPay  = ProjectPayment::whereNotNull('payment_method')->distinct()->pluck('payment_method');

        return $defaults->merge($fromDb)->merge($fromPay)->unique()->sort()->values();
    }
}
