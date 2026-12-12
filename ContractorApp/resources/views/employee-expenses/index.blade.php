@extends('layouts.app')

@section('title', 'Employee Expenses')

@section('content')
<x-page-header title="Employee Expenses" subtitle="Expenses paid by employees, to be reimbursed at salary time.">
    <x-slot:actions>
        @can('create', App\Models\Expense::class)
            <a href="{{ route('employee-expenses.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i>Add Expense
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

{{-- KPI strip --}}
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-md-3">
        <div class="card text-center py-3">
            <div class="text-muted small mb-1">Pending Reimbursement</div>
            <div class="fs-5 fw-bold text-warning">₹{{ number_format($pendingTotal, 2) }}</div>
        </div>
    </div>
    <div class="col-sm-6 col-md-3">
        <div class="card text-center py-3">
            <div class="text-muted small mb-1">Total Paid Back</div>
            <div class="fs-5 fw-bold text-success">₹{{ number_format($paidTotal, 2) }}</div>
        </div>
    </div>
</div>

{{-- Filters --}}
<form method="get" action="{{ route('employee-expenses.index') }}" class="mb-4" id="empExpFilterForm">
    <div class="row g-2 align-items-end">
        @unless($isEmployeePortal)
        <div class="col-sm-6 col-md-3">
            <div class="cs-wrapper cs-sm" id="eeEmpWrapper">
                <div class="cs-trigger">
                    <span class="cs-value {{ $filters['employee_id'] ? '' : 'cs-placeholder' }}">
                        {{ $filters['employee_id'] ? ($allEmployees[$filters['employee_id']] ?? 'All Employees') : 'All Employees' }}
                    </span>
                    <i class="bi bi-chevron-down cs-arrow"></i>
                </div>
                <div class="cs-panel">
                    <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search…"></div>
                    <div class="cs-list">
                        <div class="cs-item" data-value="">All Employees</div>
                        @foreach($allEmployees as $id => $name)
                            <div class="cs-item" data-value="{{ $id }}">{{ $name }}</div>
                        @endforeach
                    </div>
                </div>
                <input type="hidden" name="employee_id" id="eeEmpInput" value="{{ $filters['employee_id'] ?? '' }}">
            </div>
        </div>
        @endunless
        <div class="col-sm-6 col-md-2">
            <div class="cs-wrapper cs-sm" id="eeStatusWrapper">
                <div class="cs-trigger">
                    <span class="cs-value {{ $filters['status'] ? '' : 'cs-placeholder' }}">
                        {{ $filters['status'] ? ($statuses[$filters['status']] ?? 'All Statuses') : 'All Statuses' }}
                    </span>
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
                <input type="hidden" name="status" id="eeStatusInput" value="{{ $filters['status'] ?? '' }}">
            </div>
        </div>
        @if($filters['employee_id'] || $filters['status'])
            <div class="col-auto">
                <a href="{{ route('employee-expenses.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
            </div>
        @endif
    </div>
</form>

@if($expenses->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-wallet2" title="No employee expenses" message="Expenses paid by employees will appear here." />
    </div>
@else
    <x-table-card :paginator="$expenses">
        <table class="table table-hover align-middle" style="border-collapse:separate;border-spacing:0">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th class="d-none d-md-table-cell">Project</th>
                    <th>Purpose</th>
                    <th class="d-none d-md-table-cell">Date</th>
                    <th class="d-none d-sm-table-cell">Payment</th>
                    <th class="text-end">Amount</th>
                    <th>Status</th>
                    <th class="text-end"><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach($expenses as $exp)
                <tr>
                    <td>
                        <div class="fw-semibold">{{ $exp->paidByEmployee?->name ?? '—' }}</div>
                    </td>
                    <td class="d-none d-md-table-cell text-muted">{{ $exp->project?->name ?? '—' }}</td>
                    <td>
                        <div class="fw-semibold">{{ $exp->heading }}</div>
                        @if($exp->notes)
                            <div class="cell-sub text-muted small">{{ Str::limit($exp->notes, 60) }}</div>
                        @endif
                        <div class="d-md-none text-muted small">{{ $exp->expense_date->format('d M Y') }}</div>
                    </td>
                    <td class="d-none d-md-table-cell text-nowrap text-muted">{{ $exp->expense_date->format('d M Y') }}</td>
                    <td class="d-none d-sm-table-cell text-muted">{{ $exp->payment_method ?? '—' }}</td>
                    <td class="text-end fw-semibold text-nowrap">₹{{ number_format($exp->amount, 2) }}</td>
                    <td>
                        @if($exp->reimbursement_status)
                            <span class="badge {{ $exp->reimbursement_status->badgeClass() }}">
                                {{ $exp->reimbursement_status->label() }}
                            </span>
                        @else
                            <span class="badge badge-soft-warning">Pending</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="d-flex justify-content-end gap-1">
                            @if(! $isEmployeePortal && $exp->reimbursement_status !== \App\Enums\ReimbursementStatus::Paid)
                                @can('update', $exp)
                                    <form method="post" action="{{ route('employee-expenses.mark-paid', $exp) }}">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="btn btn-sm btn-outline-success" title="Mark as paid">
                                            <i class="bi bi-check-circle me-1"></i>Mark Paid
                                        </button>
                                    </form>
                                @endcan
                            @endif
                            @canany(['update', 'delete'], $exp)
                                <div class="dropdown">
                                    <button class="btn btn-icon btn-sm" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions">
                                        <i class="bi bi-three-dots-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        @can('update', $exp)
                                            <li><a class="dropdown-item" href="{{ route('employee-expenses.edit', $exp) }}"><i class="bi bi-pencil me-2"></i>Edit</a></li>
                                        @endcan
                                        @can('delete', $exp)
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <x-delete-button
                                                    :action="route('employee-expenses.destroy', $exp)"
                                                    class="dropdown-item text-danger"
                                                    title="Delete expense?"
                                                    :confirm="'Delete &quot;'.$exp->heading.'&quot;? This cannot be undone.'" />
                                            </li>
                                        @endcan
                                    </ul>
                                </div>
                            @endcanany
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </x-table-card>
@endif

@push('scripts')
<script>
(function () {
    var form = document.getElementById('empExpFilterForm');

    function autoSubmitCs(wrapperId, inputId) {
        var cs    = new CustomSelect(wrapperId);
        var input = document.getElementById(inputId);
        var orig  = cs._select.bind(cs);
        cs._select = function (v, l) { orig(v, l); input.value = v; form.submit(); };
        if (input.value) cs._select(input.value, input.value);
    }

    @unless($isEmployeePortal)
    autoSubmitCs('eeEmpWrapper',    'eeEmpInput');
    @endunless
    autoSubmitCs('eeStatusWrapper', 'eeStatusInput');
})();
</script>
@endpush
@endsection
