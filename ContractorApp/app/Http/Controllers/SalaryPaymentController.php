<?php

namespace App\Http\Controllers;

use App\Enums\ReimbursementStatus;
use App\Enums\SalaryPaymentStatus;
use App\Http\Requests\SalaryPaymentRequest;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\SalaryPayment;
use App\Models\SalaryPaymentMethod;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SalaryPaymentController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', SalaryPayment::class);

        $linkedEmployee = $request->user()->linkedEmployee();

        // No month in the URL means this month; an empty one means "All Months".
        $month = $request->has('month') ? $request->string('month')->value() : now()->format('Y-m');

        $filters = [
            'search'      => $request->string('search')->trim()->value(),
            'employee_id' => $linkedEmployee ? $linkedEmployee->id : ($request->integer('employee_id') ?: null),
            'month'       => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : null,
        ];

        $baseQuery = SalaryPayment::with('employee')
            ->when($filters['employee_id'], fn (Builder $q, int $eid) => $q->where('employee_id', $eid))
            ->when($filters['month'], function (Builder $q, string $m): void {
                [$year, $month] = explode('-', $m);
                $q->where('period_year', $year)->where('period_month', $month);
            })
            ->when($filters['search'] !== '', fn (Builder $q) => $q->whereHas('employee', fn (Builder $e) => $e->where('name', 'like', '%'.$filters['search'].'%')));

        $totalPaid = (clone $baseQuery)->where('status', 'paid')->sum('amount');

        $payments = $baseQuery
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->orderByDesc('id')
            ->paginate($this->perPage())
            ->withQueryString();

        $employees = $linkedEmployee
            ? collect([$linkedEmployee->id => $linkedEmployee->name])
            : Employee::orderBy('name')->pluck('name', 'id');

        return view('salary-payments.index', [
            'payments'        => $payments,
            'filters'         => $filters,
            'totalPaid'       => $totalPaid,
            'employees'       => $employees,
            'isEmployeePortal' => $linkedEmployee !== null,
        ]);
    }

    public function bulk(Request $request): View
    {
        $this->authorize('create', SalaryPayment::class);

        $month = $request->integer('month') ?: now()->month;
        $year  = $request->integer('year') ?: now()->year;

        $employees = Employee::where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'designation', 'salary_type', 'salary_amount', 'salary_date', 'joining_date']);

        $existing = SalaryPayment::where('period_month', $month)
            ->where('period_year', $year)
            ->get()
            ->keyBy('employee_id');

        // Set when opened from the dashboard's "salary due today" alert: pre-select only those employees.
        $dueTodayIds = $request->boolean('due_today')
            ? $employees->where('salary_date', now()->day)->pluck('id')->diff($existing->keys())->values()->all()
            : null;

        // Build per-employee attendance + expense data
        $employeeData = [];
        foreach ($employees as $emp) {
            $cycleDay = $emp->salary_date ?? $emp->joining_date?->day ?? 1;
            [$periodStart, $periodEnd] = $this->getPeriodForMonth($cycleDay, $month, $year);

            $attendanceRows = Attendance::where('employee_id', $emp->id)
                ->whereBetween('date', [$periodStart, $periodEnd])
                ->get();

            $present   = $attendanceRows->filter(fn ($r) => $r->morning_status?->value === 'present')->count();
            $halfDay   = $attendanceRows->filter(fn ($r) => $r->morning_status?->value === 'half_day')->count();
            $absent    = $attendanceRows->filter(fn ($r) => $r->morning_status?->value === 'absent')->count();
            $leave     = $attendanceRows->filter(fn ($r) => $r->morning_status?->value === 'leave')->count();
            $totalDays = Carbon::parse($periodStart)->diffInDays(Carbon::parse($periodEnd)) + 1;

            // Suggested salary: payable = present(1) + half_day(0.5); leave/absent = 0
            $payableDays     = $present + ($halfDay * 0.5);
            $suggestedAmount = null;
            if ($emp->salary_amount > 0 && $totalDays > 0) {
                if ($emp->salary_type === 'daily') {
                    $suggestedAmount = round($payableDays * (float) $emp->salary_amount, 2);
                } else {
                    $suggestedAmount = round(($payableDays / $totalDays) * (float) $emp->salary_amount, 2);
                }
            }

            $pendingExpenses = Expense::where('paid_by_employee_id', $emp->id)
                ->whereIn('reimbursement_status', [ReimbursementStatus::Pending->value, ReimbursementStatus::Approved->value])
                ->whereNull('reimbursed_in_salary_payment_id')
                ->with('project:id,name')
                ->get();

            $employeeData[$emp->id] = [
                'periodStart'     => $periodStart,
                'periodEnd'       => $periodEnd,
                'present'         => $present,
                'halfDay'         => $halfDay,
                'absent'          => $absent,
                'leave'           => $leave,
                'totalDays'       => $totalDays,
                'suggestedAmount' => $suggestedAmount,
                'pendingExpenses' => $pendingExpenses,
                'expensesTotal'   => (float) $pendingExpenses->sum('amount'),
            ];
        }

        // Bank Transfer is the default, so it is always offered.
        $paymentMethods = SalaryPaymentMethod::orderBy('name')->pluck('name')->push('Bank Transfer')->unique()->sort()->values();
        $statuses       = SalaryPaymentStatus::options();
        $months         = array_combine(range(1, 12), ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']);

        return view('salary-payments.bulk', compact('employees', 'employeeData', 'existing', 'month', 'year', 'paymentMethods', 'statuses', 'months', 'dueTodayIds'));
    }

    /** Returns [periodStart, periodEnd] for the given month/year and employee cycle day. */
    private function getPeriodForMonth(int $cycleDay, int $month, int $year): array
    {
        if ($cycleDay === 1) {
            $start = Carbon::create($year, $month, 1);
            $end   = $start->copy()->endOfMonth();
        } else {
            // e.g. cycle day 15: period = 15th of prev month → 14th of this month
            $start = Carbon::create($year, $month, 1)->subMonthNoOverflow()->setDay($cycleDay);
            $end   = Carbon::create($year, $month, $cycleDay - 1);
        }
        return [$start->format('Y-m-d'), $end->format('Y-m-d')];
    }

    public function saveBulk(Request $request): RedirectResponse
    {
        $this->authorize('create', SalaryPayment::class);

        $validated = $request->validate([
            'month'                => ['required', 'integer', 'min:1', 'max:12'],
            'year'                 => ['required', 'integer', 'min:2000', 'max:2100'],
            'payment_date'         => ['required', 'date'],
            'payment_method'       => ['nullable', 'string', 'max:100'],
            'status'               => ['required', 'string'],
            'rows'                 => ['nullable', 'array'],
            'rows.*.include'       => ['nullable'],
            'rows.*.amount'        => ['nullable', 'numeric', 'min:0'],
            'rows.*.notes'         => ['nullable', 'string', 'max:500'],
            'rows.*.reimbursements' => ['nullable', 'numeric', 'min:0'],
            'rows.*.expense_ids'   => ['nullable', 'array'],
            'rows.*.expense_ids.*' => ['integer'],
        ]);

        $month  = $validated['month'];
        $year   = $validated['year'];
        $saved  = 0;
        $totalAmount = 0;

        DB::transaction(function () use ($validated, $month, $year, &$saved, &$totalAmount) {
            foreach ($validated['rows'] ?? [] as $employeeId => $data) {
                if (empty($data['include'])) {
                    continue;
                }

                $amount = (float) ($data['amount'] ?? 0);
                if ($amount <= 0) {
                    continue;
                }

                $payment = SalaryPayment::updateOrCreate(
                    ['employee_id' => (int) $employeeId, 'period_month' => $month, 'period_year' => $year],
                    [
                        'amount'         => $amount,
                        'reimbursements' => (float) ($data['reimbursements'] ?? 0),
                        'payment_date'   => $validated['payment_date'],
                        'payment_method' => $validated['payment_method'] ?: null,
                        'status'         => $validated['status'],
                        'notes'          => $data['notes'] ?: null,
                    ]
                );

                // Mark selected employee expenses as reimbursed
                $expenseIds = array_map('intval', $data['expense_ids'] ?? []);
                if (! empty($expenseIds)) {
                    Expense::whereIn('id', $expenseIds)
                        ->where('paid_by_employee_id', (int) $employeeId)
                        ->update([
                            'reimbursement_status'            => ReimbursementStatus::Paid->value,
                            'reimbursed_in_salary_payment_id' => $payment->id,
                        ]);
                }

                $saved++;
                $totalAmount += $amount;
            }
        });

        // Create / update a consolidated expense entry for this payroll run
        if ($saved > 0) {
            $monthNames = ['January','February','March','April','May','June','July','August','September','October','November','December'];
            $monthName  = $monthNames[$month - 1];
            $ref        = "PAYROLL-{$year}-{$month}";

            Expense::updateOrCreate(
                ['reference_number' => $ref],
                [
                    'heading'        => "Monthly Pay — {$monthName} {$year}",
                    'category'       => 'Salary & Wages',
                    'is_work_related'=> false,
                    'expense_date'   => $validated['payment_date'],
                    'amount'         => $totalAmount,
                    'payment_method' => $validated['payment_method'] ?: null,
                    'notes'          => "{$saved} employee(s) — {$monthName} {$year} payroll",
                    'project_id'     => null,
                ]
            );
        }

        if ($saved === 0) {
            return back()->with('toast', 'No payments saved. Select an employee with an amount above zero.');
        }

        // The list filters by month, so open the month that was just paid.
        return to_route('salary-payments.index', ['month' => sprintf('%d-%02d', $year, $month)])
            ->with('toast', "Saved {$saved} salary payment(s).");
    }

    public function calculate(Request $request): View
    {
        $this->authorize('create', SalaryPayment::class);

        $employeeId  = $request->integer('employee_id') ?: null;
        $periodStart = $request->string('period_start')->value() ?: null;
        $periodEnd   = $request->string('period_end')->value() ?: null;

        $employeeList = Employee::where('status', 'active')->orderBy('name')->get(['id', 'name', 'salary_date', 'joining_date']);
        $employees    = $employeeList->pluck('name', 'id');
        $joiningDays  = $employeeList->mapWithKeys(fn ($e) => [$e->id => $e->salary_date ?? $e->joining_date?->day]);
        $employee     = $employeeId ? Employee::find($employeeId) : null;

        $attendanceSummary  = null;
        $pendingExpenses    = collect();
        $suggestedAmount    = null;

        if ($employee && $periodStart && $periodEnd) {
            // Count attendance in period
            $attendanceRows = Attendance::where('employee_id', $employee->id)
                ->whereBetween('date', [$periodStart, $periodEnd])
                ->get();

            $present  = $attendanceRows->filter(fn ($r) => $r->morning_status?->value === 'present')->count();
            $halfDay  = $attendanceRows->filter(fn ($r) => $r->morning_status?->value === 'half_day')->count();
            $absent   = $attendanceRows->filter(fn ($r) => $r->morning_status?->value === 'absent')->count();
            $leave    = $attendanceRows->filter(fn ($r) => $r->morning_status?->value === 'leave')->count();
            $totalDays = \Carbon\Carbon::parse($periodStart)->diffInDays(\Carbon\Carbon::parse($periodEnd)) + 1;

            $attendanceSummary = compact('present', 'halfDay', 'absent', 'leave', 'totalDays');

            // Pending reimbursements (both Pending and Approved statuses)
            $pendingExpenses = Expense::where('paid_by_employee_id', $employee->id)
                ->whereIn('reimbursement_status', [ReimbursementStatus::Pending->value, ReimbursementStatus::Approved->value])
                ->whereNull('reimbursed_in_salary_payment_id')
                ->get();

            // Suggest salary: payable = present(1) + half_day(0.5); leave/absent = 0
            $payableDays = $present + ($halfDay * 0.5);
            if ($employee->salary_amount > 0 && $totalDays > 0) {
                if ($employee->salary_type === 'daily') {
                    $suggestedAmount = round($payableDays * (float) $employee->salary_amount, 2);
                } else {
                    $suggestedAmount = round(($payableDays / $totalDays) * (float) $employee->salary_amount, 2);
                }
            }
        }

        return view('salary-payments.calculate', [
            'employees'          => $employees,
            'joiningDays'        => $joiningDays,
            'employee'           => $employee,
            'periodStart'        => $periodStart,
            'periodEnd'          => $periodEnd,
            'attendanceSummary'  => $attendanceSummary,
            'pendingExpenses'    => $pendingExpenses,
            'suggestedAmount'    => $suggestedAmount,
            'paymentMethods'     => SalaryPaymentMethod::orderBy('name')->pluck('name')->push('Bank Transfer')->unique()->sort()->values(),
            'statuses'           => SalaryPaymentStatus::options(),
            'months'             => array_combine(range(1, 12), ['January','February','March','April','May','June','July','August','September','October','November','December']),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', SalaryPayment::class);

        return view('salary-payments.create', $this->formData(new SalaryPayment([
            'employee_id'  => $request->integer('employee_id') ?: null,
            'period_month' => now()->month,
            'period_year'  => now()->year,
            'payment_date' => today()->format('Y-m-d'),
            'status'       => SalaryPaymentStatus::Paid->value,
            'payment_method' => 'Bank Transfer',
        ])));
    }

    public function store(SalaryPaymentRequest $request): RedirectResponse
    {
        $this->authorize('create', SalaryPayment::class);

        $data = $request->validated();
        $expenseIds = $data['reimburse_expense_ids'] ?? [];
        unset($data['reimburse_expense_ids']);

        DB::transaction(function () use ($data, $expenseIds) {
            $payment = SalaryPayment::create($data);

            if (! empty($expenseIds)) {
                Expense::whereIn('id', $expenseIds)
                    ->where('paid_by_employee_id', $payment->employee_id)
                    ->update([
                        'reimbursement_status'           => ReimbursementStatus::Paid->value,
                        'reimbursed_in_salary_payment_id' => $payment->id,
                    ]);
            }
        });

        return to_route('salary-payments.index', ['month' => sprintf('%d-%02d', $data['period_year'], $data['period_month'])])
            ->with('toast', 'Salary payment recorded.');
    }

    public function edit(SalaryPayment $salaryPayment): View
    {
        $this->authorize('update', $salaryPayment);

        return view('salary-payments.edit', $this->formData($salaryPayment));
    }

    public function update(SalaryPaymentRequest $request, SalaryPayment $salaryPayment): RedirectResponse
    {
        $this->authorize('update', $salaryPayment);

        $salaryPayment->update($request->validated());

        return to_route('salary-payments.index')->with('toast', 'Salary payment updated.');
    }

    public function destroy(SalaryPayment $salaryPayment): RedirectResponse
    {
        $this->authorize('delete', $salaryPayment);

        DB::transaction(function () use ($salaryPayment): void {
            // Expenses reimbursed by this payment become payable again.
            Expense::where('reimbursed_in_salary_payment_id', $salaryPayment->id)->update([
                'reimbursement_status'            => ReimbursementStatus::Pending->value,
                'reimbursed_in_salary_payment_id' => null,
            ]);

            $salaryPayment->delete();

            // Keep the bulk payroll summary expense in step with the remaining payments.
            $summary = Expense::where('reference_number', "PAYROLL-{$salaryPayment->period_year}-{$salaryPayment->period_month}")->first();
            if ($summary) {
                $remaining = SalaryPayment::where('period_year', $salaryPayment->period_year)
                    ->where('period_month', $salaryPayment->period_month)
                    ->sum('amount');
                $remaining > 0 ? $summary->update(['amount' => $remaining, 'notes' => null]) : $summary->delete();
            }
        });

        return back()->with('toast', 'Salary payment revoked.');
    }

    /** @return array<string, mixed> */
    private function formData(SalaryPayment $payment): array
    {
        return [
            'payment'        => $payment,
            'employees'      => Employee::orderBy('name')->pluck('name', 'id'),
            'statuses'       => SalaryPaymentStatus::options(),
            'paymentMethods' => SalaryPaymentMethod::orderBy('name')->pluck('name')->push('Bank Transfer')->unique()->sort()->values(),
            'months'         => array_combine(range(1, 12), ['January','February','March','April','May','June','July','August','September','October','November','December']),
        ];
    }
}
