@extends('layouts.app')

@section('title', 'Expenses')

@section('content')
<x-page-header title="Expenses" subtitle="Office and project expenses.">
    <x-slot:actions>
        @can('create', App\Models\Expense::class)
            <a href="{{ route('expenses.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add Expense</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="row g-3 mb-4">
    @foreach(['Total' => $officeTotal + $projectTotal, 'Office' => $officeTotal, 'Project' => $projectTotal] as $label => $total)
        <div class="col-sm-4">
            <div class="card h-100"><div class="card-body py-3">
                <div class="text-muted small">{{ $label }} expenses</div>
                <div class="fs-5 fw-bold">₹{{ number_format((float) $total, 2) }}</div>
            </div></div>
        </div>
    @endforeach
</div>

{{-- Filters --}}
<form method="get" action="{{ route('expenses.index') }}" class="mb-4" data-auto-filter>
    <div class="row g-2 align-items-end">
        <div class="col-sm-4 col-md-3">
            <input type="text" class="form-control form-control-sm" name="search" value="{{ $filters['search'] }}" placeholder="Search heading, category…" />
        </div>
        <div class="col-sm-4 col-md-2">
            <div class="cs-wrapper cs-sm" id="expSectionWrapper">
                <div class="cs-trigger">
                    <span class="cs-value {{ $filters['section'] ? '' : 'cs-placeholder' }}">{{ ['office' => 'Office', 'projects' => 'Projects'][$filters['section']] ?? 'Office & projects' }}</span>
                    <i class="bi bi-chevron-down cs-arrow"></i>
                </div>
                <div class="cs-panel">
                    <div class="cs-list">
                        <div class="cs-item" data-value="">Office &amp; projects</div>
                        <div class="cs-item" data-value="office">Office</div>
                        <div class="cs-item" data-value="projects">Projects</div>
                    </div>
                </div>
                <input type="hidden" name="section" id="expSectionInput" value="{{ $filters['section'] ?? '' }}">
            </div>
        </div>
        <div class="col-sm-4 col-md-3">
            <div class="cs-wrapper cs-sm" id="expClientWrapper">
                <div class="cs-trigger">
                    <span class="cs-value {{ $filters['client_id'] ? '' : 'cs-placeholder' }}">{{ $filters['client_id'] ? ($clients[$filters['client_id']] ?? 'All customers') : 'All customers' }}</span>
                    <i class="bi bi-chevron-down cs-arrow"></i>
                </div>
                <div class="cs-panel">
                    <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search…"></div>
                    <div class="cs-list">
                        <div class="cs-item" data-value="">All customers</div>
                        @foreach($clients as $id => $name)
                            <div class="cs-item" data-value="{{ $id }}">{{ $name }}</div>
                        @endforeach
                    </div>
                </div>
                <input type="hidden" name="client_id" id="expClientInput" value="{{ $filters['client_id'] ?? '' }}">
            </div>
        </div>
        <div class="col-sm-4 col-md-3">
            <div class="cs-wrapper cs-sm" id="expProjectWrapper">
                <div class="cs-trigger">
                    <span class="cs-value {{ $filters['project_id'] ? '' : 'cs-placeholder' }}">{{ $filters['project_id'] ? ($projects[$filters['project_id']] ?? 'All projects') : 'All projects' }}</span>
                    <i class="bi bi-chevron-down cs-arrow"></i>
                </div>
                <div class="cs-panel">
                    <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search…"></div>
                    <div class="cs-list">
                        <div class="cs-item" data-value="">All projects</div>
                        @foreach($projects as $id => $name)
                            <div class="cs-item" data-value="{{ $id }}">{{ $name }}</div>
                        @endforeach
                    </div>
                </div>
                <input type="hidden" name="project_id" id="expProjectInput" value="{{ $filters['project_id'] ?? '' }}">
            </div>
        </div>
        @if($filters['search'] || $filters['client_id'] || $filters['project_id'] || $filters['category'] || $filters['section'])
        <div class="col-auto">
            <a href="{{ route('expenses.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
        </div>
        @endif
    </div>
</form>

