@extends('layouts.app')

@section('title', 'Reimbursements Report')

@use('Illuminate\Support\Number')

@section('content')
<x-page-header title="Reimbursements Report" subtitle="Employee expense reimbursements across all projects." />

{{-- KPI Summary --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="kpi-card kpi-blue h-100">
            <div class="kpi-label"><i class="bi bi-receipt me-1"></i>Total Records</div>
            <div class="kpi-value">{{ $expenses->count() }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card kpi-orange h-100">
            <div class="kpi-label"><i class="bi bi-hourglass-split me-1"></i>Pending / Approved</div>
            <div class="kpi-value">{{ Number::currency($pendingTotal, 'INR', 'en_IN', 0) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card kpi-green h-100">
            <div class="kpi-label"><i class="bi bi-check-circle me-1"></i>Paid Out</div>
            <div class="kpi-value">{{ Number::currency($paidTotal, 'INR', 'en_IN', 0) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card kpi-yellow h-100">
            <div class="kpi-label"><i class="bi bi-sigma me-1"></i>Grand Total</div>
            <div class="kpi-value">{{ Number::currency($grandTotal, 'INR', 'en_IN', 0) }}</div>
        </div>
    </div>
</div>

{{-- Filters --}}
<form method="get" action="{{ route('reports.reimbursements') }}" class="mb-4" id="reimbFilterForm">
    <div class="row g-2 align-items-end">
        <div class="col-sm-6 col-md-3">
            <label class="form-label form-label-sm fw-semibold">Employee</label>
            <div class="cs-wrapper cs-sm" id="reimbEmpWrapper">
                <div class="cs-trigger">
                    <span class="cs-value {{ $filters['employee_id'] ? '' : 'cs-placeholder' }}">{{ $filters['employee_id'] ? ($allEmployees[$filters['employee_id']] ?? 'All Employees') : 'All Employees' }}</span>
                    <i class="bi bi-chevron-down cs-arrow"></i>
                </div>
                <div class="cs-panel">
                    <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search…"></div>
                    <div class="cs-list">
                        <div class="cs-item" data-value="">All Employees</div>
                        @foreach($allEmployees as $eid => $ename)
                            <div class="cs-item" data-value="{{ $eid }}">{{ $ename }}</div>
                        @endforeach
                    </div>
                </div>
                <input type="hidden" name="employee_id" id="reimbEmpInput" value="{{ $filters['employee_id'] ?? '' }}">
            </div>
        </div>
        <div class="col-sm-6 col-md-2">
            <label class="form-label form-label-sm fw-semibold">Status</label>
            <div class="cs-wrapper cs-sm" id="reimbStatusWrapper">
                <div class="cs-trigger">
                    <span class="cs-value {{ $filters['status'] ? '' : 'cs-placeholder' }}">{{ $filters['status'] ? ($statuses[$filters['status']] ?? ucfirst($filters['status'])) : 'All Statuses' }}</span>
                    <i class="bi bi-chevron-down cs-arrow"></i>
                </div>
                <div class="cs-panel">
                    <div class="cs-list">
                        <div class="cs-item" data-value="">All Statuses</div>
                        @foreach($statuses as $val => $label)
                            <div class="cs-item" data-value="{{ $val }}">{{ $label }}</div>
                        @endforeach
                    </div>
                </div>
                <input type="hidden" name="status" id="reimbStatusInput" value="{{ $filters['status'] ?? '' }}">
            </div>
        </div>
        @if($filters['employee_id'] || $filters['status'])
            <div class="col-auto align-self-end">
                <a href="{{ route('reports.reimbursements') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
            </div>
        @endif
    </div>
</form>

@if($expenses->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-receipt" title="No reimbursement records" message="No expense reimbursements match the selected filters." />
    </div>
@else
<div class="card border">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Expense</th>
                    <th class="d-none d-md-table-cell">Project</th>
                    <th>Employee</th>
                    <th class="text-end">Amount</th>
                    <th>Status</th>
                    <th class="d-none d-md-table-cell">Settled In</th>
                </tr>
            </thead>
            <tbody>
                @foreach($expenses as $expense)
                <tr>
                    <td class="text-muted small">{{ $expense->expense_date?->format('d M Y') }}</td>
                    <td>
                        <span class="fw-semibold">{{ $expense->heading }}</span>
                        @if($expense->category)
                            <div class="text-muted small">{{ $expense->category }}</div>
                        @endif
                    </td>
                    <td class="d-none d-md-table-cell text-muted">{{ $expense->project?->name ?? 'General' }}</td>
                    <td>{{ $expense->paidByEmployee?->name ?? '—' }}</td>
                    <td class="text-end fw-semibold">₹{{ number_format($expense->amount, 2) }}</td>
                    <td>
                        <span class="badge {{ $expense->reimbursement_status?->badgeClass() ?? 'badge-soft-secondary' }}">
                            {{ $expense->reimbursement_status?->label() ?? '—' }}
                        </span>
                    </td>
                    <td class="d-none d-md-table-cell text-muted small">
                        @if($expense->reimbursedInSalaryPayment)
                            {{ $expense->reimbursedInSalaryPayment->periodLabel() }}
                        @else
                            —
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="fw-bold">
                    <td colspan="4" class="text-end">Grand Total:</td>
                    <td class="text-end">₹{{ number_format($grandTotal, 2) }}</td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endif

@push('scripts')
<script>
(function () {
    var form = document.getElementById('reimbFilterForm');
    function bindCs(wrapperId, inputId) {
        var cs = new CustomSelect(wrapperId);
        var inp = document.getElementById(inputId);
        var orig = cs._select.bind(cs);
        cs._select = function(v, l) { orig(v, l); inp.value = v; form.submit(); };
    }
    bindCs('reimbEmpWrapper', 'reimbEmpInput');
    bindCs('reimbStatusWrapper', 'reimbStatusInput');
})();
</script>
@endpush
@endsection
