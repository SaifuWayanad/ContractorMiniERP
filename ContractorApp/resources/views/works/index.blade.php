@extends('layouts.app')

@section('title', 'Works')

@section('content')
<x-page-header title="Works" subtitle="Tasks across all your projects.">
    <x-slot:actions>
        @can('create', App\Models\Work::class)
            <a href="{{ route('works.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add Work</a>
        @endcan
    </x-slot:actions>
</x-page-header>

{{-- Filters --}}
<form method="get" action="{{ route('works.index') }}" class="mb-4" data-auto-filter>
    <div class="row g-2 wk-filters">
        <div class="col-sm-4 col-md-3">
            <input type="text" class="form-control form-control-sm" name="search" value="{{ $filters['search'] }}" placeholder="Search works…" />
        </div>
        <div class="col-sm-4 col-md-3">
            <div class="cs-wrapper cs-sm" id="wrkClientWrapper">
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
                <input type="hidden" name="client_id" id="wrkClientInput" value="{{ $filters['client_id'] ?? '' }}">
            </div>
        </div>
        <div class="col-sm-4 col-md-3">
            <div class="cs-wrapper cs-sm" id="wrkProjectWrapper">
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
                <input type="hidden" name="project_id" id="wrkProjectInput" value="{{ $filters['project_id'] ?? '' }}">
            </div>
        </div>
        <div class="col-sm-4 col-md-2">
            <div class="cs-wrapper cs-sm" id="wrkStatusWrapper">
                <div class="cs-trigger">
                    <span class="cs-value {{ $filters['status'] ? '' : 'cs-placeholder' }}">{{ $filters['status'] ? ($statuses[$filters['status']] ?? 'All statuses') : 'All statuses' }}</span>
                    <i class="bi bi-chevron-down cs-arrow"></i>
                </div>
                <div class="cs-panel">
                    <div class="cs-list">
                        <div class="cs-item" data-value="">All statuses</div>
                        @foreach($statuses as $val => $label)
                            <div class="cs-item" data-value="{{ $val }}">{{ $label }}</div>
                        @endforeach
                    </div>
                </div>
                <input type="hidden" name="status" id="wrkStatusInput" value="{{ $filters['status'] ?? '' }}">
            </div>
        </div>
        @if($employees->isNotEmpty())
        <div class="col-sm-4 col-md-2">
            <div class="cs-wrapper cs-sm" id="wrkEmployeeWrapper">
                <div class="cs-trigger">
                    <span class="cs-value {{ $filters['employee_id'] ? '' : 'cs-placeholder' }}">{{ $employees[$filters['employee_id']] ?? 'Assigned to: All' }}</span>
                    <i class="bi bi-chevron-down cs-arrow"></i>
                </div>
                <div class="cs-panel">
                    <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search…"></div>
                    <div class="cs-list">
                        <div class="cs-item" data-value="">Assigned to: All</div>
                        @foreach($employees as $id => $name)
                            <div class="cs-item" data-value="{{ $id }}">{{ $name }}</div>
                        @endforeach
                    </div>
                </div>
                <input type="hidden" name="employee_id" id="wrkEmployeeInput" value="{{ $filters['employee_id'] ?? '' }}">
            </div>
        </div>
        @endif
        @if($filters['search'] || $filters['client_id'] || $filters['project_id'] || $filters['status'] || $filters['priority'] || $filters['due'] || $filters['employee_id'])
        <div class="col-auto">
            <a href="{{ route('works.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
        </div>
        @endif
    </div>
</form>