@if ($expenses->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-receipt" title="No expenses yet" message="Record expenses to track project costs." />
    </div>
@else
    <x-table-card :paginator="$expenses">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>Heading</th>
                    <th class="d-none d-md-table-cell">Project</th>
                    <th class="d-none d-lg-table-cell">Category</th>
                    <th class="d-none d-sm-table-cell">Date</th>
                    <th class="text-end fw-semibold">Amount</th>
                    <th class="text-end"><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($expenses as $expense)
                    @if ($expense instanceof App\Models\SalaryPayment)
                        <tr>
                            <td>
                                <span class="row-title">Salary — {{ $expense->employee?->name }}</span>
                                <div class="cell-sub">{{ $expense->periodLabel() }}</div>
                            </td>
                            <td class="d-none d-md-table-cell"><span class="badge badge-soft-primary">Office</span></td>
                            <td class="d-none d-lg-table-cell">{{ App\Models\SalaryPayment::EXPENSE_CATEGORY }}</td>
                            <td class="d-none d-sm-table-cell text-nowrap">{{ $expense->payment_date?->format('d M Y') }}</td>
                            <td class="text-end fw-semibold">₹{{ number_format($expense->officeAmount(), 2) }}</td>
                            <td class="text-end">
                                <a href="{{ route('salary-payments.index', ['month' => sprintf('%d-%02d', $expense->period_year, $expense->period_month)]) }}" class="btn btn-icon btn-sm" title="View salary payments"><i class="bi bi-box-arrow-up-right"></i></a>
                            </td>
                        </tr>
                        @continue
                    @endif
                    <tr>
                        <td>
                            <span class="row-title">{{ $expense->heading }}</span>
                            @if ($expense->payment_method)
                                <div class="cell-sub">{{ $expense->payment_method }}</div>
                            @endif
                            @if($expense->isPaidByEmployee())
                                <div class="mt-1">
                                    <span class="badge {{ $expense->reimbursement_status?->badgeClass() ?? 'badge-soft-secondary' }}">
                                        <i class="bi bi-person me-1"></i>{{ $expense->reimbursement_status?->label() ?? 'Pending' }}
                                    </span>
                                </div>
                            @endif
                        </td>
                        <td class="d-none d-md-table-cell">@if($expense->project){{ $expense->project->name }}@else<span class="badge badge-soft-primary">Office</span>@endif</td>
                        <td class="d-none d-lg-table-cell">{{ $expense->category ?? '—' }}</td>
                        <td class="d-none d-sm-table-cell text-nowrap">{{ $expense->expense_date?->format('d M Y') }}</td>
                        <td class="text-end fw-semibold">₹{{ number_format((float)$expense->amount, 2) }}</td>
                        <td class="text-end">
                            <div class="dropdown">
                                <button class="btn btn-icon btn-sm" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions"><i class="bi bi-three-dots-vertical"></i></button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    @can('update', $expense)
                                        <li><a class="dropdown-item" href="{{ route('expenses.edit', $expense) }}"><i class="bi bi-pencil me-2"></i>Edit</a></li>
                                        @if($expense->isPaidByEmployee() && $expense->reimbursement_status?->value === 'pending')
                                            <li>
                                                <form method="post" action="{{ route('expenses.reimburse', $expense) }}">
                                                    @csrf @method('PATCH')
                                                    <input type="hidden" name="reimbursement_status" value="approved">
                                                    <button type="submit" class="dropdown-item"><i class="bi bi-check-circle me-2 text-success"></i>Approve Reimbursement</button>
                                                </form>
                                            </li>
                                            <li>
                                                <form method="post" action="{{ route('expenses.reimburse', $expense) }}">
                                                    @csrf @method('PATCH')
                                                    <input type="hidden" name="reimbursement_status" value="rejected">
                                                    <button type="submit" class="dropdown-item"><i class="bi bi-x-circle me-2 text-danger"></i>Reject Reimbursement</button>
                                                </form>
                                            </li>
                                        @endif
                                    @endcan
                                    @can('delete', $expense)
                                        <li><hr class="dropdown-divider" /></li>
                                        <li><x-delete-button :action="route('expenses.destroy', $expense)" class="dropdown-item text-danger" title="Delete expense?" confirm="Delete this expense record? This cannot be undone." /></li>
                                    @endcan
                                </ul>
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
    var form = document.querySelector('form[data-auto-filter]');
    function bindCs(wrapperId, inputId) {
        var cs = new CustomSelect(wrapperId);
        var input = document.getElementById(inputId);
        var orig = cs._select.bind(cs);
        cs._select = function(value, label) { orig(value, label); input.value = value; form.submit(); };
    }
    bindCs('expSectionWrapper', 'expSectionInput');
    bindCs('expClientWrapper', 'expClientInput');
    bindCs('expProjectWrapper', 'expProjectInput');
})();
</script>
@endpush
@endsection
