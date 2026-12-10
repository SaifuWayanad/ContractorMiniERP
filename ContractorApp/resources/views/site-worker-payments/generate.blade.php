@extends('layouts.app')

@section('title', 'Generate Payments')

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1 small">
                <li class="breadcrumb-item"><a href="{{ route('projects.show', $project) }}">{{ $project->name }}</a></li>
                <li class="breadcrumb-item active">Generate Payments</li>
            </ol>
        </nav>
        <h1 class="page-title mb-0">Generate Payments</h1>
        <div class="text-muted small mt-1">{{ $project->name }}</div>
    </div>
</div>

{{-- Period selector --}}
<form method="get" action="{{ route('site-worker-payments.generate', $project) }}" class="mb-4">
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
        <x-empty-state icon="bi-person-hard-hat" title="No site workers on this project" message="Add site workers before generating payment records." />
    </div>
@else
    <form method="post" action="{{ route('site-worker-payments.store', $project) }}">
        @csrf
        <input type="hidden" name="period_start" value="{{ $periodStart }}" />
        <input type="hidden" name="period_end" value="{{ $periodEnd }}" />

        <div class="card mb-3">
            <div class="card-header fw-semibold">
                Payment Summary — {{ \Carbon\Carbon::parse($periodStart)->format('d M') }} to {{ \Carbon\Carbon::parse($periodEnd)->format('d M Y') }}
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width:40px">
                                <input type="checkbox" id="selectAll" class="form-check-input" checked />
                            </th>
                            <th>Worker</th>
                            <th class="text-center">Full</th>
                            <th class="text-center">Half</th>
                            <th class="text-center">Absent</th>
                            <th class="d-none d-md-table-cell text-end">Rate/Day</th>
                            <th class="text-end">Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($summaries as $i => $row)
                        <tr class="{{ $row['existing_payment'] ? 'table-secondary' : '' }}">
                            <td>
                                <input type="hidden" name="workers[{{ $i }}][worker_id]" value="{{ $row['worker']->id }}" />
                                @if($row['existing_payment'])
                                    <input type="checkbox" class="form-check-input row-check" disabled />
                                @else
                                    <input type="checkbox" class="form-check-input row-check"
                                        name="workers[{{ $i }}][include]"
                                        value="1"
                                        {{ $row['total_amount'] > 0 ? 'checked' : '' }} />
                                @endif
                            </td>
                            <td class="fw-semibold">
                                {{ $row['worker']->name }}
                                @if($row['worker']->trade)
                                    <div class="text-muted small">{{ $row['worker']->trade }}</div>
                                @endif
                            </td>
                            <td class="text-center">{{ $row['full'] }}</td>
                            <td class="text-center">{{ $row['half'] }}</td>
                            <td class="text-center">{{ $row['absent'] }}</td>
                            <td class="d-none d-md-table-cell text-end">₹{{ number_format($row['worker']->daily_rate, 2) }}</td>
                            <td class="text-end fw-semibold">₹{{ number_format($row['total_amount'], 2) }}</td>
                            <td>
                                @if($row['existing_payment'])
                                    <span class="badge {{ $row['existing_payment']->status->badgeClass() }}">
                                        {{ $row['existing_payment']->status->label() }}
                                    </span>
                                    <div class="text-muted small">Already generated</div>
                                @elseif($row['total_amount'] == 0)
                                    <span class="badge badge-soft-secondary">No attendance</span>
                                @else
                                    <span class="badge badge-soft-warning">Pending</span>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="fw-semibold">
                            <td colspan="6" class="text-end">Total:</td>
                            <td class="text-end">₹{{ number_format($summaries->sum('total_amount'), 2) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Payment Method</label>
                        <input type="text" class="form-control" name="payment_method" placeholder="Cash, Bank Transfer…" maxlength="60" />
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
            <button type="submit" class="btn btn-primary"><i class="bi bi-calculator me-1"></i>Generate Selected Payments</button>
            <a href="{{ route('projects.show', $project) }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endif

@push('scripts')
<script>
(function () {
    var selectAll = document.getElementById('selectAll');
    if (!selectAll) return;
    var checkboxes = document.querySelectorAll('.row-check:not(:disabled)');
    selectAll.addEventListener('change', function () {
        checkboxes.forEach(function (c) { c.checked = selectAll.checked; });
    });
    checkboxes.forEach(function (c) {
        c.addEventListener('change', function () {
            var all = Array.from(checkboxes).every(function (x) { return x.checked; });
            selectAll.checked = all;
        });
    });
})();
</script>
@endpush
@endsection
