@extends('layouts.app')

@section('title', 'Work Updates Report')

@section('content')
<x-page-header title="Work Updates Report" subtitle="Detailed work status and assignments." class="d-print-none">
    <x-slot:actions>
        <button type="button" class="btn btn-outline-secondary btn-sm d-print-none" onclick="window.print()">
            <i class="bi bi-printer me-1"></i>Print / Download PDF
        </button>
    </x-slot:actions>
</x-page-header>

@php
    $periods = ['all' => 'All', 'this_month' => 'This Month', 'last_month' => 'Last Month', 'last_60_days' => 'Last 60 Days', 'last_180_days' => 'Last 180 Days', 'custom' => 'Custom Range'];
@endphp

{{-- Filters --}}
<form method="get" action="{{ route('reports.work-updates') }}" class="mb-4 d-print-none" id="wuFilterForm">
    <div class="card">
        <div class="card-body py-3">
            <div class="row g-2 align-items-end">
                <div class="col-sm-6 col-md-3">
                    <label class="form-label small mb-1 text-muted">Search Work Title</label>
                    <input type="text" class="form-control form-control-sm" name="search"
                        value="{{ $filters['search'] }}" placeholder="Search work title…" />
                </div>
                <div class="col-sm-6 col-md-2">
                    <label class="form-label small mb-1 text-muted">Date</label>
                    <div class="cs-wrapper cs-sm" id="wuPeriodWrapper">
                        <div class="cs-trigger">
                            <span class="cs-value">{{ $periods[$filters['period']] }}</span>
                            <i class="bi bi-chevron-down cs-arrow"></i>
                        </div>
                        <div class="cs-panel">
                            <div class="cs-list">
                                @foreach($periods as $val => $label)
                                    <div class="cs-item" data-value="{{ $val }}">{{ $label }}</div>
                                @endforeach
                            </div>
                        </div>
                        <input type="hidden" name="period" id="wuPeriodInput" value="{{ $filters['period'] }}">
                    </div>
                </div>
                @foreach(['date_from' => 'From', 'date_to' => 'To'] as $field => $label)
                    <div class="col-sm-6 col-md-auto wu-custom-date {{ $filters['period'] === 'custom' ? '' : 'd-none' }}">
                        <label class="form-label small mb-1 text-muted" for="wu_{{ $field }}">{{ $label }}</label>
                        <input type="date" class="form-control form-control-sm" name="{{ $field }}" id="wu_{{ $field }}"
                            value="{{ $filters['period'] === 'custom' ? $filters[$field] : '' }}">
                    </div>
                @endforeach
                <div class="col-sm-6 col-md-2">
                    <label class="form-label small mb-1 text-muted">Project Type</label>
                    <div class="cs-wrapper cs-sm" id="wuTypeWrapper">
                        <div class="cs-trigger">
                            <span class="cs-value">{{ ['site' => 'Site Projects', 'office' => 'Office Projects'][$filters['project_type']] ?? 'All Types' }}</span>
                            <i class="bi bi-chevron-down cs-arrow"></i>
                        </div>
                        <div class="cs-panel">
                            <div class="cs-list">
                                <div class="cs-item" data-value="">All Types</div>
                                <div class="cs-item" data-value="site">Site Projects</div>
                                <div class="cs-item" data-value="office">Office Projects</div>
                            </div>
                        </div>
                        <input type="hidden" name="project_type" id="wuTypeInput" value="{{ $filters['project_type'] ?? '' }}">
                    </div>
                </div>
                <div class="col-sm-6 col-md-2">
                    <label class="form-label small mb-1 text-muted">Project</label>
                    <div class="cs-wrapper cs-sm" id="wuProjWrapper">
                        <div class="cs-trigger">
                            <span class="cs-value {{ $filters['project_id'] ? '' : 'cs-placeholder' }}">
                                {{ $filters['project_id'] ? ($allProjects[$filters['project_id']] ?? 'All Projects') : 'All Projects' }}
                            </span>
                            <i class="bi bi-chevron-down cs-arrow"></i>
                        </div>
                        <div class="cs-panel">
                            <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search…"></div>
                            <div class="cs-list">
                                <div class="cs-item" data-value="">All Projects</div>
                                @foreach($allProjects as $id => $name)
                                    <div class="cs-item" data-value="{{ $id }}">{{ $name }}</div>
                                @endforeach
                            </div>
                        </div>
                        <input type="hidden" name="project_id" id="wuProjInput" value="{{ $filters['project_id'] ?? '' }}">
                    </div>
                </div>
                @if($allEmployees->isNotEmpty())
                <div class="col-sm-6 col-md-2">
                    <label class="form-label small mb-1 text-muted">Employee</label>
                    <div class="cs-wrapper cs-sm" id="wuEmpWrapper">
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
                        <input type="hidden" name="employee_id" id="wuEmpInput" value="{{ $filters['employee_id'] ?? '' }}">
                    </div>
                </div>
                @endif
                <div class="col-sm-6 col-md-2">
                    <label class="form-label small mb-1 text-muted">Status</label>
                    <div class="cs-wrapper cs-sm" id="wuStatusWrapper">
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
                        <input type="hidden" name="status" id="wuStatusInput" value="{{ $filters['status'] ?? '' }}">
                    </div>
                </div>
                <div class="col-auto d-flex gap-2 mt-1">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-funnel me-1"></i>Apply Filter
                    </button>
                    @if($filters['search'] || $filters['employee_id'] || $filters['project_id'] || $filters['status'] || $filters['project_type'] || $filters['period'] !== 'all')
                        <a href="{{ route('reports.work-updates') }}" class="btn btn-outline-secondary btn-sm">
                            <i class="bi bi-x me-1"></i>Clear
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</form>

