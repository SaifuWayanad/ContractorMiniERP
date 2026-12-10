@extends('layouts.app')

@section('title', 'Site Workers Report')

@use('Illuminate\Support\Number')

@section('content')
<x-page-header title="Site Workers Report" subtitle="Attendance and payment summary for site workers." />

{{-- Filters --}}
<form method="get" action="{{ route('reports.site-workers') }}" class="mb-4" id="swReportForm">
    <div class="row g-2 align-items-end">
        <div class="col-sm-6 col-md-3">
            <label class="form-label form-label-sm fw-semibold">Month</label>
            <input type="month" class="form-control form-control-sm" name="month" value="{{ $filters['month'] }}"
                onchange="document.getElementById('swReportForm').submit()" />
        </div>
        <div class="col-sm-6 col-md-3">
            <label class="form-label form-label-sm fw-semibold">Project</label>
            <div class="cs-wrapper cs-sm" id="swRepProjectWrapper">
                <div class="cs-trigger">
                    <span class="cs-value {{ $filters['project_id'] ? '' : 'cs-placeholder' }}">{{ $filters['project_id'] ? ($projects[$filters['project_id']] ?? 'All Projects') : 'All Projects' }}</span>
                    <i class="bi bi-chevron-down cs-arrow"></i>
                </div>
                <div class="cs-panel">
                    <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search…"></div>
                    <div class="cs-list">
                        <div class="cs-item" data-value="">All Projects</div>
                        @foreach($projects as $pid => $pname)
                            <div class="cs-item" data-value="{{ $pid }}">{{ $pname }}</div>
                        @endforeach
                    </div>
                </div>
                <input type="hidden" name="project_id" id="swRepProjectInput" value="{{ $filters['project_id'] ?? '' }}">
            </div>
        </div>
        @if($filters['project_id'])
            <div class="col-auto align-self-end">
                <a href="{{ route('reports.site-workers') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
            </div>
        @endif
    </div>
</form>

{{-- Summary KPIs --}}
@php
    $totalEarned  = $summary->sum('earned');
    $totalPaid    = $summary->sum('paid');
    $totalPending = $summary->sum('pending');
@endphp
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="kpi-card kpi-blue h-100">
            <div class="kpi-label"><i class="bi bi-person-hard-hat me-1"></i>Workers</div>
            <div class="kpi-value">{{ $summary->count() }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card kpi-green h-100">
            <div class="kpi-label"><i class="bi bi-cash-coin me-1"></i>Total Earned</div>
            <div class="kpi-value">{{ Number::currency($totalEarned, 'INR', 'en_IN', 0) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card kpi-orange h-100">
            <div class="kpi-label"><i class="bi bi-check-circle me-1"></i>Paid</div>
            <div class="kpi-value">{{ Number::currency($totalPaid, 'INR', 'en_IN', 0) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card kpi-yellow h-100">
            <div class="kpi-label"><i class="bi bi-hourglass-split me-1"></i>Pending</div>
            <div class="kpi-value">{{ Number::currency($totalPending, 'INR', 'en_IN', 0) }}</div>
        </div>
    </div>
</div>

@if($summary->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-person-hard-hat" title="No site workers found" message="No site workers match the selected filters." />
    </div>
@else
<div class="card border">
    <div class="card-header fw-semibold">{{ $period }}</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Worker</th>
                    <th class="d-none d-md-table-cell">Project</th>
                    <th class="text-center">Full</th>
                    <th class="text-center">Half</th>
                    <th class="text-center">Absent</th>
                    <th class="text-center d-none d-sm-table-cell">Pay Days</th>
                    <th class="text-end">Earned</th>
                    <th class="text-end d-none d-sm-table-cell">Paid</th>
                    <th class="text-end">Balance</th>
                </tr>
            </thead>
            <tbody>
                @foreach($summary as $row)
                @php $balance = $row['earned'] - $row['paid']; @endphp
                <tr>
                    <td>
                        <span class="fw-semibold">{{ $row['worker']->name }}</span>
                        @if($row['worker']->trade)
                            <div class="text-muted small">{{ $row['worker']->trade }}</div>
                        @endif
                    </td>
                    <td class="d-none d-md-table-cell text-muted">{{ $row['worker']->project->name ?? '—' }}</td>
                    <td class="text-center">{{ $row['full'] }}</td>
                    <td class="text-center">{{ $row['half'] }}</td>
                    <td class="text-center text-muted">{{ $row['absent'] }}</td>
                    <td class="text-center d-none d-sm-table-cell">{{ $row['payable_days'] }}</td>
                    <td class="text-end fw-semibold">₹{{ number_format($row['earned'], 2) }}</td>
                    <td class="text-end d-none d-sm-table-cell text-success">₹{{ number_format($row['paid'], 2) }}</td>
                    <td class="text-end fw-semibold {{ $balance > 0 ? 'text-danger' : 'text-success' }}">
                        ₹{{ number_format(abs($balance), 2) }}
                        @if($balance <= 0) <i class="bi bi-check-circle ms-1 small"></i> @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="fw-bold">
                    <td colspan="6" class="d-none d-sm-table-cell text-end">Totals:</td>
                    <td colspan="2" class="d-sm-none text-end">Totals:</td>
                    <td class="text-end">₹{{ number_format($totalEarned, 2) }}</td>
                    <td class="text-end d-none d-sm-table-cell text-success">₹{{ number_format($totalPaid, 2) }}</td>
                    <td class="text-end {{ ($totalEarned - $totalPaid) > 0 ? 'text-danger' : 'text-success' }}">
                        ₹{{ number_format(abs($totalEarned - $totalPaid), 2) }}
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endif

@push('scripts')
<script>
(function () {
    var form = document.getElementById('swReportForm');
    var cs = new CustomSelect('swRepProjectWrapper');
    var inp = document.getElementById('swRepProjectInput');
    var orig = cs._select.bind(cs);
    cs._select = function(v, l) { orig(v, l); inp.value = v; form.submit(); };
})();
</script>
@endpush
@endsection
