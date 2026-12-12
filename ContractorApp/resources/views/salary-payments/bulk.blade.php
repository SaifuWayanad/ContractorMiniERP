@extends('layouts.app')

@section('title', 'Process Payroll — '.$months[$month].' '.$year)

@section('content')
<x-page-header title="Process Payroll" :subtitle="$months[$month].' '.$year" :back="route('salary-payments.index')">
    <x-slot:actions>
        <a href="{{ route('salary-payments.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-clock-history me-1"></i>History</a>
    </x-slot:actions>
</x-page-header>

{{-- Period picker --}}
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" action="{{ route('salary-payments.bulk') }}" class="d-flex align-items-center gap-2 flex-wrap">
            <label class="text-muted small mb-0">Period:</label>
            <select name="month" class="form-select form-select-sm" style="max-width:130px" onchange="this.form.submit()">
                @foreach($months as $num => $name)
                    <option value="{{ $num }}" @selected($num == $month)>{{ $name }}</option>
                @endforeach
            </select>
            <input type="number" name="year" class="form-control form-control-sm" value="{{ $year }}" min="2000" max="2100" style="max-width:85px" onchange="this.form.submit()" />
        </form>
    </div>
</div>

@if($employees->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-people" title="No active employees" message="Add employees first to process payroll." />
    </div>
@else
<form method="post" action="{{ route('salary-payments.bulk.save') }}" id="payrollForm">
    @csrf
    <input type="hidden" name="month" value="{{ $month }}" />
    <input type="hidden" name="year" value="{{ $year }}" />

    {{-- Global payment settings --}}
    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold mb-1">Payment Date <span class="text-danger">*</span></label>
                    <input type="date" name="payment_date" class="form-control form-control-sm" value="{{ today()->format('Y-m-d') }}" required />
                </div>

                <div class="col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold mb-1">Payment Method</label>
                    <div class="cs-wrapper cs-sm" id="bulkPmWrapper">
                        <div class="cs-trigger">
                            <span class="cs-value">Bank Transfer</span>
                            <i class="bi bi-chevron-down cs-arrow"></i>
                        </div>
                        <div class="cs-panel">
                            <div class="cs-list" id="bulkPmCsList">
                                <div class="cs-item" data-value="">— None —</div>
                                @foreach($paymentMethods as $pm)
                                    <div class="cs-item" data-value="{{ $pm }}">{{ $pm }}</div>
                                @endforeach
                            </div>
                            <div class="cs-footer">
                                <button type="button" class="cs-add-btn" id="bulkPmAddBtn">
                                    <i class="bi bi-plus-circle"></i> Add new method
                                </button>
                            </div>
                        </div>
                        <input type="hidden" name="payment_method" id="bulkPmInput" value="Bank Transfer">
                    </div>
                </div>

                <div class="col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold mb-1">Status <span class="text-danger">*</span></label>
                    <div class="cs-wrapper cs-sm" id="bulkStatusWrapper">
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
                        <input type="hidden" name="status" id="bulkStatusInput" value="paid">
                    </div>
                </div>

                <div class="col-sm-6 col-md-3 d-flex align-items-end gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="checkAll">Select All</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="uncheckAll">Deselect All</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Employee accordion --}}
    <div class="accordion mb-3" id="payrollAccordion">
        @foreach($employees as $emp)
        @php
            $d           = $employeeData[$emp->id];
            $existingPay = $existing[$emp->id] ?? null;
            $isPaid      = $existingPay?->status === \App\Enums\SalaryPaymentStatus::Paid;
            if ($isPaid) {
                // Already paid: show what was paid; newer expenses are not part of it.
                $d['suggestedAmount'] = (float) $existingPay->amount - (float) $existingPay->reimbursements;
                $d['expensesTotal']   = 0;
                $d['pendingExpenses'] = collect();
            }
            $defaultAmt  = $existingPay ? (float)$existingPay->amount : ($d['suggestedAmount'] ?? (float)$emp->salary_amount ?? 0);
            $autoCheck   = $dueTodayIds === null
                ? $existingPay !== null || $defaultAmt > 0
                : in_array($emp->id, $dueTodayIds, true);
            $ps          = \Carbon\Carbon::parse($d['periodStart']);
            $pe          = \Carbon\Carbon::parse($d['periodEnd']);
        @endphp
        <div class="accordion-item">
            <h2 class="accordion-header d-flex align-items-center" id="hdr-{{ $emp->id }}">
                <button class="accordion-button collapsed py-2" type="button"
                        data-bs-toggle="collapse" data-bs-target="#row-{{ $emp->id }}"
                        aria-expanded="false" aria-controls="row-{{ $emp->id }}">
                    <div class="d-flex align-items-center w-100 me-2 gap-3">
                        {{-- Checkbox --}}
                        @if($isPaid)
                        <i class="bi bi-check-circle-fill text-success flex-shrink-0"></i>
                        @else
                        <input type="checkbox"
                               name="rows[{{ $emp->id }}][include]"
                               value="1"
                               class="form-check-input row-check flex-shrink-0"
                               @checked($autoCheck)
                               onclick="event.stopPropagation()" />
                        @endif

                        {{-- Name + designation --}}
                        <div class="flex-grow-1 min-w-0">
                            <span class="fw-semibold">{{ $emp->name }}</span>
                            @if($emp->designation)
                                <span class="text-muted small ms-2">{{ $emp->designation }}</span>
                            @endif
                            <span class="badge badge-soft-secondary ms-2" style="font-size:.68rem">{{ $emp->salary_type ?? 'monthly' }}</span>
                        </div>

                        {{-- Period label --}}
                        <div class="text-muted small d-none d-md-block flex-shrink-0">
                            {{ $ps->format('d M') }}–{{ $pe->format('d M Y') }}
                        </div>

                        {{-- Attendance quick stats --}}
                        <div class="d-flex gap-2 flex-shrink-0 d-none d-sm-flex">
                            <span class="badge badge-soft-success" title="Present">{{ $d['present'] }}P</span>
                            @if($d['halfDay'] > 0)<span class="badge badge-soft-warning" title="Half Day">{{ $d['halfDay'] }}H</span>@endif
                            @if($d['absent'] > 0)<span class="badge badge-soft-danger" title="Absent">{{ $d['absent'] }}A</span>@endif
                        </div>

                        {{-- Amount summary --}}
                        <div class="text-end flex-shrink-0 me-2" style="min-width:100px">
                            <div class="fw-semibold text-dark" id="summary-{{ $emp->id }}">
                                ₹{{ number_format($defaultAmt + $d['expensesTotal'], 2) }}
                            </div>
                            @if($d['expensesTotal'] > 0)
                            <div class="text-muted" style="font-size:.72rem">incl. ₹{{ number_format($d['expensesTotal'], 2) }} exp.</div>
                            @endif
                            @if($isPaid)
                            <span class="badge badge-soft-success">Payment Completed</span>
                            @elseif($existingPay)
                            <span class="badge badge-soft-warning">Payment Pending</span>
                            @endif
                        </div>
                    </div>
                </button>
                @if($isPaid)
                    @can('delete', $existingPay)
                        <button type="submit" form="revoke-{{ $existingPay->id }}" class="btn btn-outline-danger btn-sm mx-2 flex-shrink-0">
                            <i class="bi bi-arrow-counterclockwise me-1"></i>Revoke
                        </button>
                    @endcan
                @endif
            </h2>

            <div id="row-{{ $emp->id }}" class="accordion-collapse collapse"
                 aria-labelledby="hdr-{{ $emp->id }}" data-bs-parent="">
                <div class="accordion-body pt-2 pb-3">
                    <fieldset @disabled($isPaid)>
                    <div class="row g-3">

                        {{-- Left: Attendance + Expenses --}}
                        <div class="col-lg-7">

                            {{-- Attendance card --}}
                            <div class="card mb-2 border-0 bg-light">
                                <div class="card-body py-2 px-3">
                                    <div class="small fw-semibold text-muted mb-2">
                                        <i class="bi bi-calendar-check me-1"></i>Attendance
                                        <span class="fw-normal ms-1">{{ $ps->format('d M') }} – {{ $pe->format('d M Y') }}
                                            ({{ $d['totalDays'] }} days)</span>
                                    </div>
                                    <div class="d-flex gap-3 flex-wrap">
                                        <div class="text-center">
                                            <div class="fw-bold text-success fs-5">{{ $d['present'] }}</div>
                                            <div class="text-muted" style="font-size:.75rem">Present</div>
                                        </div>
                                        <div class="text-center">
                                            <div class="fw-bold text-warning fs-5">{{ $d['halfDay'] }}</div>
                                            <div class="text-muted" style="font-size:.75rem">Half Day</div>
                                        </div>
                                        <div class="text-center">
                                            <div class="fw-bold text-danger fs-5">{{ $d['absent'] }}</div>
                                            <div class="text-muted" style="font-size:.75rem">Absent</div>
                                        </div>
                                        <div class="text-center">
                                            <div class="fw-bold text-info fs-5">{{ $d['leave'] }}</div>
                                            <div class="text-muted" style="font-size:.75rem">Leave</div>
                                        </div>
                                        <div class="ms-auto text-end">
                                            <div class="text-muted" style="font-size:.75rem">Base rate</div>
                                            <div class="small fw-semibold">₹{{ number_format((float)$emp->salary_amount, 2) }}
                                                <span class="text-muted fw-normal">/{{ $emp->salary_type === 'daily' ? 'day' : 'month' }}</span>
                                            </div>
                                            @php
                                                $payable = $d['present'] + $d['halfDay'] * 0.5;
                                                $deduction = (float)$emp->salary_amount - ($d['suggestedAmount'] ?? (float)$emp->salary_amount);
                                            @endphp
                                            @if($deduction > 0)
                                            <div class="text-danger" style="font-size:.72rem">
                                                −₹{{ number_format($deduction, 2) }}
                                                ({{ number_format($payable, 1) }}/{{ $d['totalDays'] }} days)
                                            </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- Employee expenses --}}
                            @if($d['pendingExpenses']->isNotEmpty())
                            <div class="card mb-0 border-0 bg-light">
                                <div class="card-body py-2 px-3">
                                    <div class="small fw-semibold text-muted mb-2">
                                        <i class="bi bi-wallet2 me-1"></i>Employee Expenses to Reimburse
                                        <span class="badge bg-warning text-dark ms-1">{{ $d['pendingExpenses']->count() }}</span>
                                    </div>
                                    @foreach($d['pendingExpenses'] as $expense)
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <input type="checkbox"
                                               class="form-check-input exp-check"
                                               name="rows[{{ $emp->id }}][expense_ids][]"
                                               value="{{ $expense->id }}"
                                               data-amount="{{ $expense->amount }}"
                                               data-emp="{{ $emp->id }}"
                                               checked />
                                        <div class="flex-grow-1 min-w-0">
                                            <span class="small fw-semibold">{{ $expense->heading }}</span>
                                            <span class="text-muted small ms-1">
                                                {{ $expense->expense_date?->format('d M Y') }}
                                                @if($expense->project) · {{ $expense->project->name }}@endif
                                            </span>
                                        </div>
                                        <span class="small fw-semibold text-nowrap">₹{{ number_format((float)$expense->amount, 2) }}</span>
                                    </div>
                                    @endforeach
                                    <div class="d-flex justify-content-end mt-1">
                                        <span class="small text-muted me-2">Expenses total:</span>
                                        <span class="small fw-bold" id="expTotal-{{ $emp->id }}">₹{{ number_format($d['expensesTotal'], 2) }}</span>
                                    </div>
                                </div>
                            </div>
                            @endif
                        </div>

                        {{-- Right: Payment inputs --}}
                        <div class="col-lg-5">
                            <div class="card border-0 bg-light h-100">
                                <div class="card-body py-2 px-3">
                                    <div class="small fw-semibold text-muted mb-2"><i class="bi bi-cash-coin me-1"></i>Payment</div>
                                    <div class="row g-2">
                                        <div class="col-6">
                                            <label class="form-label form-label-sm fw-semibold mb-1">Base Salary (₹)</label>
                                            <input type="number" step="0.01" min="0"
                                                   class="form-control form-control-sm base-amt"
                                                   data-emp="{{ $emp->id }}"
                                                   value="{{ $d['suggestedAmount'] ?? (float)$emp->salary_amount }}"
                                                   placeholder="0.00" />
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label form-label-sm fw-semibold mb-1">Reimbursements (₹)</label>
                                            <input type="number" step="0.01" min="0"
                                                   class="form-control form-control-sm reimb-amt"
                                                   id="reimb-{{ $emp->id }}"
                                                   name="rows[{{ $emp->id }}][reimbursements]"
                                                   data-emp="{{ $emp->id }}"
                                                   value="{{ (float) $existingPay?->reimbursements + $d['expensesTotal'] }}"
                                                   placeholder="0.00" />
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label form-label-sm fw-semibold mb-1">Total Amount (₹) <span class="text-danger">*</span></label>
                                            <input type="number" step="0.01" min="0"
                                                   class="form-control form-control-sm fw-bold total-amt"
                                                   name="rows[{{ $emp->id }}][amount]"
                                                   id="total-{{ $emp->id }}"
                                                   value="{{ number_format($defaultAmt + $d['expensesTotal'], 2, '.', '') }}"
                                                   placeholder="0.00" />
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label form-label-sm fw-semibold mb-1">Notes</label>
                                            <input type="text"
                                                   name="rows[{{ $emp->id }}][notes]"
                                                   class="form-control form-control-sm"
                                                   value="{{ $existingPay?->notes ?? '' }}"
                                                   placeholder="e.g. {{ $d['present'] }}P {{ $d['halfDay'] }}H {{ $d['absent'] }}A…"
                                                   maxlength="500" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>{{-- /row --}}
                    </fieldset>
                </div>{{-- /accordion-body --}}
            </div>{{-- /collapse --}}
        </div>{{-- /accordion-item --}}
        @endforeach
    </div>{{-- /accordion --}}

    <div class="d-flex justify-content-between align-items-center">
        <a href="{{ route('salary-payments.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
        <button type="submit" class="btn btn-primary d-none" id="bulkSaveBtn"><i class="bi bi-check-lg me-1"></i>Save Payments</button>
    </div>
