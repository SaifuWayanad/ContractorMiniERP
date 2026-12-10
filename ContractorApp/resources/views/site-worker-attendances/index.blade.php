@extends('layouts.app')

@section('title', 'Site Worker Attendance')

@section('content')
<x-page-header title="Site Worker Attendance" subtitle="View attendance records across all site projects.">
    <x-slot:actions>
        @can('create', App\Models\SiteWorkerAttendance::class)
            @if($filters['project_id'])
                <a href="{{ route('site-worker-attendances.mark', ['project' => $filters['project_id']]) }}" class="btn btn-primary btn-sm">
                    <i class="bi bi-check2-square me-1"></i>Mark Attendance
                </a>
            @endif
        @endcan
    </x-slot:actions>
</x-page-header>

<form method="get" action="{{ route('site-worker-attendances.index') }}" class="mb-4" id="attendanceFilterForm">
    <div class="row g-2 align-items-end">
        <div class="col-sm-6 col-md-3">
            <div class="cs-wrapper cs-sm" id="attProjectWrapper">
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
                <input type="hidden" name="project_id" id="attProjectInput" value="{{ $filters['project_id'] ?? '' }}">
            </div>
        </div>
        <div class="col-sm-6 col-md-3" id="workerFilterCol" style="{{ $siteWorkers->isEmpty() ? 'display:none' : '' }}">
            <div class="cs-wrapper cs-sm" id="attWorkerWrapper">
                <div class="cs-trigger">
                    <span class="cs-value {{ $filters['site_worker_id'] ? '' : 'cs-placeholder' }}">{{ $filters['site_worker_id'] ? ($siteWorkers[$filters['site_worker_id']] ?? 'All Workers') : 'All Workers' }}</span>
                    <i class="bi bi-chevron-down cs-arrow"></i>
                </div>
                <div class="cs-panel">
                    <div class="cs-list">
                        <div class="cs-item" data-value="">All Workers</div>
                        @foreach($siteWorkers as $wid => $wname)
                            <div class="cs-item" data-value="{{ $wid }}">{{ $wname }}</div>
                        @endforeach
                    </div>
                </div>
                <input type="hidden" name="site_worker_id" id="attWorkerInput" value="{{ $filters['site_worker_id'] ?? '' }}">
            </div>
        </div>
        <div class="col-sm-6 col-md-2">
            <input type="month" class="form-control form-control-sm" name="month" value="{{ $filters['month'] }}" />
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary btn-sm">Filter</button>
            @if($filters['project_id'] || $filters['site_worker_id'])
                <a href="{{ route('site-worker-attendances.index') }}" class="btn btn-outline-secondary btn-sm ms-1">Clear</a>
            @endif
        </div>
    </div>
</form>

@if($records->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-calendar-check" title="No attendance records" message="Mark attendance from a site project page to see records here." />
    </div>
@else
    <x-table-card :paginator="$records">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Worker</th>
                    <th class="d-none d-md-table-cell">Project</th>
                    <th>Status</th>
                    <th class="d-none d-md-table-cell text-end">Amount</th>
                    <th class="text-end"><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach($records as $record)
                <tr>
                    <td>{{ $record->date->format('d M Y') }}</td>
                    <td>{{ $record->siteWorker->name ?? '—' }}</td>
                    <td class="d-none d-md-table-cell text-muted">{{ $record->project->name ?? '—' }}</td>
                    <td>
                        <span class="badge {{ $record->status->badgeClass() }}">{{ $record->status->label() }}</span>
                    </td>
                    <td class="d-none d-md-table-cell text-end">₹{{ number_format($record->payableAmount(), 2) }}</td>
                    <td class="text-end">
                        @can('delete', $record)
                            <x-delete-button :action="route('site-worker-attendances.destroy', $record)" class="btn btn-icon btn-sm text-danger" title="Delete record?" confirm="Delete this attendance record?" icon="bi-trash" />
                        @endcan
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
    var form = document.getElementById('attendanceFilterForm');
    var projectCs = new CustomSelect('attProjectWrapper');
    var projectIn = document.getElementById('attProjectInput');
    var origP = projectCs._select.bind(projectCs);
    projectCs._select = function(v, l) { origP(v, l); projectIn.value = v; form.submit(); };

    var workerCs = new CustomSelect('attWorkerWrapper');
    var workerIn = document.getElementById('attWorkerInput');
    var origW = workerCs._select.bind(workerCs);
    workerCs._select = function(v, l) { origW(v, l); workerIn.value = v; form.submit(); };
})();
</script>
@endpush
@endsection
