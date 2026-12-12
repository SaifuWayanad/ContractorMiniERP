<?php

namespace App\Http\Controllers;

use App\Enums\ReimbursementStatus;
use App\Http\Requests\ExpenseRequest;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Project;
use App\Models\ProjectPayment;
use App\Models\SalaryPayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Expense::class);

        $search  = $request->string('search')->trim()->value();
        $filters = [
            'search'     => $search,
            'client_id'  => $request->integer('client_id') ?: null,
            'project_id' => $request->integer('project_id') ?: null,
            'category'   => $request->string('category')->trim()->value() ?: null,
            'section'    => in_array($request->string('section')->value(), ['office', 'projects'], true) ? $request->string('section')->value() : null,
        ];

        $expenses = Expense::query()
            ->with('project:id,name')
            ->withoutPayrollSummaries()
            ->section($filters['section'])
            ->when($filters['client_id'], fn (Builder $q, int $cid) => $q->whereHas('project', fn (Builder $p) => $p->where('client_id', $cid)))
            ->when($filters['project_id'], fn (Builder $q, int $pid) => $q->where('project_id', $pid))
            ->when($filters['category'], fn (Builder $q, string $cat) => $q->where('category', $cat))
            ->when($search !== '', fn (Builder $q) => $q->where(function (Builder $q) use ($search) {
                $like = '%'.$search.'%';
                $q->where('heading', 'like', $like)
                    ->orWhere('category', 'like', $like);
            }))
            ->get();

        $includeSalaries = $filters['section'] !== 'projects'
            && ! $filters['client_id'] && ! $filters['project_id']
            && in_array($filters['category'], [null, SalaryPayment::EXPENSE_CATEGORY], true)
            && $request->user()->can('viewAny', SalaryPayment::class);

        $salaries = $includeSalaries
            ? SalaryPayment::query()
                ->asOfficeExpense()
                ->with('employee:id,name')
                ->when($search !== '' && stripos(SalaryPayment::EXPENSE_CATEGORY, $search) === false,
                    fn (Builder $q) => $q->whereHas('employee', fn (Builder $e) => $e->where('name', 'like', '%'.$search.'%')))
                ->get()
                ->filter(fn (SalaryPayment $salary): bool => $salary->officeAmount() > 0)
            : collect();

        $entries = $expenses->toBase()
            ->concat($salaries)
            ->sortByDesc(fn ($entry) => $entry instanceof SalaryPayment ? $entry->payment_date : $entry->expense_date)
            ->values();

        $officeTotal = $expenses->whereNull('project_id')->sum('amount') + $salaries->sum(fn (SalaryPayment $salary) => $salary->officeAmount());
        $projectTotal = $expenses->whereNotNull('project_id')->sum('amount');

        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginated = new LengthAwarePaginator(
            $entries->forPage($page, $this->perPage())->values(),
            $entries->count(),
            $this->perPage(),
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        $clients  = Client::orderBy('name')->pluck('name', 'id');
        $projects = $filters['client_id']
            ? Project::where('client_id', $filters['client_id'])->orderBy('name')->pluck('name', 'id')
            : Project::orderBy('name')->pluck('name', 'id');

        return view('expenses.index', [
            'expenses'   => $paginated,
            'officeTotal'  => $officeTotal,
            'projectTotal' => $projectTotal,
            'filters'    => $filters,
            'clients'    => $clients,
            'projects'   => $projects,
            'categories' => Expense::select('category')->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Expense::class);

        $expense = new Expense(['expense_date' => today()->toDateString()]);
        $expense->project_id = $request->integer('project_id') ?: null;

        return view('expenses.create', $this->formData($expense));
    }

    public function store(ExpenseRequest $request): RedirectResponse
    {
        $this->authorize('create', Expense::class);

        $data = $request->validated();
        $data['reimbursement_status'] = $data['paid_by_employee_id']
            ? ReimbursementStatus::Pending->value
            : null;

        $expense = Expense::create($data);

        $redirect = $request->input('from') === 'project'
            ? to_route('projects.show', $expense->project_id)
            : to_route('expenses.index');

        return $redirect->with('toast', "Expense \"{$expense->heading}\" recorded.");
    }

    public function edit(Expense $expense): View
    {
        $this->authorize('update', $expense);

        return view('expenses.edit', $this->formData($expense));
    }

    public function update(ExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $this->authorize('update', $expense);

        $data = $request->validated();

        // Auto-manage reimbursement_status when paid_by_employee_id changes
        if ($data['paid_by_employee_id'] && ! $expense->paid_by_employee_id) {
            $data['reimbursement_status'] = ReimbursementStatus::Pending->value;
        } elseif (! $data['paid_by_employee_id']) {
            $data['reimbursement_status'] = null;
            $data['reimbursed_in_salary_payment_id'] = null;
        }

        $expense->update($data);

        $redirect = $request->input('from') === 'project'
            ? to_route('projects.show', $expense->project_id)
            : to_route('expenses.index');

        return $redirect->with('toast', "Expense \"{$expense->heading}\" updated.");
    }

    public function updateReimbursement(Request $request, Expense $expense): RedirectResponse
    {
        $this->authorize('update', $expense);

        $status = ReimbursementStatus::tryFrom($request->string('status')->value());

        if (! $status || ! $expense->isPaidByEmployee()) {
            return back()->with('toast', 'Invalid reimbursement action.');
        }

        // Prevent overriding a completed (paid) reimbursement
        if ($expense->reimbursement_status === ReimbursementStatus::Paid && $status !== ReimbursementStatus::Paid) {
            return back()->with('toast', 'This reimbursement has already been paid.');
        }

        $expense->update(['reimbursement_status' => $status->value]);

        return back()->with('toast', "Reimbursement marked as {$status->label()}.");
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $this->authorize('delete', $expense);

        $projectId = $expense->project_id;
        $label     = $expense->heading;
        $expense->delete();

        $redirect = $projectId
            ? to_route('projects.show', $projectId)
            : to_route('expenses.index');

        return $redirect->with('toast', "Expense \"{$label}\" deleted.");
    }

    /** @return array<string, mixed> */
    private function formData(Expense $expense): array
    {
        return [
            'expense'        => $expense,
            'projects'       => Project::query()
                ->where(fn (Builder $q) => $q->open()->orWhere('id', $expense->project_id))
                ->orderBy('name')->pluck('name', 'id'),
            'categories'     => Expense::select('category')->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'paymentMethods' => $this->paymentMethods(),
            'employees'      => Employee::where('status', 'active')->orderBy('name')->pluck('name', 'id'),
        ];
    }

    private function paymentMethods(): Collection
    {
        $defaults = collect(['Bank Transfer', 'Card', 'Cash', 'Cheque', 'UPI']);
        $fromExpenses  = Expense::whereNotNull('payment_method')->distinct()->pluck('payment_method');
        $fromPayments  = ProjectPayment::whereNotNull('payment_method')->distinct()->pluck('payment_method');

        return $defaults->merge($fromExpenses)->merge($fromPayments)->unique()->sort()->values();
    }
}