{{-- Print header --}}
<div class="d-none d-print-block wu-ph">
    <div class="wu-ph-bar"></div>
    <div class="wu-ph-body">
        <div>
            <div class="wu-ph-title">Work Updates Report</div>
            <div class="wu-ph-sub">
                Period: {{ $periods[$filters['period']] }}
                @if($filters['date_from'] || $filters['date_to'])
                    ({{ $filters['date_from'] ? \Carbon\Carbon::parse($filters['date_from'])->format('d M Y') : '—' }} &ndash; {{ $filters['date_to'] ? \Carbon\Carbon::parse($filters['date_to'])->format('d M Y') : '—' }})
                @endif
                @if($filters['project_type']) &middot; {{ ucfirst($filters['project_type']) }} Projects @endif
            </div>
        </div>
        <div class="wu-ph-meta">
            <div>Generated: {{ now()->format('d M Y') }}</div>
            <div style="color:#999">{{ now()->format('h:i A') }}</div>
        </div>
    </div>
</div>

@if($works->isEmpty())
    <div class="card d-print-none">
        <x-empty-state icon="bi-clipboard2-check" title="No works found" message="Adjust your filters to see work updates." />
    </div>
    <div class="d-none d-print-block text-muted text-center py-4">No works found for the selected filters.</div>
