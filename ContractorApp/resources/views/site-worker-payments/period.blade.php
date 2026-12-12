@extends('layouts.app')

@section('title', 'Payment Period Details')

@push('styles')
<style>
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

.att-mini { border-collapse: separate; border-spacing: 0; }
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
.att-mini thead th.col-today { background: #eff6ff; color: #2563eb; }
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
.expand-title::after { content: ''; flex: 1; height: 1px; background: #e2e8f0; }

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
@php
    $start      = \Carbon\Carbon::parse($periodStart);
    $end        = \Carbon\Carbon::parse($periodEnd);
    $label      = $start->format('d M') . ' – ' . $end->format('d M Y');
    $dayAbbr    = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
    $today      = today()->toDateString();
    $totalAmt   = $payments->sum('total_amount');
    $firstPay   = $payments->first();
@endphp

<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1 small">
                <li class="breadcrumb-item"><a href="{{ route('site-worker-payments.index') }}">Site Worker Payments</a></li>
                <li class="breadcrumb-item active">{{ $label }}</li>
            </ol>
        </nav>
        <h1 class="page-title mb-0">{{ $label }}</h1>
    </div>
    @can('delete', $firstPay)
        <form method="post"
              action="{{ route('site-worker-payments.destroy-period') }}"
              data-confirm="Delete all {{ $payments->count() }} payment record(s) for {{ $label }}? This cannot be undone."
              data-confirm-title="Delete payment period?"
              data-confirm-variant="danger">
            @csrf @method('DELETE')
            <input type="hidden" name="period_start" value="{{ $periodStart }}" />
            <input type="hidden" name="period_end" value="{{ $periodEnd }}" />
            <button type="submit" class="btn btn-outline-danger btn-sm">
                <i class="bi bi-trash me-1"></i>Delete Period
            </button>
        </form>
    @endcan
</div>

{{-- Summary cards --}}
<div class="row g-3 mb-3">
    <div class="col-sm-4">
        <div class="card text-center py-3">
            <div class="fs-4 fw-bold text-primary">{{ $payments->count() }}</div>
            <div class="text-muted small">Workers Paid</div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="card text-center py-3">
            <div class="fs-4 fw-bold text-success">₹{{ number_format($totalAmt, 2) }}</div>
            <div class="text-muted small">Total Amount</div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="card text-center py-3">
            <div class="fs-6 fw-semibold">{{ $firstPay?->payment_date?->format('d M Y') ?? '—' }}</div>
            <div class="text-muted small">{{ $firstPay?->payment_method ?: 'Payment Date' }}</div>
        </div>
    </div>
</div>

{{-- Workers table with expandable attendance --}}
<div class="card mb-3">
    <div class="card-header fw-semibold">
        Payment Summary — {{ $label }}
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Worker</th>
                    <th class="d-none d-md-table-cell text-end">Rate/Day</th>
                    <th class="d-none d-md-table-cell text-center">Days</th>
                    <th class="text-end">Amount</th>
                    <th style="width:44px"></th>
                </tr>
            </thead>
            <tbody>
                @foreach($payments as $i => $payment)
                @php
                    $workerAtt = $attendances->get($payment->site_worker_id, collect());
                    $payable   = $workerAtt->sum(fn($r) => $r->effectiveUnits());
                @endphp
                <tr>
                    <td>
                        <span class="fw-semibold">{{ $payment->siteWorker->name ?? '—' }}</span>
                        @if($payment->siteWorker?->trade)
                            <div class="text-muted small">{{ $payment->siteWorker->trade }}</div>
                        @endif
                    </td>
                    <td class="d-none d-md-table-cell text-end text-muted">₹{{ number_format($payment->daily_rate, 2) }}</td>
                    <td class="d-none d-md-table-cell text-center text-muted small">
                        {{ rtrim(rtrim(number_format($payment->payableDays(), 1), '0'), '.') }} days
                    </td>
                    <td class="text-end fw-semibold">₹{{ number_format($payment->total_amount, 2) }}</td>
                    <td class="text-center">
                        <button type="button"
                                class="btn btn-icon btn-sm expand-toggle"
                                data-target="detail-{{ $i }}"
                                title="View attendance breakdown">
                            <i class="bi bi-chevron-down"></i>
                        </button>
                    </td>
                </tr>

                {{-- Expandable attendance grid --}}
                <tr id="detail-{{ $i }}" class="expand-detail" style="display:none;">
                    <td colspan="5">
                        <div class="expand-inner">
                            <div class="expand-title">
                                <i class="bi bi-calendar3-week"></i>
                                Weekly Attendance — {{ $payment->siteWorker->name ?? '' }}
                            </div>
                            @php
                                $byDate = $workerAtt->keyBy(fn($r) => $r->date->toDateString());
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
                                                {{ rtrim(rtrim(number_format($payable, 1), '0'), '.') }}
                                            </td>
                                            <td class="col-summary text-end" style="font-size:.95rem;color:#0d6efd;">
                                                ₹{{ number_format($payment->total_amount, 0) }}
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
            <tfoot class="table-light">
                <tr class="fw-semibold">
                    <td colspan="3" class="text-end d-none d-md-table-cell">Total</td>
                    <td class="text-end d-md-none fw-semibold">Total</td>
                    <td class="text-end fw-bold">₹{{ number_format($totalAmt, 2) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

@push('scripts')
<script>
(function () {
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
