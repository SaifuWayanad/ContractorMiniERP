@extends('layouts.app')

@section('title', 'Attendance — ' . \Carbon\Carbon::parse($date)->format('d M Y'))

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1 small">
                <li class="breadcrumb-item"><a href="{{ route('site-worker-attendances.index') }}">Site Workers Attendance</a></li>
                <li class="breadcrumb-item active">{{ \Carbon\Carbon::parse($date)->format('d M Y') }}</li>
            </ol>
        </nav>
        <h1 class="page-title mb-0">{{ \Carbon\Carbon::parse($date)->format('l, d M Y') }}</h1>
    </div>
    @can('create', App\Models\SiteWorkerAttendance::class)
        <a href="{{ route('site-worker-attendances.mark', ['date' => $date]) }}"
           class="btn btn-primary btn-sm">
            <i class="bi bi-pencil me-1"></i>Edit Attendance
        </a>
    @endcan
</div>

@if($records->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-clipboard-check" title="No records for this date"
            message="No attendance has been marked for this date." />
    </div>
@else
    @php
        $presentCount = $records->where('status.value', 'full')->count();
        $halfCount    = $records->where('status.value', 'half')->count();
        $absentCount  = $records->where('status.value', 'absent')->count();
    @endphp

    <div class="row g-3 mb-4">
        <div class="col-auto">
            <div class="card px-3 py-2">
                <div class="text-muted small">Present</div>
                <div class="fw-bold fs-5 text-success">{{ $presentCount }}</div>
            </div>
        </div>
        <div class="col-auto">
            <div class="card px-3 py-2">
                <div class="text-muted small">Half Day</div>
                <div class="fw-bold fs-5 text-warning">{{ $halfCount }}</div>
            </div>
        </div>
        <div class="col-auto">
            <div class="card px-3 py-2">
                <div class="text-muted small">Absent</div>
                <div class="fw-bold fs-5 text-danger">{{ $absentCount }}</div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Worker</th>
                        <th>Status</th>
                        <th class="d-none d-md-table-cell">Morning Time</th>
                        <th class="d-none d-md-table-cell">Evening Time</th>
                        <th class="text-end d-none d-sm-table-cell">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($records as $record)
                    <tr>
                        <td>
                            <span class="fw-semibold">{{ $record->siteWorker->name ?? '—' }}</span>
                            @if($record->siteWorker?->trade)
                                <div class="text-muted small">{{ $record->siteWorker->trade }}</div>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $record->status->badgeClass() }}">{{ $record->status->label() }}</span>
                            {{-- Mobile: show times below status --}}
                            @if($record->morning_start || $record->evening_start)
                                <div class="d-md-none text-muted small mt-1">
                                    @if($record->morning_start)
                                        <i class="bi bi-sunrise me-1"></i>{{ \Carbon\Carbon::parse($record->morning_start)->format('h:i A') }}
                                    @endif
                                    @if($record->evening_start)
                                        <span class="ms-2"><i class="bi bi-sunset me-1"></i>{{ \Carbon\Carbon::parse($record->evening_start)->format('h:i A') }}</span>
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td class="d-none d-md-table-cell text-muted">
                            @if($record->morning_start)
                                {{ \Carbon\Carbon::parse($record->morning_start)->format('h:i A') }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="d-none d-md-table-cell text-muted">
                            @if($record->evening_start)
                                {{ \Carbon\Carbon::parse($record->evening_start)->format('h:i A') }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-end d-none d-sm-table-cell">
                            @if($record->daily_rate_snapshot && $record->status->payFraction() > 0)
                                ₹{{ number_format($record->daily_rate_snapshot * $record->status->payFraction(), 2) }}
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