@else
    {{-- Summary badges --}}
    <div class="d-flex flex-wrap gap-2 mb-3 d-print-none">
        <span class="badge bg-secondary">{{ $works->count() }} work{{ $works->count() === 1 ? '' : 's' }}</span>
        @foreach(\App\Enums\WorkStatus::cases() as $s)
            @php $cnt = $works->filter(fn($w) => $w->status?->value === $s->value)->count(); @endphp
            @if($cnt > 0)
                <span class="badge {{ $s->badgeClass() }}">{{ $s->label() }}: {{ $cnt }}</span>
            @endif
        @endforeach
    </div>

    <x-table-card>
        <table class="table table-hover table-sm align-middle wu-report-table mb-0" id="wuTable">
            <thead class="table-light">
                <tr>
                    <th style="min-width:220px;width:35%">Work Details</th>
                    <th style="min-width:160px;width:30%">Description</th>
                    <th style="min-width:100px;white-space:nowrap">Date</th>
                    <th style="min-width:110px">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($works as $work)
                @php
                    $project    = $work->project;
                    $client     = $work->client ?? $project?->client ?? null;
                    $location   = $work->location ?? $project?->location ?? null;
                    $workType   = $project?->type_of_work;
                    $assignee   = $work->assignee;
                    $empNames   = $work->employees->pluck('name');
                @endphp
                <tr>
                    {{-- Column 1: Work Details --}}
                    <td class="wu-details-cell">
                        <div class="wu-work-heading">
                            <a href="{{ route('works.show', $work->id) }}" class="wu-title-link d-print-none">{{ $work->title }}</a>
                            <span class="d-none d-print-inline fw-semibold">{{ $work->title }}</span>
                        </div>
                        <div class="wu-meta mt-1">
                            @if($location)
                                <span class="wu-meta-item"><i class="bi bi-geo-alt"></i> {{ $location }}</span>
                            @endif
                            @if($client)
                                <span class="wu-meta-item"><i class="bi bi-person-vcard"></i> {{ $client->name }}</span>
                            @endif
                            @if($assignee)
                                <span class="wu-meta-item"><i class="bi bi-person-check"></i> {{ $assignee->name }}</span>
                            @elseif($empNames->isNotEmpty())
                                <span class="wu-meta-item"><i class="bi bi-person-check"></i> {{ $empNames->implode(', ') }}</span>
                            @endif
                        </div>
                    </td>

                    {{-- Column 2: Description --}}
                    <td class="wu-desc-cell text-muted">
                        @if($work->description)
                            <span class="wu-desc-text" title="{{ $work->description }}">{{ $work->description }}</span>
                        @elseif($project?->description)
                            <span class="wu-desc-text fst-italic" title="{{ $project->description }}">{{ $project->description }}</span>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>

                    {{-- Column 3: Date --}}
                    <td class="text-nowrap">
                        {{ $work->start_date?->format('d M Y') ?? '—' }}
                    </td>

                    {{-- Column 4: Status --}}
                    <td>
                        @if($work->status)
                            <span class="badge {{ $work->statusBadgeClass() }}">{{ $work->statusLabel() }}</span>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                        @if($work->isOverdue())
                            <div class="d-print-none"><span class="badge badge-soft-danger" style="font-size:.65rem">Overdue</span></div>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="fw-semibold table-light">
                    <td colspan="4" style="border-top:2px solid #dee2e6;font-size:.85rem">
                        Total: {{ $works->count() }} work{{ $works->count() === 1 ? '' : 's' }}
                        @foreach(\App\Enums\WorkStatus::cases() as $s)
                            @php $cnt = $works->filter(fn($w) => $w->status?->value === $s->value)->count(); @endphp
                            @if($cnt > 0)
                                &nbsp;·&nbsp; {{ $s->label() }}: {{ $cnt }}
                            @endif
                        @endforeach
                    </td>
                </tr>
            </tfoot>
        </table>
    </x-table-card>
@endif

@push('styles')
<style>
/* Screen styles */
.wu-details-cell { vertical-align: top; padding-top: .6rem !important; }
.wu-desc-cell { vertical-align: top; padding-top: .6rem !important; }