</form>

{{-- Outside the payroll form, because forms cannot be nested. --}}
@foreach($existing as $payment)
    @can('delete', $payment)
        <form method="post" id="revoke-{{ $payment->id }}" action="{{ route('salary-payments.destroy', $payment) }}"
              data-confirm="This removes the salary payment so it can be processed again. Reimbursed expenses go back to pending."
              data-confirm-title="Revoke payment?" data-confirm-button="Revoke" data-confirm-variant="danger">
            @csrf
            @method('DELETE')
        </form>
    @endcan
@endforeach
@endif

{{-- Add Payment Method modal --}}
<div class="modal fade" id="bulkAddPmModal" tabindex="-1" aria-labelledby="bulkAddPmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="bulkAddPmModalLabel"><i class="bi bi-credit-card me-2"></i>New Payment Method</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label for="bulkPmModalName" class="form-label">Name <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="bulkPmModalName" maxlength="100" autocomplete="off" placeholder="e.g. NEFT, Wallet…" />
                <div class="invalid-feedback" id="bulkPmModalError"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" id="bulkPmModalSave">Create &amp; Select</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    var csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    // Save is only offered while an unpaid employee is selected.
    var saveBtn = document.getElementById('bulkSaveBtn');
    function toggleSave() {
        saveBtn?.classList.toggle('d-none', !document.querySelector('.row-check:checked'));
    }
    document.querySelectorAll('.row-check').forEach(function (cb) { cb.addEventListener('change', toggleSave); });
    ['checkAll', 'uncheckAll'].forEach(function (id) {
        document.getElementById(id)?.addEventListener('click', function () { setTimeout(toggleSave); });
    });
    toggleSave();

    // ── Select / deselect all ──
    document.getElementById('checkAll')?.addEventListener('click', function () {
        document.querySelectorAll('.row-check').forEach(function (cb) { cb.checked = true; });
    });
    document.getElementById('uncheckAll')?.addEventListener('click', function () {
        document.querySelectorAll('.row-check').forEach(function (cb) { cb.checked = false; });
    });

    // ── Expense checkbox → update reimbursements + total ──
    document.querySelectorAll('.exp-check').forEach(function (cb) {
        cb.addEventListener('change', function () {
            var empId = cb.dataset.emp;
            var reimbEl = document.getElementById('reimb-' + empId);
            // Adjust by this expense only, so a typed amount is kept.
            var change = (cb.checked ? 1 : -1) * parseFloat(cb.dataset.amount || 0);
            reimbEl.value = Math.max(0, parseFloat(reimbEl.value || 0) + change).toFixed(2);
            recalcEmployee(empId);
        });
    });

    function recalcEmployee(empId) {
        var expChecks = document.querySelectorAll('.exp-check[data-emp="' + empId + '"]');
        var expTotal  = 0;
        expChecks.forEach(function (c) { if (c.checked) expTotal += parseFloat(c.dataset.amount || 0); });

        var reimbEl  = document.getElementById('reimb-' + empId);
        var totalEl  = document.getElementById('total-' + empId);
        var summaryEl = document.getElementById('summary-' + empId);
        var baseEl   = document.querySelector('.base-amt[data-emp="' + empId + '"]');


        var base = parseFloat(baseEl?.value || 0);
        var net  = base + parseFloat(reimbEl?.value || 0);
        if (totalEl)   totalEl.value = net.toFixed(2);
        if (summaryEl) summaryEl.textContent = '₹' + net.toLocaleString('en-IN', {minimumFractionDigits:2, maximumFractionDigits:2});

        var expTotalEl = document.getElementById('expTotal-' + empId);
        if (expTotalEl) expTotalEl.textContent = '₹' + expTotal.toFixed(2);
    }

    // ── Base salary or reimbursement change → update total ──
    document.querySelectorAll('.base-amt, .reimb-amt').forEach(function (input) {
        input.addEventListener('input', function () {
            recalcEmployee(input.dataset.emp);
        });
    });

    // ── Payment Method CS ──
    var pmCs    = new CustomSelect('bulkPmWrapper');
    var pmInput = document.getElementById('bulkPmInput');
    var origPm  = pmCs._select.bind(pmCs);
    pmCs._select = function(v, l) { origPm(v, l); pmInput.value = v; };

    var pmModal     = bootstrap.Modal.getOrCreateInstance(document.getElementById('bulkAddPmModal'));
    var pmModalName  = document.getElementById('bulkPmModalName');
    var pmModalError = document.getElementById('bulkPmModalError');
    var pmModalSave  = document.getElementById('bulkPmModalSave');

    document.getElementById('bulkPmAddBtn').addEventListener('click', function (e) {
        e.stopPropagation(); pmCs._close(); pmModal.show();
        setTimeout(function () { pmModalName.focus(); }, 300);
    });
    document.getElementById('bulkAddPmModal').addEventListener('hidden.bs.modal', function () {
        pmModalName.value = ''; pmModalName.classList.remove('is-invalid'); pmModalError.textContent = '';
    });
    pmModalSave.addEventListener('click', async function () {
        pmModalName.classList.remove('is-invalid'); pmModalError.textContent = '';
        var name = pmModalName.value.trim();
        if (!name) { pmModalName.classList.add('is-invalid'); pmModalError.textContent = 'Name is required.'; return; }
        pmModalSave.disabled = true;
        try {
            var res  = await fetch('{{ route('salary-payment-methods.quick', [], false) }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: JSON.stringify({ name: name }),
            });
            var data = await res.json();
            if (!res.ok) { var msg = data.errors ? Object.values(data.errors).flat().join(' ') : 'Error.'; pmModalName.classList.add('is-invalid'); pmModalError.textContent = msg; return; }
            var noData = document.querySelector('#bulkPmCsList .no-data'); if (noData) noData.remove();
            pmCs.addOption(data.name, data.name, true);
            pmInput.value = data.name;
            pmModal.hide();
        } catch (err) { pmModalName.classList.add('is-invalid'); pmModalError.textContent = 'Something went wrong.'; }
        finally { pmModalSave.disabled = false; }
    });

    // ── Status CS ──
    var statusCs    = new CustomSelect('bulkStatusWrapper');
    var statusInput = document.getElementById('bulkStatusInput');
    var origSt = statusCs._select.bind(statusCs);
    statusCs._select = function(v, l) { origSt(v, l); statusInput.value = v; };
    statusCs._select('paid', 'Paid');

})();
</script>
@endpush
@endsection
