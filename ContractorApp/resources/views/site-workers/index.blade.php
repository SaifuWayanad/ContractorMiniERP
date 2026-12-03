@extends('layouts.app')

@section('title', 'Site Workers')

@section('content')
<x-page-header title="Site Workers" subtitle="Manage all site workers across projects.">
    <x-slot:actions>
        @can('create', App\Models\SiteWorker::class)
            <a href="{{ route('site-workers.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add Site Worker</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<form method="get" action="{{ route('site-workers.index') }}" class="mb-4" data-auto-filter>
    <div class="row g-2 align-items-end">
        <div class="col-sm-6 col-md-4">
            <input type="text" class="form-control form-control-sm" name="search" value="{{ $filters['search'] }}" placeholder="Search name, trade, phone…" />
        </div>
        <div class="col-sm-6 col-md-3">
            <div class="cs-wrapper cs-sm" id="swProjectWrapper">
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
                <input type="hidden" name="project_id" id="swProjectInput" value="{{ $filters['project_id'] ?? '' }}">
            </div>
        </div>
        <div class="col-sm-6 col-md-2">
            <div class="cs-wrapper cs-sm" id="swStatusWrapper">
                <div class="cs-trigger">
                    <span class="cs-value {{ $filters['status'] ? '' : 'cs-placeholder' }}">{{ $filters['status'] ? ucfirst($filters['status']) : 'All Statuses' }}</span>
                    <i class="bi bi-chevron-down cs-arrow"></i>
                </div>
                <div class="cs-panel">
                    <div class="cs-list">
                        <div class="cs-item" data-value="">All Statuses</div>
                        <div class="cs-item" data-value="active">Active</div>
                        <div class="cs-item" data-value="inactive">Inactive</div>
                    </div>
                </div>
                <input type="hidden" name="status" id="swStatusInput" value="{{ $filters['status'] ?? '' }}">
            </div>
        </div>
        @if($filters['search'] || $filters['project_id'] || $filters['status'])
            <div class="col-auto">
                <a href="{{ route('site-workers.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
            </div>
        @endif
    </div>
</form>

@if($workers->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-person-hard-hat" title="No site workers yet" message="Add site workers to track attendance and generate payment summaries." />
    </div>
@else
    <x-table-card :paginator="$workers">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>Name</th>
                    <th class="d-none d-sm-table-cell">Project</th>
                    <th class="d-none d-md-table-cell">Trade</th>
                    <th class="d-none d-md-table-cell">Phone</th>
                    <th>Daily Rate</th>
                    <th>Status</th>
                    <th class="text-end"><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach($workers as $worker)
                <tr>
                    <td>
                        <span class="row-title">{{ $worker->name }}</span>
                        <div class="cell-sub d-sm-none">{{ $worker->project->name ?? '—' }}</div>
                    </td>
                    <td class="d-none d-sm-table-cell">
                        @if($worker->project)
                            <a href="{{ route('projects.show', $worker->project) }}" class="text-body">{{ $worker->project->name }}</a>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td class="d-none d-md-table-cell">{{ $worker->trade ?? '—' }}</td>
                    <td class="d-none d-md-table-cell">{{ $worker->phone ?? '—' }}</td>
                    <td>₹{{ number_format($worker->daily_rate, 2) }}</td>
                    <td>
                        <span class="badge {{ $worker->isActive() ? 'badge-soft-success' : 'badge-soft-secondary' }}">
                            {{ $worker->isActive() ? 'Active' : 'Inactive' }}
                        </span>
                    </td>
                    <td class="text-end">
                        <div class="dropdown">
                            <button class="btn btn-icon btn-sm" data-bs-toggle="dropdown" aria-label="Actions"><i class="bi bi-three-dots-vertical"></i></button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                @can('update', $worker)
                                    <li><a class="dropdown-item" href="{{ route('site-workers.edit', $worker) }}"><i class="bi bi-pencil me-2"></i>Edit</a></li>
                                @endcan
                                @can('delete', $worker)
                                    <li><hr class="dropdown-divider" /></li>
                                    <li><x-delete-button :action="route('site-workers.destroy', $worker)" class="dropdown-item text-danger" title="Remove site worker?" confirm="Remove this site worker? Their attendance records will also be deleted." /></li>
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
    var projectCs = new CustomSelect('swProjectWrapper');
    var projectIn = document.getElementById('swProjectInput');
    var origP = projectCs._select.bind(projectCs);
    projectCs._select = function(v, l) { origP(v, l); projectIn.value = v; form.submit(); };

    var statusCs = new CustomSelect('swStatusWrapper');
    var statusIn = document.getElementById('swStatusInput');
    var origS = statusCs._select.bind(statusCs);
    statusCs._select = function(v, l) { origS(v, l); statusIn.value = v; form.submit(); };
})();
</script>
@endpush
@endsection
