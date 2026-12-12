@extends('layouts.app')

@section('title', 'Calculate Salary')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1 small">
                <li class="breadcrumb-item"><a href="{{ route('salary-payments.index') }}">Salary Payments</a></li>
                <li class="breadcrumb-item active">Calculate</li>
            </ol>
        </nav>
        <h1 class="page-title mb-0">Calculate Salary</h1>
    </div>
</div>

{{-- Step 1: Select employee + period --}}
<form method="get" action="{{ route('salary-payments.calculate') }}" class="mb-4" id="calcFilterForm">
    <div class="card">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Employee <span class="text-danger">*</span></label>
                    <div class="cs-wrapper" id="calcEmpWrapper">
                        <div class="cs-trigger">
                            <span class="cs-value {{ $employee ? '' : 'cs-placeholder' }}">{{ $employee ? $employees[$employee->id] : 'Select employee…' }}</span>
                            <i class="bi bi-chevron-down cs-arrow"></i>
                        </div>
                        <div class="cs-panel">
                            <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search…"></div>
                            <div class="cs-list">
                                @foreach($employees as $id => $name)
                                    <div class="cs-item" data-value="{{ $id }}">{{ $name }}</div>
                                @endforeach
                            </div>
                        </div>
                        <input type="hidden" name="employee_id" id="calcEmpInput" value="{{ $employee?->id ?? '' }}">
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Period Start <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" name="period_start" id="calcPeriodStart" value="{{ $periodStart }}" />
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Period End <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" name="period_end" id="calcPeriodEnd" value="{{ $periodEnd }}" />
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-outline-secondary w-100">Load</button>
                </div>
            </div>
        </div>
    </div>
</form>

