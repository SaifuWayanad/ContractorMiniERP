@extends('layouts.app')

@section('title', 'Mark Attendance')

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1 small">
                <li class="breadcrumb-item"><a href="{{ route('site-worker-attendances.index') }}">SW Attendance</a></li>
                <li class="breadcrumb-item active">Mark</li>
            </ol>
        </nav>
        <h1 class="page-title mb-0">Mark Attendance</h1>
    </div>
</div>

{{-- Date picker --}}
<form method="get" action="{{ route('site-worker-attendances.mark') }}" class="mb-4">
    <div class="row g-2 align-items-end">
        <div class="col-auto">
            <label class="form-label fw-semibold small">Date</label>
            <input type="date" class="form-control form-control-sm" name="date" value="{{ $date }}" max="{{ today()->toDateString() }}" />
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary btn-sm">Load</button>
        </div>
        <div class="col-auto ms-auto">
            <a href="{{ route('site-worker-attendances.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-list-ul me-1"></i>View All Records
            </a>
        </div>
    </div>
</form>

@if($workers->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-hammer" title="No active site workers" message="Add active site workers before marking attendance." />
    </div>
@else
    <form method="post" action="{{ route('site-worker-attendances.store') }}" id="attForm">
        @csrf
        <input type="hidden" name="date" value="{{ $date }}" />

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span class="fw-semibold">{{ \Carbon\Carbon::parse($date)->format('l, d M Y') }}</span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="markAllPresent">All Present</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="markAllAbsent">All Absent</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Worker</th>
                            <th class="d-none d-md-table-cell text-end">Daily Rate</th>
                            <th style="min-width:160px">Status</th>
                            <th>Morning Time</th>
                            <th>Evening Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($workers as $i => $worker)
                        @php $att = $existing[$worker->id] ?? null; $st = $att?->status?->value ?? ''; @endphp
                        <tr>
                            <td>
                                <input type="hidden" name="att[{{ $i }}][worker_id]" value="{{ $worker->id }}" />
                                <span class="fw-semibold">{{ $worker->name }}</span>
                                @if($worker->trade)
                                    <div class="text-muted small">{{ $worker->trade }}</div>
                                @endif
                            </td>
                            <td class="d-none d-md-table-cell text-end">₹{{ number_format($worker->daily_rate, 2) }}</td>
                            <td>
                                <div class="cs-wrapper cs-sm" id="statusWrapper_{{ $i }}">
                                    <div class="cs-trigger @error('att.'.$i.'.status') is-invalid @enderror">
                                        <span class="cs-value {{ $st ? '' : 'cs-placeholder' }}">
                                            {{ $st ? match($st) { 'full' => 'Present', 'half' => 'Half Day', 'absent' => 'Absent', default => '— Select —' } : '— Select —' }}
                                        </span>
                                        <i class="bi bi-chevron-down cs-arrow"></i>
                                    </div>
                                    <div class="cs-panel">
                                        <div class="cs-list">
                                            <div class="cs-item" data-value="full">Present</div>
                                            <div class="cs-item" data-value="half">Half Day</div>
                                            <div class="cs-item" data-value="absent">Absent</div>
                                        </div>
                                    </div>
                                    <input type="hidden" name="att[{{ $i }}][status]" id="statusInput_{{ $i }}" value="{{ $st }}">
                                </div>
                            </td>
                            <td>
                                <input type="time" step="60" class="form-control form-control-sm att-time" data-index="{{ $i }}"
                                       name="att[{{ $i }}][morning_start]"
                                       value="{{ $att?->morning_start ?? '' }}"
                                       style="width:130px;cursor:pointer"
                                       onclick="this.showPicker?.()"
                                       {{ ! in_array($st, ['full','half']) ? 'disabled' : '' }}>
                            </td>
                            <td>
                                <input type="time" step="60" class="form-control form-control-sm att-time" data-index="{{ $i }}"
                                       name="att[{{ $i }}][evening_start]"
                                       value="{{ $att?->evening_start ?? '' }}"
                                       style="width:130px;cursor:pointer"
                                       onclick="this.showPicker?.()"
                                       {{ ! in_array($st, ['full','half']) ? 'disabled' : '' }}>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex justify-content-end gap-2">
                <a href="{{ route('site-worker-attendances.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Save Attendance</button>
            </div>
        </div>
    </form>
@endif

@push('scripts')
<script>
(function () {
    var statusMeta = [
        @foreach($workers as $i => $worker)
        { wrapperId: 'statusWrapper_{{ $i }}', inputId: 'statusInput_{{ $i }}', idx: {{ $i }} },
        @endforeach
    ];

    function toggleTimes(idx, val) {
        var show = val === 'full' || val === 'half';
        document.querySelectorAll('.att-time[data-index="{{ 0 }}"'.replace('0', idx)).forEach(function (t) {
            t.disabled = !show;
            if (!show) t.value = '';
        });
    }

    // Workaround: querySelectorAll with dynamic attribute
    function setTimesForIndex(idx, val) {
        var show = val === 'full' || val === 'half';
        document.querySelectorAll('.att-time[data-index="' + idx + '"]').forEach(function (t) {
            t.disabled = !show;
            if (!show) t.value = '';
        });
    }

    statusMeta.forEach(function (meta) {
        var cs   = new CustomSelect(meta.wrapperId);
        var inp  = document.getElementById(meta.inputId);
        var orig = cs._select.bind(cs);
        cs._select = function (v, l) {
            orig(v, l);
            inp.value = v;
            setTimesForIndex(meta.idx, v);
        };
    });

    // Fix custom select panels inside overflow-hidden table
    document.querySelectorAll('.cs-wrapper').forEach(function (wrapper) {
        var panel = wrapper.querySelector('.cs-panel');
        if (!panel) return;
        new MutationObserver(function () {
            if (wrapper.classList.contains('open')) {
                var rect = wrapper.getBoundingClientRect();
                panel.style.cssText = 'position:fixed!important;top:' + (rect.bottom + 2) + 'px;left:' + rect.left + 'px;right:auto;width:' + Math.max(rect.width, 160) + 'px;z-index:9999';
            } else {
                panel.style.cssText = '';
            }
        }).observe(wrapper, { attributes: true, attributeFilter: ['class'] });
    });

    // Bulk actions
    function bulkSet(val, label) {
        statusMeta.forEach(function (meta) {
            var cs  = new CustomSelect(meta.wrapperId);
            var inp = document.getElementById(meta.inputId);
            cs._select(val, label);
            inp.value = val;
            setTimesForIndex(meta.idx, val);
        });
    }

    document.getElementById('markAllPresent').addEventListener('click', function () { bulkSet('full', 'Present'); });
    document.getElementById('markAllAbsent').addEventListener('click', function () { bulkSet('absent', 'Absent'); });
})();
</script>
@endpush
@endsection