.wu-work-heading { line-height: 1.3; }
.wu-site-label { font-weight: 700; color: #c05000; margin-right: .2em; font-size: .85rem; }
.wu-title-link { font-weight: 600; color: inherit; text-decoration: none; }
.wu-title-link:hover { text-decoration: underline; color: var(--bs-primary); }

.wu-meta { display: flex; flex-wrap: wrap; gap: .25rem .5rem; align-items: center; margin-top: .2rem; }
.wu-cat-badge { font-size: .65rem; padding: .15em .4em; }
.wu-meta-item { font-size: .75rem; color: #6c757d; white-space: nowrap; }
.wu-meta-item .bi { font-size: .7rem; }

.wu-desc-text { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; font-size: .85rem; }

/* ── Print styles ── */
@media print {
    @page {
        size: A4 portrait;
        margin: 14mm 12mm 14mm 12mm;
    }

    /* Hide chrome */
    .topbar, .sidebar, #sidebarBackdrop,
    .page-actions, .d-print-none { display: none !important; }
    .app-shell { display: block !important; }
    .main-area, .content { margin: 0 !important; padding: 0 !important; }

    body { font-size: 9pt !important; color: #111 !important; background: #fff !important; }
    a    { color: #111 !important; text-decoration: none !important; }

    /* ── Print header ── */
    .wu-ph { margin-bottom: 10pt; border-bottom: 1.5pt solid #000; padding-bottom: 6pt; }
    .wu-ph-bar { display: none !important; }
    .wu-ph-body {
        display: flex !important;
        justify-content: space-between;
        align-items: flex-end;
    }
    .wu-ph-title {
        font-size: 15pt;
        font-weight: 800;
        color: #000 !important;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .wu-ph-sub  { font-size: 7.5pt; color: #444 !important; margin-top: 2pt; }
    .wu-ph-meta { font-size: 7.5pt; color: #444 !important; text-align: right; line-height: 1.5; }

    /* ── Table ── */
    .table-responsive { overflow: visible !important; }
    .card { border: none !important; box-shadow: none !important; }

    thead { display: table-header-group; }
    tfoot { display: table-footer-group; }

    .wu-report-table {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 8pt !important;
    }

    /* Header row */
    .wu-report-table thead th {
        background: none !important;
        color: #000 !important;
        font-size: 7pt !important;
        font-weight: 700 !important;
        letter-spacing: .06em;
        text-transform: uppercase;
        padding: 5pt 7pt !important;
        border-top: 1.5pt solid #000 !important;
        border-bottom: 1pt solid #000 !important;
        border-left: none !important;
        border-right: none !important;
    }

    /* Body rows */
    .wu-report-table tbody td {
        padding: 5pt 7pt !important;
        border-bottom: .5pt solid #bbb !important;
        border-left: none !important;
        border-right: none !important;
        border-top: none !important;
        vertical-align: top !important;
        color: #000 !important;
    }

    /* Footer row */
    .wu-report-table tfoot td {
        padding: 5pt 7pt !important;
        font-size: 7.5pt !important;
        font-weight: 700 !important;
        border-top: 1.5pt solid #000 !important;
        border-bottom: none !important;
        color: #000 !important;
    }

    /* Work title & meta */
    .wu-title-link { font-weight: 700 !important; font-size: 8pt !important; color: #000 !important; }
    .wu-meta-item  { font-size: 7pt !important; color: #444 !important; }
    .wu-meta       { gap: .2rem .4rem !important; margin-top: 2pt !important; }

    /* Description */
    .wu-desc-text {
        -webkit-line-clamp: unset !important;
        overflow: visible !important;
        display: block !important;
        font-size: 7.5pt !important;
        color: #333 !important;
    }

    /* Status — plain text, no badge */
    .badge {
        background: none !important;
        border: 1pt solid #000 !important;
        padding: 1pt 4pt !important;
        font-size: 7pt !important;
        font-weight: 600 !important;
        color: #000 !important;
        border-radius: 2pt !important;
    }
}
</style>
@endpush

@push('scripts')
<script>
(function () {
    var form = document.getElementById('wuFilterForm');
    if (!form) return;

    function autoSubmitCs(wrapperId, inputId) {
        var cs    = new CustomSelect(wrapperId);
        var input = document.getElementById(inputId);
        var orig  = cs._select.bind(cs);
        cs._select = function (v, l) { orig(v, l); input.value = v; form.submit(); };
    }

    var period = new CustomSelect('wuPeriodWrapper');
    var selectPeriod = period._select.bind(period);
    period._select = function (v, l) {
        selectPeriod(v, l);
        document.getElementById('wuPeriodInput').value = v;
        // Custom waits for dates and Apply Filter.
        document.querySelectorAll('.wu-custom-date').forEach(function (el) { el.classList.toggle('d-none', v !== 'custom'); });
        if (v !== 'custom') form.submit();
    };
    autoSubmitCs('wuTypeWrapper',   'wuTypeInput');
    // A project from the other type would leave the report empty.
    document.getElementById('wuTypeWrapper').addEventListener('click', function (e) {
        if (e.target.closest('.cs-item')) document.getElementById('wuProjInput').value = '';
    }, true);
    autoSubmitCs('wuProjWrapper',   'wuProjInput');
    if (document.getElementById('wuEmpWrapper')) autoSubmitCs('wuEmpWrapper', 'wuEmpInput');
    autoSubmitCs('wuStatusWrapper', 'wuStatusInput');
})();
</script>
@endpush
@endsection