@if ($works->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-list-check" title="No works found" message="You haven't added any works yet." />
    </div>
@else
    <div class="wk-grid mb-3">
        @foreach ($works as $work)
        @php
            $isCompleted = $work->status === App\Enums\WorkStatus::Completed;
            $isOverdue = $work->isOverdue() && !$isCompleted;
            $customer = $work->client ?? $work->project?->client;
            $people = $work->employees->pluck('name')->whenEmpty(fn ($names) => $names->push($work->assignee?->name)->filter());
        @endphp
        <div class="wk-card wk-card--{{ $work->status->value }}">

                {{-- ── Header ── --}}
                <div class="wk-card__top">
                    <div class="wk-card__badges">
                        <span class="badge {{ $work->statusBadgeClass() }}">{{ $work->statusLabel() }}</span>
                        @if($isOverdue)
                            <span class="badge badge-soft-danger">Overdue</span>
                        @endif
                        <span class="badge {{ $work->priority->badgeClass() }} ms-auto">{{ $work->priority->label() }}</span>
                    </div>
                    <h6 class="wk-card__title">
                        <a href="{{ route('works.show', $work) }}">{{ $work->title }}</a>
                    </h6>
                </div>

                {{-- ── Body ── --}}
                <div class="wk-card__body">
                    <dl class="wk-card__info">
                        <div class="wk-card__info-row">
                            <dt><i class="bi bi-person-vcard"></i>Customer</dt>
                            <dd>{{ $customer?->name ?? '—' }}</dd>
                        </div>
                        <div class="wk-card__info-row">
                            <dt><i class="bi bi-person"></i>Assigned to</dt>
                            <dd>{{ $people->implode(', ') ?: '—' }}</dd>
                        </div>
                        <div class="wk-card__info-row">
                            <dt><i class="bi bi-folder2-open"></i>Project</dt>
                            <dd>{{ $work->project?->name ?? '—' }}</dd>
                        </div>
                        <div class="wk-card__info-row">
                            <dt><i class="bi bi-geo-alt"></i>Location</dt>
                            <dd>{{ $work->project?->location ?: '—' }}</dd>
                        </div>
                        <div class="wk-card__info-row">
                            <dt><i class="bi bi-card-text"></i>Description</dt>
                            <dd class="wk-card__desc" title="{{ $work->description }}">{{ $work->description ?: '—' }}</dd>
                        </div>
                        @if($work->amount !== null)
                        <div class="wk-card__info-row">
                            <dt><i class="bi bi-cash"></i>Amount</dt>
                            <dd>₹{{ number_format((float) $work->amount, 2) }}</dd>
                        </div>
                        @endif
                    </dl>

                    <div class="wk-card__dates">
                        <div>
                            <small>Start date</small>
                            <span>{{ $work->start_date?->format('d M Y') ?? '—' }}</span>
                        </div>
                        <div class="{{ $isOverdue ? 'wk-overdue' : '' }}">
                            <small>Due date</small>
                            <span>{{ $work->due_date?->format('d M Y') ?? '—' }}</span>
                        </div>
                        @if($isCompleted)
                        <div class="wk-done-date">
                            <small>Completed</small>
                            <span>{{ $work->completed_at?->format('d M Y') ?? '—' }}</span>
                        </div>
                        @endif
                    </div>

                    @if($last = $work->reassignments->first())
                        <div class="wk-card__reassigned" title="{{ $last->description }}">
                            <i class="bi bi-arrow-left-right"></i>
                            <span><strong>Reassigned</strong> {{ Str::afterLast($last->description, '" ') }} &middot; {{ $last->created_at->format('d M Y') }}</span>
                        </div>
                    @endif

                </div>

                {{-- ── Footer ── --}}
                <div class="wk-card__footer">
                    @can('update', $work)
                        <a href="{{ route('works.edit', $work) }}" class="btn btn-sm btn-outline-secondary wk-btn">
                            <i class="bi bi-pencil-fill me-1"></i>Edit
                        </a>
                        @include('works.status-menu', ['work' => $work, 'label' => $work->statusLabel()])
                    @endcan
                    @cannot('update', $work)
                        <a href="{{ route('works.show', $work) }}" class="btn btn-sm btn-outline-secondary wk-btn">
                            <i class="bi bi-eye-fill me-1"></i>View
                        </a>
                    @endcannot
                    @can('delete', $work)
                        <form method="post" action="{{ route('works.destroy', $work) }}" class="ms-auto"
                              data-confirm="Delete &quot;{{ $work->title }}&quot;? This cannot be undone."
                              data-confirm-title="Delete work?"
                              data-confirm-variant="danger">
                            @csrf @method('DELETE')
                            <button type="submit" class="wk-del-btn" title="Delete">
                                <i class="bi bi-trash3-fill"></i>
                            </button>
                        </form>
                    @endcan
                </div>

            </div>
        @endforeach
    </div>

    {{-- Pagination --}}
    @if($works->hasPages())
        <div class="d-flex justify-content-center mt-2">
            {{ $works->withQueryString()->links() }}
        </div>
    @endif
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
    bindCs('wrkClientWrapper', 'wrkClientInput');
    bindCs('wrkProjectWrapper', 'wrkProjectInput');
    bindCs('wrkStatusWrapper', 'wrkStatusInput');
    if (document.getElementById('wrkEmployeeWrapper')) bindCs('wrkEmployeeWrapper', 'wrkEmployeeInput');
})();
</script>
@endpush
@endsection