@if($employee && $periodStart && $periodEnd)
<form method="post" action="{{ route('salary-payments.store') }}">
    @csrf
    <input type="hidden" name="employee_id" value="{{ $employee->id }}" />
    <input type="hidden" name="period_start" value="{{ $periodStart }}" />
    <input type="hidden" name="period_end" value="{{ $periodEnd }}" />
    @php
        $ps = \Carbon\Carbon::parse($periodStart);
        $pe = \Carbon\Carbon::parse($periodEnd);
    @endphp
    <input type="hidden" name="period_month" value="{{ $ps->month }}" />
    <input type="hidden" name="period_year" value="{{ $ps->year }}" />

    <div class="row g-3">
        {{-- Left: attendance + reimbursements --}}
        <div class="col-lg-6">
            {{-- Attendance card --}}
            <div class="card mb-3">
                <div class="card-header fw-semibold">
                    <i class="bi bi-calendar-check me-2"></i>Attendance Summary
                    <span class="text-muted fw-normal small ms-2">{{ $ps->format('d M') }} – {{ $pe->format('d M Y') }}</span>
                </div>
                <div class="card-body">
                    @if($attendanceSummary)
                    <div class="row g-3 text-center mb-3">
                        <div class="col-3">
                            <div class="fw-bold fs-4 text-success">{{ $attendanceSummary['present'] }}</div>
                            <div class="text-muted small">Present</div>
                        </div>
                        <div class="col-3">
                            <div class="fw-bold fs-4 text-warning">{{ $attendanceSummary['halfDay'] }}</div>
                            <div class="text-muted small">Half Day</div>
                        </div>
                        <div class="col-3">
                            <div class="fw-bold fs-4 text-danger">{{ $attendanceSummary['absent'] }}</div>
                            <div class="text-muted small">Absent</div>
                        </div>
                        <div class="col-3">
                            <div class="fw-bold fs-4 text-info">{{ $attendanceSummary['leave'] }}</div>
                            <div class="text-muted small">Leave</div>
                        </div>
                    </div>
                    @php
                        $payableDaysCalc = $attendanceSummary['present'] + $attendanceSummary['halfDay'] * 0.5;
                    @endphp
                    <div class="text-muted small mt-2">
                        <strong>{{ number_format($payableDaysCalc, 1) }}</strong> payable days
                        out of {{ $attendanceSummary['totalDays'] }} calendar days.
                        Salary type: <strong>{{ $employee->salary_type ?? 'N/A' }}</strong>
                        @if($employee->salary_amount)
                            · ₹{{ number_format($employee->salary_amount, 2) }}/{{ $employee->salary_type === 'daily' ? 'day' : 'month' }}
                        @endif
                        @if($suggestedAmount !== null && $employee->salary_type !== 'daily')
                            → <strong class="text-dark">₹{{ number_format($suggestedAmount, 2) }}</strong> suggested
                        @endif
                    </div>
                    @else
                        <p class="text-muted mb-0">No attendance records for this period.</p>
                    @endif
                </div>
            </div>

            {{-- Pending reimbursements --}}
            @if($pendingExpenses->isNotEmpty())
            <div class="card mb-3">
                <div class="card-header fw-semibold">
                    <i class="bi bi-wallet2 me-2"></i>Employee Expenses to Reimburse
                    <span class="badge bg-warning text-dark ms-2">{{ $pendingExpenses->count() }}</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="width:36px">
                                    <input type="checkbox" class="form-check-input" id="reimburseAll" checked />
                                </th>
                                <th>Expense</th>
                                <th class="text-end">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($pendingExpenses as $expense)
                            <tr>
                                <td>
                                    <input type="checkbox" class="form-check-input reimburse-check"
                                        name="reimburse_expense_ids[]"
                                        value="{{ $expense->id }}"
                                        checked
                                        data-amount="{{ $expense->amount }}" />
                                </td>
                                <td>
                                    <span class="fw-semibold">{{ $expense->heading }}</span>
                                    <div class="text-muted small">
                                        {{ $expense->expense_date?->format('d M Y') }}
                                        {{ $expense->project ? ' · '.$expense->project->name : '' }}
                                        @if($expense->reimbursement_status?->value === 'pending')
                                            <span class="badge badge-soft-warning ms-1">Pending</span>
                                        @else
                                            <span class="badge badge-soft-success ms-1">Approved</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-end">₹{{ number_format($expense->amount, 2) }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="2" class="text-end fw-semibold">Selected Total:</td>
                                <td class="text-end fw-bold" id="reimburseTotal">₹{{ number_format($pendingExpenses->sum('amount'), 2) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            @endif
        </div>

        {{-- Right: payment form --}}
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header fw-semibold">
                    <i class="bi bi-cash-coin me-2"></i>Payment Details — {{ $employee->name }}
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold">Base Salary (₹)</label>
                            <input type="number" step="0.01" min="0" class="form-control" name="base_amount" id="baseAmount"
                                value="{{ old('base_amount', $suggestedAmount ?? $employee->salary_amount ?? '') }}" />
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold">Deductions (₹)</label>
                            <input type="number" step="0.01" min="0" class="form-control" name="deductions" id="deductions" value="{{ old('deductions', 0) }}" />
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold">Reimbursements (₹)</label>
                            <input type="number" step="0.01" min="0" class="form-control" name="reimbursements" id="reimbursements"
                                value="{{ old('reimbursements', $pendingExpenses->sum('amount')) }}" />
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold">Total Amount (₹) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0" class="form-control fw-bold" name="amount" id="totalAmount"
                                value="{{ old('amount', round(($suggestedAmount ?? $employee->salary_amount ?? 0) + $pendingExpenses->sum('amount'), 2)) }}" required />
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold">Payment Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" name="payment_date" value="{{ old('payment_date', today()->format('Y-m-d')) }}" required />
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold">Status <span class="text-danger">*</span></label>
                            <div class="cs-wrapper" id="calcStatusWrapper">
                                <div class="cs-trigger">
                                    <span class="cs-value">Paid</span>
                                    <i class="bi bi-chevron-down cs-arrow"></i>
                                </div>
                                <div class="cs-panel">
                                    <div class="cs-list">
                                        @foreach($statuses as $val => $label)
                                            <div class="cs-item" data-value="{{ $val }}">{{ $label }}</div>
                                        @endforeach
                                    </div>
                                </div>
                                <input type="hidden" name="status" id="calcStatusInput" value="{{ old('status', 'paid') }}">
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Payment Method</label>
                            <div class="cs-wrapper" id="calcPmWrapper">
                                <div class="cs-trigger">
                                    <span class="cs-value cs-placeholder">Select…</span>
                                    <i class="bi bi-chevron-down cs-arrow"></i>
                                </div>
                                <div class="cs-panel">
                                    <div class="cs-list">
                                        @foreach($paymentMethods as $pm)
                                            <div class="cs-item" data-value="{{ $pm }}">{{ $pm }}</div>
                                        @endforeach
                                    </div>
                                </div>
                                <input type="hidden" name="payment_method" id="calcPmInput" value="{{ old('payment_method') }}">
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Calculation Notes</label>
                            <textarea class="form-control form-control-sm" name="calculation_notes" rows="2" maxlength="5000" placeholder="e.g. {{ $attendanceSummary ? $attendanceSummary['present'].' days present, '.$attendanceSummary['halfDay'].' half days' : '' }}">{{ old('calculation_notes') }}</textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Notes</label>
                            <textarea class="form-control form-control-sm" name="notes" rows="2" maxlength="5000">{{ old('notes') }}</textarea>
                        </div>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-end gap-2">
                    <a href="{{ route('salary-payments.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check me-1"></i>Record Payment</button>
                </div>
            </div>
        </div>
    </div>
</form>
@endif

@push('scripts')
<script>
(function () {
    var joiningDays = @json($joiningDays);

    function fmtDate(d) {
        return d.getFullYear() + '-' + String(d.getMonth()+1).padStart(2,'0') + '-' + String(d.getDate()).padStart(2,'0');
    }

    function suggestPeriod(cycleDay) {
        if (!cycleDay) return null;
        var today = new Date(); today.setHours(0,0,0,0);
        var y = today.getFullYear(), m = today.getMonth(), d = today.getDate();

        var startM, startY, endM, endY, endD;

        if (cycleDay === 1) {
            // Calendar month: last complete month
            startM = m - 1; startY = y;
            if (startM < 0) { startM = 11; startY--; }
            var start = new Date(startY, startM, 1);
            var end   = new Date(startY, startM + 1, 0); // last day of startM
            return { start: fmtDate(start), end: fmtDate(end) };
        }

        // Any other cycle day: periods are cycleDay of M to (cycleDay-1) of M+1
        // Find the most recently completed period
        // Candidate: started (cycleDay) of last month, ended (cycleDay-1) of this month
        var candidateEnd = new Date(y, m, cycleDay - 1);
        if (candidateEnd < today) {
            // This period has ended → use it
            var sM = m - 1, sY = y;
            if (sM < 0) { sM = 11; sY--; }
            return { start: fmtDate(new Date(sY, sM, cycleDay)), end: fmtDate(candidateEnd) };
        } else {
            // Not ended yet → go back one more
            var eM = m - 1, eY = y;
            if (eM < 0) { eM = 11; eY--; }
            var prevEnd = new Date(eY, eM, cycleDay - 1);
            var sM = eM - 1, sY = eY;
            if (sM < 0) { sM = 11; sY--; }
            return { start: fmtDate(new Date(sY, sM, cycleDay)), end: fmtDate(prevEnd) };
        }
    }

    // Employee CS
    var empCs = new CustomSelect('calcEmpWrapper');
    var empIn = document.getElementById('calcEmpInput');
    var filterForm = document.getElementById('calcFilterForm');
    if (empIn) {
        var origE = empCs._select.bind(empCs);
        empCs._select = function(v, l) {
            origE(v, l); empIn.value = v;
            // Auto-fill period dates from joining day and submit
            var cDay = joiningDays[v];
            if (cDay) {
                var period = suggestPeriod(cDay);
                if (period) {
                    var psEl = document.getElementById('calcPeriodStart');
                    var peEl = document.getElementById('calcPeriodEnd');
                    if (psEl && !psEl.value) psEl.value = period.start;
                    if (peEl && !peEl.value) peEl.value = period.end;
                }
            }
            if (filterForm) setTimeout(function() { filterForm.submit(); }, 50);
        };
    }

    @if($employee && $periodStart && $periodEnd)
    // Status CS
    var statusCs = new CustomSelect('calcStatusWrapper');
    var statusIn = document.getElementById('calcStatusInput');
    var origS = statusCs._select.bind(statusCs);
    statusCs._select = function(v, l) { origS(v, l); statusIn.value = v; };
    statusCs._select('paid', 'Paid');

    // Payment method CS
    var pmCs = new CustomSelect('calcPmWrapper');
    var pmIn = document.getElementById('calcPmInput');
    var origP = pmCs._select.bind(pmCs);
    pmCs._select = function(v, l) { origP(v, l); pmIn.value = v; };
    pmCs._select(pmIn.value || 'Bank Transfer', pmIn.value || 'Bank Transfer');

    // Auto-calculate total
    var baseEl    = document.getElementById('baseAmount');
    var deductEl  = document.getElementById('deductions');
    var reimburseEl = document.getElementById('reimbursements');
    var totalEl   = document.getElementById('totalAmount');
    var reimburseChecks = document.querySelectorAll('.reimburse-check');
    var reimburseAll = document.getElementById('reimburseAll');

    function calcReimbursements() {
        var total = 0;
        reimburseChecks.forEach(function(c) {
            if (c.checked) total += parseFloat(c.dataset.amount || 0);
        });
        return total;
    }

    function recalcTotal() {
        var base = parseFloat(baseEl?.value || 0);
        var deduct = parseFloat(deductEl?.value || 0);
        var reimb = parseFloat(reimburseEl?.value || 0);
        if (totalEl) totalEl.value = Math.max(0, base - deduct + reimb).toFixed(2);
        if (document.getElementById('reimburseTotal')) {
            document.getElementById('reimburseTotal').textContent = '₹' + calcReimbursements().toFixed(2);
        }
    }

    [baseEl, deductEl, reimburseEl].forEach(function(el) {
        if (el) el.addEventListener('input', recalcTotal);
    });
    // Adjust by the ticked expense only, so a typed amount is kept.
    function applyExpense(c) {
        var change = (c.checked ? 1 : -1) * parseFloat(c.dataset.amount || 0);
        reimburseEl.value = Math.max(0, parseFloat(reimburseEl.value || 0) + change).toFixed(2);
    }
    reimburseChecks.forEach(function(c) {
        c.addEventListener('change', function () { applyExpense(c); recalcTotal(); });
    });
    if (reimburseAll) {
        reimburseAll.addEventListener('change', function() {
            reimburseChecks.forEach(function(c) {
                if (c.checked === reimburseAll.checked) return;
                c.checked = reimburseAll.checked;
                applyExpense(c);
            });
            recalcTotal();
        });
    }
    @endif
})();
</script>
@endpush
@endsection
