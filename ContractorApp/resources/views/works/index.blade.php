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

@if ($works->isEmpty())
    <div class=”card”>
        <x-empty-state icon=”bi-list-check” title=”No works found” message=”You haven't added any works yet.” />
    </div>
@else
    <div class=”row g-4 mb-3”>
        @foreach ($works as $work)
        @php $isCompleted = $work->status === App\Enums\WorkStatus::Completed; @endphp
        <div class=”col-12 col-md-6 col-lg-4”>
            <div class=”wk-card {{ $isCompleted ? 'wk-card--done' : '' }}”>

                {{-- ── Header ── --}}
                <div class=”wk-card__hdr”>
                    <div class=”wk-card__icon-wrap”>
                        <i class=”bi bi-list-check”></i>
                    </div>
                    <div class=”wk-card__hdr-badges”>
                        <span class=”badge {{ $work->status->badgeClass() }}”>{{ $work->status->label() }}</span>
                        <span class=”badge {{ $work->priority->badgeClass() }}”>{{ $work->priority->label() }}</span>
                    </div>
                </div>

                {{-- ── Body ── --}}
                <div class=”wk-card__body”>
                    <h6 class=”wk-card__title”>
                        <a href=”{{ route('works.show', $work) }}”>{{ $work->title }}</a>
                    </h6>

                    <div class=”wk-card__info”>
                        @if($work->project?->client)
                        <div class=”wk-card__info-row”>
                            <i class=”bi bi-person-vcard-fill”></i>
                            <span>{{ $work->project->client->name }}</span>
                        </div>
                        @endif

                        @if($work->project)
                        <div class=”wk-card__info-row”>
                            <i class=”bi bi-folder2-open”></i>
                            <span>{{ $work->project->name }}</span>
                        </div>
                        @endif

                        @if($work->project?->location)
                        <div class=”wk-card__info-row”>
                            <i class=”bi bi-geo-alt-fill”></i>
                            <span>{{ $work->project->location }}</span>
                        </div>
                        @endif

                        @if($work->due_date)
                        <div class=”wk-card__info-row {{ ($work->isOverdue() && !$isCompleted) ? 'text-danger' : '' }}”>
                            <i class=”bi bi-calendar-event-fill”></i>
                            <span>{{ $work->due_date->format('d M Y') }}</span>
                            @if($work->isOverdue() && !$isCompleted)
                                <span class=”badge badge-soft-danger ms-1”>Overdue</span>
                            @endif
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
                    <div class=”wk-card__actions”>
                        @can('update', $work)
                            <a href=”{{ route('works.edit', $work) }}” class=”btn btn-sm btn-outline-secondary wk-btn” title=”Edit”>
                                <i class=”bi bi-pencil-fill me-1”></i>Edit
                            </a>
                            @if(!$isCompleted)
                                <form method=”post” action=”{{ route('works.status', $work) }}” class=”d-inline”>
                                    @csrf @method('PATCH')
                                    <input type=”hidden” name=”status” value=”completed” />
                                    <button type=”submit” class=”btn btn-sm btn-success wk-btn” title=”Mark complete”>
                                        <i class=”bi bi-check2-circle me-1”></i>Complete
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
                    </div>
                    @can('delete', $work)
                        <form method=”post” action=”{{ route('works.destroy', $work) }}”
                              onsubmit=”return confirm('Delete &quot;{{ addslashes($work->title) }}&quot;? This cannot be undone.')”>
                            @csrf @method('DELETE')
                            <button type=”submit” class=”btn btn-sm btn-icon text-danger wk-del-btn” title=”Delete”>
                                <i class=”bi bi-trash3-fill”></i>
                            </button>
                        </form>
                    @endcan
                </div>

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
@push('styles')
<style>
.wk-card{display:flex;flex-direction:column;background:#fff;border:1px solid #e2e8f0;border-radius:10px;box-shadow:0 2px 8px rgba(0,0,0,.07);overflow:hidden;transition:transform .15s,box-shadow .15s;height:100%}
.wk-card:hover{transform:translateY(-3px);box-shadow:0 6px 18px rgba(0,0,0,.12)}
.wk-card--done{opacity:.8}
.wk-card__hdr{background:linear-gradient(135deg,#1a3a5c 0%,#2a5298 100%);padding:1.1rem 1.1rem .9rem;display:flex;align-items:center;justify-content:space-between;gap:.75rem}
.wk-card--done .wk-card__hdr{background:linear-gradient(135deg,#14532d 0%,#166534 100%)}
.wk-card__icon-wrap{width:44px;height:44px;border-radius:10px;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center;flex-shrink:0}
.wk-card__icon-wrap i{font-size:1.5rem;color:#fff}
.wk-card__hdr-badges{display:flex;flex-wrap:wrap;gap:.35rem;justify-content:flex-end}
.wk-card__hdr-badges .badge{font-size:.7rem;padding:.28em .65em}
.wk-card__body{padding:1rem 1.1rem .75rem;flex:1}
.wk-card__title{font-size:.925rem;font-weight:700;color:#1e293b;margin-bottom:.65rem;line-height:1.35;text-transform:uppercase;letter-spacing:.025em}
.wk-card__title a{color:inherit;text-decoration:none}
.wk-card__title a:hover{color:#1a3a5c}
.wk-card__info{display:flex;flex-direction:column;gap:.3rem}
.wk-card__info-row{display:flex;align-items:center;gap:.45rem;font-size:.8rem;color:#475569;line-height:1.3}
.wk-card__info-row i{font-size:.78rem;color:#1a3a5c;flex-shrink:0;width:14px;text-align:center}
.wk-card__info-row.text-danger,.wk-card__info-row.text-danger i{color:#ef4444!important}
.wk-card__footer{display:flex;align-items:center;justify-content:space-between;gap:.5rem;padding:.65rem 1.1rem;border-top:1px solid #e2e8f0;background:#f8fafc}
.wk-card__actions{display:flex;align-items:center;gap:.4rem;flex-wrap:wrap}
.wk-btn{font-size:.78rem!important;padding:.26rem .65rem!important}
.wk-del-btn{color:#94a3b8;transition:color .15s;padding:.25rem .4rem;border-radius:6px;border:none;background:transparent;cursor:pointer}
.wk-del-btn:hover{color:#ef4444!important;background:#fff1f2}
@media(max-width:767.98px){.wk-card__hdr{padding:.9rem}.wk-card__icon-wrap{width:38px;height:38px}.wk-card__icon-wrap i{font-size:1.3rem}.wk-card__body{padding:.85rem}.wk-card__title{font-size:.85rem}.wk-card__footer{padding:.55rem .85rem}}
</style>
@endpush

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
