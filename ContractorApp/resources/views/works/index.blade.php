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
    <div class="row g-2 align-items-end">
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
        @if($filters['search'] || $filters['client_id'] || $filters['project_id'] || $filters['status'] || $filters['priority'] || $filters['due'])
        <div class="col-auto">
            <a href="{{ route('works.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
        </div>
        @endif
    </div>
</form>

{{-- DEBUG: remove once card grid is confirmed working --}}
<div id=”wk-debug-banner” style=”background:#1a3a5c;color:#fff;padding:8px 14px;border-radius:6px;font-size:0.8rem;margin-bottom:12px;display:flex;align-items:center;gap:8px;”>
    <span>&#10003; CSS v2 loaded</span>
    <span id=”wk-debug-css” style=”margin-left:auto;opacity:0.7”>checking...</span>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var el = document.createElement('div');
    el.className = 'wk-grid';
    el.style.position = 'absolute';
    el.style.visibility = 'hidden';
    document.body.appendChild(el);
    var cs = window.getComputedStyle(el);
    document.getElementById('wk-debug-css').textContent = 'display:' + cs.display + ' | template:' + cs.gridTemplateColumns;
    document.body.removeChild(el);
});
</script>

@if ($works->isEmpty())
    <div class=”card”>
        <x-empty-state icon=”bi-list-check” title=”No works found” message=”You haven't added any works yet.” />
    </div>
@else
    <div class=”wk-grid mb-3”>
        @foreach ($works as $work)
        @php $isCompleted = $work->status === App\Enums\WorkStatus::Completed; @endphp
        <div class=”wk-card {{ $isCompleted ? 'wk-card--done' : '' }}”>

                {{-- ── Badge strip ── --}}
                <div class=”wk-card__top”>
                    <span class=”badge {{ $work->status->badgeClass() }}”>{{ $work->status->label() }}</span>
                    @if($work->isOverdue() && !$isCompleted)
                        <span class=”badge badge-soft-danger”>Overdue</span>
                    @endif
                    <span class=”badge {{ $work->priority->badgeClass() }} ms-auto”>{{ $work->priority->label() }}</span>
                </div>

                {{-- ── Body ── --}}
                <div class=”wk-card__body”>
                    <h6 class=”wk-card__title”>
                        <a href=”{{ route('works.show', $work) }}”>{{ $work->title }}</a>
                    </h6>

                    <div class=”wk-card__info”>
                        @if($work->assignee)
                        <div class=”wk-card__info-row”>
                            <i class=”bi bi-person-fill”></i>
                            <span>{{ $work->assignee->name }}</span>
                        </div>
                        @endif

                        @if($work->project)
                        <div class=”wk-card__info-row”>
                            <i class=”bi bi-folder2-open”></i>
                            <span>{{ $work->project->name }}</span>
                        </div>
                        @endif

                        @if($work->project?->client)
                        <div class=”wk-card__info-row”>
                            <i class=”bi bi-person-vcard-fill”></i>
                            <span>{{ $work->project->client->name }}</span>
                        </div>
                        @endif

                        @if($work->project?->location)
                        <div class=”wk-card__info-row”>
                            <i class=”bi bi-geo-alt-fill”></i>
                            <span>{{ $work->project->location }}</span>
                        </div>
                        @endif

                        @if($work->due_date)
                        <div class=”wk-card__info-row {{ ($work->isOverdue() && !$isCompleted) ? 'wk-overdue' : '' }}”>
                            <i class=”bi bi-calendar3”></i>
                            <span>{{ $work->due_date->format('d M Y') }}</span>
                        </div>
                        @endif

                        @if($work->amount !== null)
                        <div class=”wk-card__info-row”>
                            <i class=”bi bi-currency-rupee”></i>
                            <span class=”fw-semibold”>₹{{ number_format((float)$work->amount, 2) }}</span>
                        </div>
                        @endif
                    </div>
                </div>

                {{-- ── Footer ── --}}
                <div class=”wk-card__footer”>
                    @can('update', $work)
                        <a href=”{{ route('works.edit', $work) }}” class=”btn btn-sm btn-outline-secondary wk-btn”>
                            <i class=”bi bi-pencil-fill me-1”></i>Edit
                        </a>
                        @if(!$isCompleted)
                            <form method=”post” action=”{{ route('works.status', $work) }}” class=”d-inline”>
                                @csrf @method('PATCH')
                                <input type=”hidden” name=”status” value=”completed” />
                                <button type=”submit” class=”btn btn-sm btn-success wk-btn”>
                                    <i class=”bi bi-check2 me-1”></i>Complete
                                </button>
                            </form>
                        @else
                            <form method=”post” action=”{{ route('works.status', $work) }}” class=”d-inline”>
                                @csrf @method('PATCH')
                                <input type=”hidden” name=”status” value=”pending” />
                                <button type=”submit” class=”btn btn-sm btn-outline-warning wk-btn”>
                                    <i class=”bi bi-arrow-counterclockwise me-1”></i>Reopen
                                </button>
                            </form>
                        @endif
                    @endcan
                    @cannot('update', $work)
                        <a href=”{{ route('works.show', $work) }}” class=”btn btn-sm btn-outline-secondary wk-btn”>
                            <i class=”bi bi-eye-fill me-1”></i>View
                        </a>
                    @endcannot
                    @can('delete', $work)
                        <form method=”post” action=”{{ route('works.destroy', $work) }}” class=”ms-auto”
                              onsubmit=”return confirm('Delete &quot;{{ addslashes($work->title) }}&quot;? This cannot be undone.')”>
                            @csrf @method('DELETE')
                            <button type=”submit” class=”wk-del-btn” title=”Delete”>
                                <i class=”bi bi-trash3-fill”></i>
                            </button>
                        </form>
                    @endcan
                </div>

            </div>
        @endforeach
    </div>

    {{-- Pagination --}}
    @if($works->hasPages())
        <div class=”d-flex justify-content-center mt-2”>
            {{ $works->withQueryString()->links() }}
        </div>
    @endif
