<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Enums\ReimbursementStatus;
use App\Models\Attendance;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Project;
use App\Models\SalaryPayment;
use App\Models\ProjectPayment;
use App\Models\Purchase;
use App\Models\SiteWorker;
use App\Models\SiteWorkerAttendance;
use App\Models\SiteWorkerPayment;
use App\Models\Work;
use App\Models\WorkPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function outstanding(Request $request): View
    {
        $this->authorize('reports.outstanding');

        $statusFilter   = $request->string('status')->value() ?: null;
        $search         = $request->string('search')->trim()->value();
        $clientIdFilter = $request->integer('client_id') ?: null;
        $locationFilter = $request->string('location')->trim()->value() ?: null;

        $baseQuery = Project::query()
            ->when($statusFilter, fn ($q, $s) => $q->where('status', $s))
            ->when($search !== '', fn ($q) => $q->search($search))
            ->when($clientIdFilter, fn ($q, $id) => $q->where('client_id', $id))
            ->when($locationFilter, fn ($q, $loc) => $q->where('location', $loc));

        // All matching IDs for KPI totals
        $allIds = (clone $baseQuery)->pluck('id');

        $allPurchases   = Purchase::whereIn('project_id', $allIds)->sum('line_total');
        $allExpenses    = Expense::whereIn('project_id', $allIds)->sum('amount')
                        + Work::whereIn('project_id', $allIds)->whereNotNull('amount')->sum('amount');
        $allPayments    = ProjectPayment::whereIn('project_id', $allIds)->sum('amount_received');
        $allBudget      = Project::whereIn('id', $allIds)->sum('budget');

        $totals = [
            'budget'      => (float) $allBudget,
            'purchases'   => (float) $allPurchases,
            'expenses'    => (float) $allExpenses,
            'total_cost'  => (float) $allPurchases + (float) $allExpenses,
            'payments'    => (float) $allPayments,
            'outstanding' => (float) $allBudget - (float) $allPayments,
            'balance'     => (float) $allBudget - ((float) $allPurchases + (float) $allExpenses),
        ];

        // Paginated projects for table
        $paginated = (clone $baseQuery)
            ->with(['client:id,name'])
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $pageIds = $paginated->pluck('id');

        $purchaseTotals = Purchase::whereIn('project_id', $pageIds)
            ->select('project_id', DB::raw('SUM(line_total) as total'))
            ->groupBy('project_id')->pluck('total', 'project_id');

        $expenseOnlyTotals = Expense::whereIn('project_id', $pageIds)
            ->select('project_id', DB::raw('SUM(amount) as total'))
            ->groupBy('project_id')->pluck('total', 'project_id');

        $workExpenseTotals = Work::whereIn('project_id', $pageIds)
            ->whereNotNull('amount')
            ->select('project_id', DB::raw('SUM(amount) as total'))
            ->groupBy('project_id')->pluck('total', 'project_id');

        $expenseTotals = $pageIds->mapWithKeys(fn ($id) => [
            $id => (float) ($expenseOnlyTotals[$id] ?? 0) + (float) ($workExpenseTotals[$id] ?? 0),
        ]);

        $paymentTotals = ProjectPayment::whereIn('project_id', $pageIds)
            ->select('project_id', DB::raw('SUM(amount_received) as total'))
            ->groupBy('project_id')->pluck('total', 'project_id');

        $rows = $paginated->through(function (Project $project) use ($purchaseTotals, $expenseTotals, $paymentTotals) {
            $purchases   = (float) ($purchaseTotals[$project->id] ?? 0);
            $expenses    = (float) ($expenseTotals[$project->id] ?? 0);
            $payments    = (float) ($paymentTotals[$project->id] ?? 0);
            $budget      = (float) ($project->budget ?? 0);
            $totalCost   = $purchases + $expenses;
            $outstanding = $budget - $payments;

            return [
                'project'     => $project,
                'budget'      => $budget,
                'purchases'   => $purchases,
                'expenses'    => $expenses,
                'total_cost'  => $totalCost,
                'payments'    => $payments,
                'outstanding' => $outstanding,
                'balance'     => $budget - $totalCost,
            ];
        });

        return view('reports.outstanding', [
            'rows'           => $rows,
            'totals'         => $totals,
            'statusFilter'   => $statusFilter,
            'search'         => $search,
            'clientIdFilter' => $clientIdFilter,
            'locationFilter' => $locationFilter,
            'clients'        => Client::orderBy('name')->pluck('name', 'id'),
            'locations'      => Project::whereNotNull('location')->where('location', '!=', '')->distinct()->orderBy('location')->pluck('location'),
        ]);
    }

    public function collections(Request $request): View
    {
        $this->authorize('reports.collections');

        $period       = $request->string('period')->trim()->value() ?: 'all_time';
        $projectId    = $request->integer('project_id') ?: null;
        $clientId     = $request->integer('client_id') ?: null;
        $methodFilter = $request->string('payment_method')->trim()->value() ?: null;

        [$dateFrom, $dateTo] = match ($period) {
            'today'      => [today()->toDateString(), today()->toDateString()],
            'this_week'  => [now()->startOfWeek()->toDateString(), now()->endOfWeek()->toDateString()],
            'this_month' => [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth()->toDateString(), now()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'this_year'  => [now()->startOfYear()->toDateString(), now()->endOfYear()->toDateString()],
            'all_time'   => [null, null],
            'custom'     => [
                $request->string('date_from')->trim()->value() ?: null,
                $request->string('date_to')->trim()->value() ?: null,
            ],
            default      => [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()],
        };

        $payments = ProjectPayment::query()
            ->with(['project:id,name,project_number,client_id', 'project.client:id,name'])
            ->when($dateFrom, fn ($q) => $q->whereDate('payment_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('payment_date', '<=', $dateTo))
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->when($clientId, fn ($q) => $q->whereHas('project', fn ($p) => $p->where('client_id', $clientId)))
            ->when($methodFilter, fn ($q) => $q->where('payment_method', $methodFilter))
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        // Distinct methods across filtered results
        $methods = $payments->pluck('payment_method')
            ->map(fn ($m) => $m ?? 'Other')
            ->unique()->sort()->values();

        // Grand totals per method
        $methodGrandTotals = $methods->mapWithKeys(fn ($m) => [
            $m => (float) $payments->filter(fn ($p) => ($p->payment_method ?? 'Other') === $m)->sum('amount_received'),
        ]);

        // Build Customer → Project → Transactions hierarchy
        $byClient = $payments->groupBy(fn ($p) => $p->project?->client_id ?? 0);

        $customerRows = $byClient->map(function ($clientPayments, $clientId) use ($methods) {
            $client = $clientPayments->first()->project?->client;

            $customerMethods = $methods->mapWithKeys(fn ($m) => [
                $m => (float) $clientPayments->filter(fn ($p) => ($p->payment_method ?? 'Other') === $m)->sum('amount_received'),
            ]);

            $byProject = $clientPayments->groupBy('project_id');
            $projectRows = $byProject->map(function ($projectPayments, $pid) use ($methods) {
                $project = $projectPayments->first()->project;

                $projectMethods = $methods->mapWithKeys(fn ($m) => [
                    $m => (float) $projectPayments->filter(fn ($p) => ($p->payment_method ?? 'Other') === $m)->sum('amount_received'),
                ]);

                return [
                    'project_id'     => $pid,
                    'project_name'   => $project?->name ?? 'Unknown',
                    'project_number' => $project?->project_number,
                    'methods'        => $projectMethods,
                    'total'          => (float) $projectPayments->sum('amount_received'),
                    'transactions'   => $projectPayments->values(),
                ];
            })->values()->sortBy('project_name')->values();

            return [
                'client_id'   => $clientId,
                'client_name' => $client?->name ?? 'Unknown',
                'methods'     => $customerMethods,
                'total'       => (float) $clientPayments->sum('amount_received'),
                'projects'    => $projectRows,
            ];
        })->values()->sortBy('client_name')->values();

        return view('reports.collections', [
            'payments'          => $payments,
            'customerRows'      => $customerRows,
            'methods'           => $methods,
            'methodGrandTotals' => $methodGrandTotals,
            'grandTotal'        => (float) $payments->sum('amount_received'),
            'period'            => $period,
            'dateFrom'          => $dateFrom,
            'dateTo'            => $dateTo,
            'projectId'         => $projectId,
            'clientId'          => $clientId,
            'methodFilter'      => $methodFilter,
            'clients'           => Client::orderBy('name')->pluck('name', 'id'),
            'projects'          => Project::orderBy('name')->pluck('name', 'id'),
            'allMethods'        => ProjectPayment::whereNotNull('payment_method')->distinct()->orderBy('payment_method')->pluck('payment_method'),
        ]);
    }

    public function expenses(Request $request): View
    {
        $this->authorize('reports.expenses');

        $period         = $request->string('period')->trim()->value() ?: 'all_time';
        $projectId      = $request->integer('project_id') ?: null;
        $categoryFilter = $request->string('category')->trim()->value() ?: null;
        $section        = in_array($request->string('section')->value(), ['office', 'projects'], true) ? $request->string('section')->value() : null;

        [$dateFrom, $dateTo] = match ($period) {
            'today'      => [today()->toDateString(), today()->toDateString()],
            'this_week'  => [now()->startOfWeek()->toDateString(), now()->endOfWeek()->toDateString()],
            'this_month' => [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth()->toDateString(), now()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'this_year'  => [now()->startOfYear()->toDateString(), now()->endOfYear()->toDateString()],
            'all_time'   => [null, null],
            'custom'     => [
                $request->string('date_from')->trim()->value() ?: null,
                $request->string('date_to')->trim()->value() ?: null,
            ],
            default      => [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()],
        };

        // Expense records
        $expenseRecords = Expense::query()
            ->with(['project:id,name,project_number'])
            ->withoutPayrollSummaries()
            ->section($section)
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->when($categoryFilter, fn ($q) => $q->where('category', $categoryFilter))
            ->when($dateFrom, fn ($q) => $q->whereDate('expense_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('expense_date', '<=', $dateTo))
            ->get();

        $expenseRows = $expenseRecords->map(fn ($e) => [
            'date'           => $e->expense_date,
            'project'        => $e->project,
            'category'       => $e->category,
            'heading'        => $e->heading,
            'payment_method' => $e->payment_method,
            'amount'         => (float) $e->amount,
            'is_work'        => (bool) $e->is_work_related,
        ]);

        // Work payment records (one row per payment entry, only when no category filter or filter = "Labour")
        $workRows = collect();
        if ($section !== 'office' && (! $categoryFilter || strtolower($categoryFilter) === 'work')) {
            $workRows = WorkPayment::query()
                ->with(['work:id,title,project_id,created_at', 'work.project:id,name,project_number'])
                ->whereHas('work')   // enforces contractor scope via Work's global scope
                ->when($projectId, fn ($q) => $q->whereHas('work', fn ($w) => $w->where('project_id', $projectId)))
                ->when($dateFrom, fn ($q) => $q->whereHas('work', fn ($w) => $w->whereDate('created_at', '>=', $dateFrom)))
                ->when($dateTo, fn ($q) => $q->whereHas('work', fn ($w) => $w->whereDate('created_at', '<=', $dateTo)))
                ->get()
                ->map(fn ($wp) => [
                    'date'           => $wp->work?->created_at->toDate(),
                    'project'        => $wp->work?->project,
                    'category'       => 'Work',
                    'heading'        => $wp->work?->title,
                    'payment_method' => $wp->payment_method,
                    'amount'         => (float) $wp->amount,
                    'is_work'        => true,
                ]);
        }

        $canSeeSalaries = $request->user()->can('viewAny', SalaryPayment::class);
        $salaryRows = collect();
        if ($canSeeSalaries && $section !== 'projects' && ! $projectId && (! $categoryFilter || $categoryFilter === SalaryPayment::EXPENSE_CATEGORY)) {
            $salaryRows = SalaryPayment::query()
                ->asOfficeExpense()
                ->with('employee:id,name')
                ->when($dateFrom, fn ($q) => $q->whereDate('payment_date', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('payment_date', '<=', $dateTo))
                ->get()
                ->map(fn ($s) => [
                    'date'           => $s->payment_date,
                    'project'        => null,
                    'category'       => SalaryPayment::EXPENSE_CATEGORY,
                    'heading'        => "Salary — {$s->employee?->name} ({$s->periodLabel()})",
                    'payment_method' => $s->payment_method,
                    'amount'         => $s->officeAmount(),
                    'is_work'        => false,
                ])
                ->where('amount', '>', 0);
        }

        $rows = $expenseRows->concat($salaryRows)->concat($workRows)
            ->sortByDesc('date')
            ->values();

        $allCategories = Expense::whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->concat($canSeeSalaries ? ['Work', SalaryPayment::EXPENSE_CATEGORY] : ['Work'])
            ->unique()->sort()->values();

        return view('reports.expenses', [
            'rows'           => $rows,
            'grandTotal'     => $rows->sum('amount'),
            'officeTotal'    => $rows->whereNull('project')->sum('amount'),
            'projectTotal'   => $rows->whereNotNull('project')->sum('amount'),
            'section'        => $section,
            'period'         => $period,
            'dateFrom'       => $dateFrom,
            'dateTo'         => $dateTo,
            'projectId'      => $projectId,
            'categoryFilter' => $categoryFilter,
            'projects'       => Project::orderBy('name')->pluck('name', 'id'),
            'allCategories'  => $allCategories,
        ]);
    }

    public function customerOutstanding(Request $request): View
    {
        $this->authorize('reports.customer_outstanding');

        $search         = $request->string('search')->trim()->value();
        $locationFilter = $request->string('location')->trim()->value() ?: null;

        $projectQuery = Project::query()
            ->when($locationFilter, fn ($q, $loc) => $q->where('location', $loc))
            ->when($search !== '', fn ($q) => $q->whereHas('client', fn ($cq) => $cq->where('name', 'like', '%'.$search.'%')));

        $allIds = $projectQuery->pluck('id');

        $clientIds = Project::whereIn('id', $allIds)->distinct()->pluck('client_id')->filter();

        $purchaseTotals = Purchase::whereIn('project_id', $allIds)
            ->join('projects', 'projects.id', '=', 'purchases.project_id')
            ->select('projects.client_id', DB::raw('SUM(purchases.line_total) as total'))
            ->groupBy('projects.client_id')->pluck('total', 'client_id');

        $expenseOnlyByClient = Expense::whereIn('project_id', $allIds)
            ->join('projects', 'projects.id', '=', 'expenses.project_id')
            ->select('projects.client_id', DB::raw('SUM(expenses.amount) as total'))
            ->groupBy('projects.client_id')->pluck('total', 'client_id');

        $workExpenseByClient = Work::whereIn('project_id', $allIds)
            ->whereNotNull('amount')
            ->join('projects', 'projects.id', '=', 'works.project_id')
            ->select('projects.client_id', DB::raw('SUM(works.amount) as total'))
            ->groupBy('projects.client_id')->pluck('total', 'client_id');

        $expenseTotals = $clientIds->mapWithKeys(fn ($id) => [
            $id => (float) ($expenseOnlyByClient[$id] ?? 0) + (float) ($workExpenseByClient[$id] ?? 0),
        ]);

        $paymentTotals = ProjectPayment::whereIn('project_id', $allIds)
            ->join('projects', 'projects.id', '=', 'project_payments.project_id')
            ->select('projects.client_id', DB::raw('SUM(project_payments.amount_received) as total'))
            ->groupBy('projects.client_id')->pluck('total', 'client_id');

        $budgetTotals = Project::whereIn('id', $allIds)
            ->select('client_id', DB::raw('SUM(budget) as total'))
            ->groupBy('client_id')->pluck('total', 'client_id');

        $projectCounts = Project::whereIn('id', $allIds)
            ->select('client_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('client_id')->pluck('cnt', 'client_id');

        $clients = Client::whereIn('id', $clientIds)->orderBy('name')->get(['id', 'name']);

        $rows = $clients->map(function (Client $client) use ($purchaseTotals, $expenseTotals, $paymentTotals, $budgetTotals, $projectCounts) {
            $purchases   = (float) ($purchaseTotals[$client->id] ?? 0);
            $expenses    = (float) ($expenseTotals[$client->id] ?? 0);
            $payments    = (float) ($paymentTotals[$client->id] ?? 0);
            $budget      = (float) ($budgetTotals[$client->id] ?? 0);
            $totalCost   = $purchases + $expenses;

            return [
                'client'       => $client,
                'projects'     => (int) ($projectCounts[$client->id] ?? 0),
                'budget'       => $budget,
                'total_cost'   => $totalCost,
                'payments'     => $payments,
                'outstanding'  => $budget - $payments,
                'balance'      => $budget - $totalCost,
            ];
        });

        $totals = [
            'budget'      => $rows->sum('budget'),
            'total_cost'  => $rows->sum('total_cost'),
            'payments'    => $rows->sum('payments'),
            'outstanding' => $rows->sum('outstanding'),
            'balance'     => $rows->sum('balance'),
        ];

        return view('reports.customer-outstanding', [
            'rows'           => $rows,
            'totals'         => $totals,
            'search'         => $search,
            'locationFilter' => $locationFilter,
            'locations'      => Project::whereNotNull('location')->where('location', '!=', '')->distinct()->orderBy('location')->pluck('location'),
        ]);
    }

    public function employees(Request $request): View
    {
        $this->authorize('reports.employees');

        $filters = [
            'employee_id' => $request->integer('employee_id') ?: null,
            'month'       => $request->string('month')->value() ?: now()->format('Y-m'),
        ];

        [$year, $month] = explode('-', $filters['month']);

        $employees = Employee::orderBy('name')->get(['id', 'name', 'designation', 'status', 'salary_type', 'salary_amount']);

        $attendanceRows = Attendance::with('employee:id,name')
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->when($filters['employee_id'], fn ($q, $eid) => $q->where('employee_id', $eid))
            ->get();

        $summary = $employees
            ->when($filters['employee_id'], fn ($c) => $c->where('id', $filters['employee_id']))
            ->map(function (Employee $emp) use ($attendanceRows): array {
                $rows = $attendanceRows->where('employee_id', $emp->id);
                $present = $rows->filter(fn ($r) => $r->morning_status === AttendanceStatus::Present)->count();
                $absent  = $rows->filter(fn ($r) => $r->morning_status === AttendanceStatus::Absent)->count();
                $half    = $rows->filter(fn ($r) => $r->morning_status === AttendanceStatus::HalfDay)->count();
                $leave   = $rows->filter(fn ($r) => $r->morning_status === AttendanceStatus::Leave)->count();

                return [
                    'employee'   => $emp,
                    'present'    => $present,
                    'absent'     => $absent,
                    'half_day'   => $half,
                    'leave'      => $leave,
                    'total_days' => $rows->count(),
                ];
            })
            ->values();

        $allEmployees = Employee::orderBy('name')->pluck('name', 'id');
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = now()->subMonths($i);
            $months[$m->format('Y-m')] = $m->format('M Y');
        }

        return view('reports.employees', [
            'summary'      => $summary,
            'filters'      => $filters,
            'allEmployees' => $allEmployees,
            'months'       => $months,
            'selectedMonth' => $filters['month'],
        ]);
    }

    public function employeePerformance(Request $request): View
    {
        $this->authorize('reports.employee_performance');

        $filters = [
            'employee_id' => $request->integer('employee_id') ?: null,
        ];

        $today = now()->startOfDay();

        $employees = Employee::orderBy('name')
            ->when($filters['employee_id'], fn ($q, $eid) => $q->where('id', $eid))
            ->get(['id', 'name', 'designation', 'status']);

        $employeeIds = $employees->pluck('id');

        $works = \App\Models\Work::whereHas('employees', fn ($q) => $q->whereIn('employees.id', $employeeIds))
            ->with(['employees:id'])
            ->get(['id', 'title', 'status', 'due_date', 'priority']);

        $summary = $employees->map(function (Employee $emp) use ($works, $today): array {
            $empWorks = $works->filter(fn ($w) => $w->employees->contains('id', $emp->id));

            $total      = $empWorks->count();
            $completed  = $empWorks->where('status', \App\Enums\WorkStatus::Completed->value)->count();
            $inProgress = $empWorks->where('status', \App\Enums\WorkStatus::InProgress->value)->count();
            $pending    = $empWorks->where('status', \App\Enums\WorkStatus::Pending->value)->count();
            $onHold     = $empWorks->where('status', \App\Enums\WorkStatus::OnHold->value)->count();
            $overdue    = $empWorks
                ->filter(fn ($w) => $w->due_date && $w->due_date < $today && !in_array($w->status, [\App\Enums\WorkStatus::Completed->value, \App\Enums\WorkStatus::Cancelled->value]))
                ->count();
            $dueToday   = $empWorks
                ->filter(fn ($w) => $w->due_date && $w->due_date->isSameDay($today) && !in_array($w->status, [\App\Enums\WorkStatus::Completed->value, \App\Enums\WorkStatus::Cancelled->value]))
                ->count();

            $completionRate = $total > 0 ? round(($completed / $total) * 100) : 0;

            return [
                'employee'        => $emp,
                'total'           => $total,
                'completed'       => $completed,
                'in_progress'     => $inProgress,
                'pending'         => $pending,
                'on_hold'         => $onHold,
                'overdue'         => $overdue,
                'due_today'       => $dueToday,
                'completion_rate' => $completionRate,
            ];
        })->values();

        $allEmployees = Employee::orderBy('name')->pluck('name', 'id');

        return view('reports.employee-performance', [
            'summary'      => $summary,
            'filters'      => $filters,
            'allEmployees' => $allEmployees,
        ]);
    }

    public function siteWorkers(Request $request): View
    {
        $this->authorize('reports.site_workers');

        $filters = [
            'project_id' => $request->integer('project_id') ?: null,
            'month'      => $request->string('month')->value() ?: now()->format('Y-m'),
        ];

        [$year, $month] = explode('-', $filters['month']);
        $firstDay = "{$year}-{$month}-01";
        $lastDay  = \Carbon\Carbon::parse($firstDay)->endOfMonth()->toDateString();

        $projects = Project::where('category', 'site')->orderBy('name')->pluck('name', 'id');

        $workers = SiteWorker::query()
            ->with('project:id,name')
            ->when($filters['project_id'], fn ($q, $pid) => $q->where('project_id', $pid))
            ->orderBy('name')
            ->get();

        $summary = $workers->map(function (SiteWorker $w) use ($firstDay, $lastDay): array {
            $attSummary = $w->attendanceSummary($firstDay, $lastDay);
            $paidTotal  = SiteWorkerPayment::where('site_worker_id', $w->id)
                ->where('status', 'paid')
                ->whereBetween('period_end', [$firstDay, $lastDay])
                ->sum('total_amount');
            $pendingTotal = SiteWorkerPayment::where('site_worker_id', $w->id)
                ->where('status', 'pending')
                ->whereBetween('period_end', [$firstDay, $lastDay])
                ->sum('total_amount');

            return [
                'worker'        => $w,
                'full'          => $attSummary['full'],
                'half'          => $attSummary['half'],
                'absent'        => $attSummary['absent'],
                'payable_days'  => $attSummary['payable_days'],
                'earned'        => $attSummary['total_amount'],
                'paid'          => (float) $paidTotal,
                'pending'       => (float) $pendingTotal,
            ];
        });

        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = now()->subMonths($i);
            $months[$m->format('Y-m')] = $m->format('M Y');
        }

        return view('reports.site-workers', [
            'summary'  => $summary,
            'filters'  => $filters,
            'projects' => $projects,
            'months'   => $months,
            'period'   => \Carbon\Carbon::parse($firstDay)->format('F Y'),
        ]);
    }

    public function workUpdates(Request $request): View
    {
        $this->authorize('reports.work_updates');

        $filters = [
            'search'      => $request->string('search')->trim()->value(),
            'employee_id' => $request->integer('employee_id') ?: null,
            'project_id'  => $request->integer('project_id') ?: null,
            'status'      => $request->string('status')->trim()->value() ?: null,
            'project_type' => in_array($request->string('project_type')->value(), ['site', 'office'], true) ? $request->string('project_type')->value() : null,
            'period'      => in_array($request->string('period')->value(), ['this_month', 'last_month', 'last_60_days', 'last_180_days', 'custom'], true)
                ? $request->string('period')->value()
                : 'all',
        ];

        $date = function (string $key) use ($request): ?string {
            $value = $request->string($key)->value();

            return \Carbon\Carbon::hasFormat($value, 'Y-m-d') ? $value : null;
        };

        [$filters['date_from'], $filters['date_to']] = match ($filters['period']) {
            'this_month'    => [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()],
            'last_month'    => [now()->subMonthNoOverflow()->startOfMonth()->toDateString(), now()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'last_60_days'  => [today()->subDays(59)->toDateString(), today()->toDateString()],
            'last_180_days' => [today()->subDays(179)->toDateString(), today()->toDateString()],
            'custom'        => [$date('date_from'), $date('date_to')],
            'all'           => [null, null],
        };

        $works = Work::query()
            ->with(['project:id,name,category,location,type_of_work', 'client:id,name', 'assignee:id,name', 'employees:id,name'])
            ->when($filters['search'] !== '', fn ($q) => $q->search($filters['search']))
            ->when($filters['project_id'], fn ($q, $pid) => $q->where('project_id', $pid))
            ->when($filters['status'], fn ($q, $s) => $q->where('status', $s))
            ->when($filters['date_from'], fn ($q, $from) => $q->whereDate('start_date', '>=', $from))
            ->when($filters['date_to'], fn ($q, $to) => $q->whereDate('start_date', '<=', $to))
            ->when($filters['project_type'], fn ($q, $type) => $q->whereHas('project', fn ($p) => $p->where('category', $type)))
            ->when($filters['employee_id'], function ($q, $eid) {
                $q->where(fn ($inner) =>
                    $inner->where('assigned_to', $eid)
                          ->orWhereHas('employees', fn ($e) => $e->where('employees.id', $eid))
                );
            })
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $allEmployees = Employee::orderBy('name')->pluck('name', 'id');
        $allProjects  = Project::query()
            ->when($filters['project_type'], fn ($q, $type) => $q->where('category', $type))
            ->orderBy('name')->pluck('name', 'id');

        return view('reports.work-updates', [
            'works'        => $works,
            'filters'      => $filters,
            'allEmployees' => $allEmployees,
            'allProjects'  => $allProjects,
            'statuses'     => \App\Enums\WorkStatus::options(),
            'companyName'  => auth()->user()->contractor?->company_name ?? '',
        ]);
    }

    public function reimbursements(Request $request): View
    {
        $this->authorize('reports.reimbursements');

        $filters = [
            'employee_id' => $request->integer('employee_id') ?: null,
            'status'      => $request->string('status')->value() ?: null,
        ];

        $expenses = Expense::query()
            ->with(['paidByEmployee:id,name', 'project:id,name', 'reimbursedInSalaryPayment:id,period_month,period_year'])
            ->whereNotNull('paid_by_employee_id')
            ->when($filters['employee_id'], fn ($q, $eid) => $q->where('paid_by_employee_id', $eid))
            ->when($filters['status'], fn ($q, $s) => $q->where('reimbursement_status', $s))
            ->orderByDesc('expense_date')
            ->get();

        $allEmployees = Employee::orderBy('name')->pluck('name', 'id');
        $statuses     = ReimbursementStatus::options();

        $grandTotal = $expenses->sum('amount');
        $paidTotal  = $expenses->where('reimbursement_status', ReimbursementStatus::Paid->value)->sum('amount');
        $pendingTotal = $expenses->whereIn('reimbursement_status', [
            ReimbursementStatus::Pending->value, ReimbursementStatus::Approved->value
        ])->sum('amount');

        return view('reports.reimbursements', [
            'expenses'     => $expenses,
            'filters'      => $filters,
            'allEmployees' => $allEmployees,
            'statuses'     => $statuses,
            'grandTotal'   => $grandTotal,
            'paidTotal'    => $paidTotal,
            'pendingTotal' => $pendingTotal,
        ]);
    }
}
