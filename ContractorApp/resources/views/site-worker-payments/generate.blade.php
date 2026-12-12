@extends('layouts.app')

@section('title', 'Generate Payments')

@push('styles')
<style>
/* Unit cell — matches mark attendance page */
.unit-cell {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 38px;
    border-radius: 8px;
    border: 1.5px solid #dee2e6;
    font-weight: 700;
    font-size: .88rem;
    user-select: none;
}
.unit-cell[data-val="0"]   { background: #f8f9fa; color: #adb5bd; border-color: #dee2e6; }
.unit-cell[data-val="0.5"] { background: #fff3cd; color: #856404; border-color: #ffc107; }
.unit-cell[data-val="1"]   { background: #d1e7dd; color: #0f5132; border-color: #198754; }
.unit-cell[data-val="1.5"] { background: #cff4fc; color: #055160; border-color: #0dcaf0; }
.unit-cell[data-val="2"]   { background: #0d6efd; color: #fff;    border-color: #0d6efd; }
.unit-cell[data-val="–"]   { background: #f8f9fa; color: #dee2e6; border-color: #dee2e6; }

/* Attendance grid inside expanded row */
.att-mini {
    border-collapse: separate;
    border-spacing: 0;
}
.att-mini thead th {
    background: #fff;
    color: #374151;
    font-weight: 600;
    text-align: center;
    white-space: nowrap;
    padding: .55rem .75rem;
    font-size: .8rem;
    letter-spacing: .03em;
    border: 1px solid #e2e8f0;
}
.att-mini thead th.col-today   { background: #eff6ff; color: #2563eb; }
.att-mini tbody td {
    padding: .55rem .75rem;
    text-align: center;
    vertical-align: middle;
    background: #fff;
    border-bottom: 1px solid #e2e8f0;
    border-right: 1px solid #e2e8f0;
}
.att-mini tbody td:first-child { border-left: 1px solid #e2e8f0; }
.att-mini tbody td.col-today   { background: #eff6ff; }
.att-mini .col-summary { background: #f8fafc; font-weight: 700; }

/* Expand container */
.expand-detail > td { padding: 0 !important; }
.expand-inner {
    padding: 1.25rem 1.5rem;
    background: #f8fafc;
    border-top: 2px solid #1a3a5c;
}
.expand-title {
    font-size: .7rem;
    font-weight: 700;
    letter-spacing: .08em;
    color: #1a3a5c;
    text-transform: uppercase;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: .5rem;
}
.expand-title::after {
    content: '';
    flex: 1;
    height: 1px;
    background: #e2e8f0;
}

/* Legend pills */
.legend-pill {
    display: inline-flex;
    align-items: center;
    gap: .3rem;
    font-size: .75rem;
    color: #64748b;
}
.legend-swatch {
    width: 14px;
    height: 14px;
    border-radius: 3px;
    border: 1.5px solid;
    display: inline-block;
}
</style>
@endpush

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1 small">
                <li class="breadcrumb-item"><a href="{{ route('site-worker-payments.index') }}">Site Worker Payments</a></li>
                <li class="breadcrumb-item active">Generate</li>
            </ol>
        </nav>
        <h1 class="page-title mb-0">Generate Weekly Payments</h1>
    </div>
</div>

{{-- Period selector --}}
<form method="get" action="{{ route('site-worker-payments.generate') }}" class="mb-4">
    <div class="row g-2 align-items-end">
        <div class="col-auto">
            <label class="form-label fw-semibold small">Period Start</label>
            <input type="date" class="form-control form-control-sm" name="period_start" value="{{ $periodStart }}" />
        </div>
        <div class="col-auto">
            <label class="form-label fw-semibold small">Period End</label>
            <input type="date" class="form-control form-control-sm" name="period_end" value="{{ $periodEnd }}" />
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary btn-sm">Load Summary</button>
        </div>
    </div>
</form>

@if($summaries->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-hammer" title="No active site workers" message="Add active site workers before generating payment records." />
    </div>
@else

@php
    $periodDays = \Carbon\CarbonPeriod::create($periodStart, $periodEnd)->toArray();
    $dayAbbr    = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
    $today      = today()->toDateString();
@endphp

<form method="post" action="{{ route('site-worker-payments.store') }}">
    @csrf
    <input type="hidden" name="period_start" value="{{ $periodStart }}" />
    <input type="hidden" name="period_end" value="{{ $periodEnd }}" />

    <div class="card mb-3">
        <div class="card-header fw-semibold">
            Payment Summary — {{ \Carbon\Carbon::parse($periodStart)->format('d M') }} to {{ \Carbon\Carbon::parse($periodEnd)->format('d M Y') }}
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="payTable">
                <thead>
                    <tr>
                        <th style="width:40px">
                            <input type="checkbox" id="selectAll" class="form-check-input" checked />
                        </th>
                        <th>Worker</th>
                        <th class="d-none d-md-table-cell text-end">Rate/Day</th>
                        <th class="text-end" style="min-width:120px">Total (₹)</th>
                        <th>Status</th>
                        <th style="width:44px"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($summaries as $i => $row)
                    {{-- ── Main row ── --}}
                    <tr class="{{ $row['existing_payment'] ? 'table-secondary' : '' }}">
                        <td>
                            <input type="hidden" name="workers[{{ $i }}][worker_id]" value="{{ $row['worker']->id }}" />
                            <input type="checkbox" class="form-check-input row-check"
                                name="workers[{{ $i }}][include]"
                                value="1"
                                {{ $row['total_amount'] > 0 ? 'checked' : '' }} />
                        </td>
                        <td class="fw-semibold">
                            {{ $row['worker']->name }}
                            @if($row['worker']->trade)
                                <div class="text-muted small">{{ $row['worker']->trade }}</div>
                            @endif
                        </td>
                        <td class="d-none d-md-table-cell text-end">₹{{ number_format($row['worker']->daily_rate, 2) }}</td>
                        <td class="text-end">
                            <input type="number" step="0.01" min="0"
                                   name="workers[{{ $i }}][amount]"
                                   class="form-control form-control-sm text-end row-amount"
                                   value="{{ number_format($row['existing_payment'] ? $row['existing_payment']->total_amount : $row['total_amount'], 2, '.', '') }}"
                                   style="max-width:110px;margin-left:auto" />
                        </td>
                        <td>
                            @if($row['existing_payment'])
                                <span class="badge {{ $row['existing_payment']->status->badgeClass() }}">
                                    {{ $row['existing_payment']->status->label() }}
                                </span>
                                <div class="text-muted small">Already generated</div>
                            @elseif($row['total_amount'] == 0)
                                <span class="badge badge-soft-secondary">No attendance</span>
                            @else
                                <span class="badge badge-soft-success">Ready</span>
                            @endif
                        </td>
                        <td class="text-center">
                            <button type="button"
                                    class="btn btn-icon btn-sm expand-toggle"
                                    data-target="detail-{{ $i }}"
                                    title="View attendance breakdown">
                                <i class="bi bi-chevron-down"></i>
                            </button>
                        </td>
                    </tr>

                    {{-- ── Expandable attendance grid ── --}}
                    <tr id="detail-{{ $i }}" class="expand-detail" style="display:none;">
                        <td colspan="6">
                            <div class="expand-inner">
                                <div class="expand-title">
                                    <i class="bi bi-calendar3-week"></i>
                                    Weekly Attendance — {{ $row['worker']->name }}
                                </div>
                                @php
                                    $byDate = $row['daily_records']->keyBy(fn($r) => $r->date->toDateString());
                                @endphp
                                <div class="table-responsive mb-3">
                                    <table class="att-mini" style="width:auto;">
                                        <thead>
                                            <tr>
                                                @foreach($periodDays as $day)
                                                <th class="{{ $day->toDateString() === $today ? 'col-today' : '' }}"
                                                    style="min-width:64px;">
                                                    {{ $dayAbbr[$day->dayOfWeek] }}<br>
                                                    <span style="font-weight:400;font-size:.72rem;opacity:.8;">{{ $day->format('d M') }}</span>
                                                </th>
                                                @endforeach
                                                <th style="min-width:56px;text-align:right;">W/D</th>
                                                <th style="min-width:90px;text-align:right;">Wages</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                @foreach($periodDays as $day)
                                                @php
                                                    $ds  = $day->toDateString();
                                                    $rec = $byDate[$ds] ?? null;
                                                    $val = $rec ? $rec->effectiveUnits() : null;
                                                    $displayVal = $val !== null
                                                        ? ($val > 0 ? rtrim(rtrim(number_format($val, 1), '0'), '.') : '0')
                                                        : '–';
                                                    $cellVal = $val !== null ? (string)$val : '–';
                                                @endphp
                                                <td class="{{ $day->toDateString() === $today ? 'col-today' : '' }}">
                                                    <span class="unit-cell" data-val="{{ $cellVal }}" style="cursor:default;">
                                                        {{ $displayVal }}
                                                    </span>
                                                </td>
                                                @endforeach
                                                <td class="col-summary text-end" style="font-size:1rem;color:#1a3a5c;">
                                                    {{ rtrim(rtrim(number_format($row['payable_days'], 1), '0'), '.') }}
                                                </td>
                                                <td class="col-summary text-end" style="font-size:.95rem;color:#0d6efd;">
                                                    ₹{{ number_format($row['total_amount'], 0) }}
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                {{-- Legend --}}
                                <div class="d-flex flex-wrap gap-3 align-items-center">
                                    @foreach([
                                        ['–',  '#f8f9fa', '#dee2e6', 'Not marked'],
                                        ['0',  '#f8f9fa', '#dee2e6', 'Absent'],
                                        ['0.5','#fff3cd', '#ffc107', 'Half Day'],
                                        ['1',  '#d1e7dd', '#198754', 'Full Day'],
                                        ['1.5','#cff4fc', '#0dcaf0', '1½ Days'],
                                        ['2',  '#0d6efd', '#0d6efd', '2 Days'],
                                    ] as [$v, $bg, $bc, $lbl])
                                    <span class="legend-pill">
                                        <span class="legend-swatch" style="background:{{ $bg }};border-color:{{ $bc }};"></span>
                                        {{ $lbl }}
                                    </span>
                                    @endforeach
                                </div>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="fw-semibold table-light">
                        <td colspan="3" class="text-end d-none d-md-table-cell">Grand Total:</td>
                        <td colspan="2" class="text-end d-table-cell d-md-none">Grand Total:</td>
                        <td class="text-end">
                            <input type="number" step="0.01" min="0"
                                   id="grandTotal"
                                   class="form-control form-control-sm text-end fw-bold"
                                   value="{{ number_format($summaries->sum(fn($r) => $r['existing_payment'] ? (float)$r['existing_payment']->total_amount : (float)$r['total_amount']), 2, '.', '') }}"
                                   style="max-width:120px;margin-left:auto;background:#fffbe6;border-color:#f59e0b" />
                        </td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Payment Date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" name="payment_date" value="{{ today()->toDateString() }}" required />
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Payment Method</label>
                    <select class="form-select" name="payment_method">
                        <option value="">— Select —</option>
                        @foreach($paymentMethods as $pm)
                            <option value="{{ $pm }}">{{ $pm }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Reference Number</label>
                    <input type="text" class="form-control" name="reference_number" maxlength="80" />
                </div>
                <div class="col-md-12">
                    <label class="form-label fw-semibold">Notes</label>
                    <textarea class="form-control" name="notes" rows="2" maxlength="2000"></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i>Record Payments as Paid</button>
        <a href="{{ route('site-worker-payments.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>
@endif

@push('scripts')
<script>
(function () {
    // Grand total recalc
    var selectAll    = document.getElementById('selectAll');
    var grandTotalEl = document.getElementById('grandTotal');
    if (selectAll) {
        var checkboxes   = document.querySelectorAll('.row-check:not(:disabled)');
        var amountInputs = document.querySelectorAll('.row-amount');

        function recalcGrand() {
            var total = 0;
            amountInputs.forEach(function (inp) {
                var row = inp.closest('tr');
                var cb  = row ? row.querySelector('.row-check') : null;
                if (!cb || cb.checked) total += parseFloat(inp.value) || 0;
            });
            if (grandTotalEl) grandTotalEl.value = total.toFixed(2);
        }

        selectAll.addEventListener('change', function () {
            checkboxes.forEach(function (c) { c.checked = selectAll.checked; });
            recalcGrand();
        });
        checkboxes.forEach(function (c) {
            c.addEventListener('change', function () {
                selectAll.checked = Array.from(checkboxes).every(function (x) { return x.checked; });
                recalcGrand();
            });
        });
        amountInputs.forEach(function (inp) { inp.addEventListener('input', recalcGrand); });
    }

    // Expand / collapse attendance rows
    document.querySelectorAll('.expand-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var detail = document.getElementById(btn.getAttribute('data-target'));
            var icon   = btn.querySelector('i');
            if (!detail) return;
            var open = detail.style.display !== 'none';
            detail.style.display = open ? 'none' : 'table-row';
            icon.className = open ? 'bi bi-chevron-down' : 'bi bi-chevron-up';
        });
    });
})();
</script>
@endpush
@endsection