@endif
{{-- Styles embedded directly — no @push/@stack dependency --}}
<style id="wk-styles">
/* Work grid – 4 cols desktop / 2 tablet / 1 mobile */
.wk-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1rem;margin-bottom:1.25rem}
@media(max-width:991.98px){.wk-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:575.98px){.wk-grid{grid-template-columns:repeat(1,minmax(0,1fr))}}
/* Card */
.wk-card{display:flex!important;flex-direction:column!important;background:#fff!important;border:1px solid #d1d5db!important;border-top:3px solid #1a3a5c!important;border-radius:10px!important;box-shadow:0 2px 8px rgba(0,0,0,.08)!important;overflow:hidden;transition:transform .15s,box-shadow .15s;height:100%}
.wk-card:hover{transform:translateY(-2px);box-shadow:0 6px 20px rgba(0,0,0,.12)!important}
.wk-card--done{border-top-color:#166534!important;opacity:.83}
/* Badge strip */
.wk-card__top{display:flex!important;align-items:center;gap:.3rem;padding:.5rem .85rem .4rem;background:#f9fafb;border-bottom:1px solid #f3f4f6;flex-wrap:wrap}
.wk-card__top .badge{font-size:.67rem;padding:.22em .58em}
/* Body */
.wk-card__body{padding:.7rem .85rem .55rem;flex:1}
.wk-card__title{font-size:.84rem;font-weight:700;color:#111827;margin-bottom:.45rem;line-height:1.35;text-transform:uppercase;letter-spacing:.02em;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.wk-card__title a{color:inherit;text-decoration:none}
.wk-card__title a:hover{color:#1a3a5c}
/* Info rows */
.wk-card__info{display:flex;flex-direction:column;gap:.22rem}
.wk-card__info-row{display:flex!important;align-items:center;gap:.38rem;font-size:.76rem;color:#4b5563;line-height:1.3;overflow:hidden}
.wk-card__info-row i{font-size:.7rem;color:#1a3a5c;flex-shrink:0;width:13px;text-align:center}
.wk-card__info-row span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.wk-overdue,.wk-overdue i{color:#dc2626!important}
/* Footer */
.wk-card__footer{display:flex!important;align-items:center;gap:.3rem;padding:.45rem .85rem;border-top:1px solid #e5e7eb;background:#f9fafb;flex-wrap:wrap}
.wk-btn{font-size:.73rem!important;padding:.18rem .52rem!important}
.wk-del-btn{color:#9ca3af;border:none;background:transparent;cursor:pointer;padding:.18rem .28rem;border-radius:5px;transition:color .12s,background .12s;line-height:1;font-size:.82rem}
.wk-del-btn:hover{color:#dc2626!important;background:#fff1f2}
</style>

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
})();
</script>
@endpush
@endsection
