@extends('layouts.app')

@section('title', 'Mark Attendance')

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1 small">
                <li class="breadcrumb-item"><a href="{{ route('projects.show', $project) }}">{{ $project->name }}</a></li>
                <li class="breadcrumb-item active">Mark Attendance</li>
            </ol>
        </nav>
        <h1 class="page-title mb-0">Mark Attendance</h1>
        <div class="text-muted small mt-1">{{ $project->name }}</div>
    </div>
</div>

{{-- Date picker --}}
<form method="get" action="{{ route('site-worker-attendances.mark', $project) }}" class="mb-4">
    <div class="row g-2 align-items-end">
        <div class="col-auto">
            <label class="form-label fw-semibold small">Date</label>
            <input type="date" class="form-control form-control-sm" name="date" value="{{ $date }}" max="{{ today()->toDateString() }}" />
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary btn-sm">Load</button>
        </div>
        <div class="col-auto ms-auto">
            <a href="{{ route('site-worker-attendances.index', ['project_id' => $project->id]) }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-list-ul me-1"></i>View All Records
            </a>
        </div>
    </div>
</form>

@if($workers->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-person-hard-hat" title="No active site workers" message="Add active site workers to this project before marking attendance." />
    </div>
@else
    <form method="post" action="{{ route('site-worker-attendances.store', $project) }}">
        @csrf
        <input type="hidden" name="date" value="{{ $date }}" />

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span class="fw-semibold">{{ \Carbon\Carbon::parse($date)->format('l, d M Y') }}</span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="markAllFull">All Full</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="markAllAbsent">All Absent</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Worker</th>
                            <th class="d-none d-md-table-cell">Trade</th>
                            <th class="d-none d-md-table-cell text-end">Daily Rate</th>
                            <th style="min-width:220px">Attendance</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($workers as $i => $worker)
                        @php $att = $existing[$worker->id] ?? null; @endphp
                        <tr>
                            <td>
                                <input type="hidden" name="attendance[{{ $i }}][worker_id]" value="{{ $worker->id }}" />
                                <span class="fw-semibold">{{ $worker->name }}</span>
                                @if($att)
                                    <div class="text-muted small">Updated</div>
                                @endif
                            </td>
                            <td class="d-none d-md-table-cell text-muted">{{ $worker->trade ?? '—' }}</td>
                            <td class="d-none d-md-table-cell text-end">₹{{ number_format($worker->daily_rate, 2) }}</td>
                            <td>
                                <div class="d-flex gap-2 flex-wrap att-status-group" data-index="{{ $i }}">
                                    @foreach($statuses as $val => $label)
                                    <div class="form-check form-check-inline mb-0">
                                        <input class="form-check-input att-radio"
                                            type="radio"
                                            name="attendance[{{ $i }}][status]"
                                            id="att_{{ $i }}_{{ $val }}"
                                            value="{{ $val }}"
                                            {{ old("attendance.{$i}.status", $att?->status?->value ?? 'full') === $val ? 'checked' : '' }}>
                                        <label class="form-check-label" for="att_{{ $i }}_{{ $val }}">{{ $label }}</label>
                                    </div>
                                    @endforeach
                                </div>
                                @error("attendance.{$i}.status")<div class="text-danger small">{{ $message }}</div>@enderror
                            </td>
                            <td>
                                <input type="text"
                                    class="form-control form-control-sm"
                                    name="attendance[{{ $i }}][notes]"
                                    value="{{ old("attendance.{$i}.notes", $att?->notes) }}"
                                    maxlength="200"
                                    placeholder="Optional…" />
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex justify-content-end gap-2">
                <a href="{{ route('projects.show', $project) }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Save Attendance</button>
            </div>
        </div>
    </form>
@endif

@push('scripts')
<script>
(function () {
    document.getElementById('markAllFull')?.addEventListener('click', function () {
        document.querySelectorAll('.att-radio[value="full"]').forEach(function (r) { r.checked = true; });
    });
    document.getElementById('markAllAbsent')?.addEventListener('click', function () {
        document.querySelectorAll('.att-radio[value="absent"]').forEach(function (r) { r.checked = true; });
    });
})();
</script>
@endpush
@endsection
