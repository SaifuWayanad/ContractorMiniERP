@extends('layouts.app')

@section('title', 'Mark Attendance')

@push('styles')
<style>
.att-week-nav { gap:.5rem; }
.att-grid { font-size:.85rem; }
.att-grid thead th { background:#f8f9fa; font-weight:600; text-align:center; white-space:nowrap; padding:.4rem .5rem; }
.att-grid thead th.col-name { text-align:left; min-width:140px; }
.att-grid tbody td { padding:.35rem .4rem; vertical-align:middle; }
.att-grid tbody td.col-no { text-align:center; color:#6c757d; width:36px; }
.att-grid tbody td.col-name { font-weight:500; }
.att-grid tbody td.col-day { text-align:center; width:52px; }
.att-grid tbody td.col-wd,
.att-grid tbody td.col-wages,
.att-grid tbody td.col-charge { text-align:right; white-space:nowrap; }
.att-grid tbody td.col-wd { font-weight:600; min-width:48px; }
.att-grid tbody td.col-wages { color:#6c757d; min-width:72px; }
.att-grid tbody td.col-charge { font-weight:600; color:#0d6efd; min-width:80px; }

/* Day unit cell */
.unit-cell {
    display:inline-flex; align-items:center; justify-content:center;
    width:38px; height:32px; border-radius:6px; cursor:pointer;
    border:1.5px solid #dee2e6; font-weight:600; font-size:.8rem;
    user-select:none; transition:background .15s,border-color .15s,color .15s;
}
.unit-cell[data-val="0"]   { background:#f8f9fa; color:#adb5bd; border-color:#dee2e6; }
.unit-cell[data-val="0.5"] { background:#fff3cd; color:#856404; border-color:#ffc107; }
.unit-cell[data-val="1"]   { background:#d1e7dd; color:#0f5132; border-color:#198754; }
.unit-cell[data-val="1.5"] { background:#cff4fc; color:#055160; border-color:#0dcaf0; }
.unit-cell[data-val="2"]   { background:#0d6efd; color:#fff;    border-color:#0d6efd; }
.unit-cell:hover            { filter:brightness(.93); }

/* Today column highlight */
.att-grid thead th.col-today { background:#e8f4fd; color:#0d6efd; }
.att-grid tbody td.col-today .unit-cell { border-width:2px; }

/* Future date — grayed out */
.unit-cell.future { opacity:.4; pointer-events:none; cursor:default; }

/* Totals footer */
.att-grid tfoot td { font-weight:600; background:#f0f4ff; padding:.4rem .4rem; text-align:right; }
.att-grid tfoot td.col-no, .att-grid tfoot td.col-name { text-align:left; }
.att-grid tfoot td.col-day { text-align:center; }
</style>
@endpush

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1 small">
                <li class="breadcrumb-item"><a href="{{ route('site-worker-attendances.index') }}">Site Workers Attendance</a></li>
                <li class="breadcrumb-item active">Mark</li>
            </ol>
        </nav>
        <h1 class="page-title mb-0">Mark Attendance</h1>
    </div>
    <a href="{{ route('site-worker-attendances.index') }}" class="btn btn-outline-secondary btn-sm align-self-center">
        <i class="bi bi-list-ul me-1"></i>View All Records
    </a>
</div>

{{-- Week navigator --}}
<div class="d-flex align-items-center att-week-nav mb-4 flex-wrap">
    <a href="{{ route('site-worker-attendances.mark', ['week_start' => $weekStart->copy()->subWeek()->toDateString()]) }}"
       class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-chevron-left"></i>
    </a>
    <div class="card px-3 py-2 mx-1" style="min-width:260px;text-align:center;">
        <div class="fw-semibold">
            {{ $weekStart->format('d M') }} – {{ $weekEnd->format('d M Y') }}
        </div>
        <div class="text-muted small">Week {{ $weekStart->weekOfYear }}</div>
    </div>
    <a href="{{ route('site-worker-attendances.mark', ['week_start' => $weekStart->copy()->addWeek()->toDateString()]) }}"
       class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-chevron-right"></i>
    </a>
    {{-- Jump to specific week --}}
    <form method="get" action="{{ route('site-worker-attendances.mark') }}" class="d-flex align-items-end ms-2 gap-1">
        <div>
            <label class="form-label fw-semibold small mb-1">Go to week of</label>
            <input type="date" name="week_start" class="form-control form-control-sm" value="{{ $weekStart->toDateString() }}" />
        </div>
        <button type="submit" class="btn btn-outline-secondary btn-sm">Go</button>
    </form>
</div>

@if($workers->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-hammer" title="No active site workers" message="Add active site workers before marking attendance." />
    </div>
@else
@php
    $today    = today()->toDateString();
    $units    = [0, 0.5, 1, 1.5, 2];
    $dayNames = ['S','M','T','W','T','F','S'];
@endphp

<form method="post" action="{{ route('site-worker-attendances.store') }}" id="attForm">
    @csrf
    <input type="hidden" name="week_start" value="{{ $weekStart->toDateString() }}" />

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="fw-semibold text-uppercase tracking-wide" style="letter-spacing:.05em;">
                {{ strtoupper($weekStart->format('d')) }}–{{ strtoupper($weekEnd->format('d M Y')) }}
            </span>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-success btn-sm" id="markAllPresent">All Present (1)</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="markAllAbsent">All Absent (0)</button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered att-grid mb-0">
                <thead>
                    <tr>
                        <th class="col-no">#</th>
                        <th class="col-name">NAME</th>
                        @foreach($days as $day)
                        <th class="col-day {{ $day->toDateString() === $today ? 'col-today' : '' }}">
                            {{ $dayNames[$day->dayOfWeek] }}<br>
                            <small class="fw-normal text-muted">{{ $day->format('d') }}</small>
                        </th>
                        @endforeach
                        <th style="min-width:50px;text-align:right;">W/D</th>
                        <th style="min-width:80px;text-align:right;">WAGES</th>
                        <th style="min-width:90px;text-align:right;">CHARGE</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($workers as $i => $worker)
                    @php
                        $workerAtt = $existing[$worker->id] ?? collect();
                    @endphp
                    <tr data-worker="{{ $i }}" data-rate="{{ (float)$worker->daily_rate }}">
                        <td class="col-no">{{ $i + 1 }}</td>
                        <td class="col-name">
                            <input type="hidden" name="att[{{ $i }}][worker_id]" value="{{ $worker->id }}" />
                            {{ $worker->name }}
                            @if($worker->trade)
                                <div class="text-muted small">{{ $worker->trade }}</div>
                            @endif
                        </td>
                        @foreach($days as $day)
                        @php
                            $ds   = $day->toDateString();
                            $rec  = $workerAtt[$ds] ?? null;
                            $val  = $rec ? (float)$rec->effectiveUnits() : 0;
                            $isFuture = $ds > $today;
                        @endphp
                        <td class="col-day {{ $ds === $today ? 'col-today' : '' }}">
                            <input type="hidden" name="att[{{ $i }}][days][{{ $ds }}]" value="{{ $val }}" class="unit-input" />
                            <span class="unit-cell {{ $isFuture ? 'future' : '' }}" data-val="{{ $val }}" data-worker="{{ $i }}" title="{{ $day->format('D d M') }}">
                                {{ $val > 0 ? rtrim(rtrim(number_format($val, 1),'0'),'.') : '' }}
                            </span>
                        </td>
                        @endforeach
                        <td class="col-wd"><span class="wd-total">0</span></td>
                        <td class="col-wages">₹{{ number_format($worker->daily_rate, 0) }}</td>
                        <td class="col-charge">₹<span class="charge-total">0</span></td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr id="footRow">
                        <td class="col-no"></td>
                        <td class="col-name fw-semibold">TOTALS</td>
                        @foreach($days as $day)
                        <td class="col-day" id="dayTotal_{{ $loop->index }}">0</td>
                        @endforeach
                        <td id="footWd" style="text-align:right;"></td>
                        <td></td>
                        <td id="footCharge" style="text-align:right;font-weight:600;color:#0d6efd;"></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        {{-- Legend --}}
        <div class="px-3 py-2 border-top d-flex flex-wrap gap-3 align-items-center" style="font-size:.78rem;">
            <span class="text-muted fw-semibold">UNITS:</span>
            @foreach([0 => 'Absent', 0.5 => 'Half', 1 => '1 Day', 1.5 => '1½ Days', 2 => '2 Days'] as $v => $label)
            <span class="unit-cell" data-val="{{ $v }}" style="cursor:default;width:auto;padding:0 8px;">
                {{ $v > 0 ? $v : '—' }} <span class="fw-normal ms-1">{{ $label }}</span>
            </span>
            @endforeach
            <span class="text-muted ms-2">Click a cell to cycle through values</span>
        </div>

        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('site-worker-attendances.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Save Week</button>
        </div>
    </div>
</form>
@endif
@endsection

@push('scripts')
<script>
(function () {
    var UNITS = [0, 0.5, 1, 1.5, 2];
    var DAYS  = {{ count($days) }};

    function formatVal(v) {
        if (v === 0) return '';
        // e.g. 0.5 → "0.5", 1 → "1", 1.5 → "1.5", 2 → "2"
        return String(parseFloat(v.toFixed(1)));
    }

    function recalcRow(workerIdx) {
        var row     = document.querySelector('tr[data-worker="' + workerIdx + '"]');
        if (!row) return;
        var rate    = parseFloat(row.dataset.rate) || 0;
        var inputs  = row.querySelectorAll('.unit-input');
        var sum     = 0;
        inputs.forEach(function (inp) { sum += parseFloat(inp.value) || 0; });
        row.querySelector('.wd-total').textContent   = formatVal(sum) || '0';
        row.querySelector('.charge-total').textContent = (sum * rate).toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    function recalcFooter() {
        var rows    = document.querySelectorAll('tbody tr[data-worker]');
        var dayTotals = new Array(DAYS).fill(0);
        var totalWd = 0, totalCharge = 0;

        rows.forEach(function (row) {
            var rate   = parseFloat(row.dataset.rate) || 0;
            var inputs = row.querySelectorAll('.unit-input');
            var rowSum = 0;
            inputs.forEach(function (inp, di) {
                var v = parseFloat(inp.value) || 0;
                dayTotals[di] += v;
                rowSum += v;
            });
            totalWd     += rowSum;
            totalCharge += rowSum * rate;
        });

        for (var d = 0; d < DAYS; d++) {
            var el = document.getElementById('dayTotal_' + d);
            if (el) el.textContent = dayTotals[d] > 0 ? formatVal(dayTotals[d]) : '';
        }
        var wdEl = document.getElementById('footWd');
        var chEl = document.getElementById('footCharge');
        if (wdEl) wdEl.textContent = totalWd > 0 ? formatVal(totalWd) : '';
        if (chEl) chEl.textContent = totalCharge > 0 ? '₹' + totalCharge.toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ',') : '';
    }

    function setCell(cell, newVal) {
        cell.dataset.val = newVal;
        cell.textContent = formatVal(newVal);
        // Update hidden input
        var td    = cell.closest('td');
        var input = td.querySelector('.unit-input');
        if (input) input.value = newVal;
        // Recalc
        var workerIdx = cell.dataset.worker;
        recalcRow(workerIdx);
        recalcFooter();
    }

    // Click to cycle
    document.querySelectorAll('.unit-cell:not(.future)').forEach(function (cell) {
        if (!cell.dataset.worker) return; // skip legend cells
        cell.addEventListener('click', function () {
            var cur  = parseFloat(cell.dataset.val) || 0;
            var idx  = UNITS.indexOf(cur);
            var next = UNITS[(idx + 1) % UNITS.length];
            setCell(cell, next);
        });
    });

    // Bulk
    document.getElementById('markAllPresent').addEventListener('click', function () {
        document.querySelectorAll('.unit-cell:not(.future)[data-worker]').forEach(function (cell) {
            setCell(cell, 1);
        });
    });
    document.getElementById('markAllAbsent').addEventListener('click', function () {
        document.querySelectorAll('.unit-cell:not(.future)[data-worker]').forEach(function (cell) {
            setCell(cell, 0);
        });
    });

    // Initial recalc for existing data
    var workerCount = {{ $workers->count() }};
    for (var w = 0; w < workerCount; w++) { recalcRow(w); }
    recalcFooter();
})();
</script>
@endpush
