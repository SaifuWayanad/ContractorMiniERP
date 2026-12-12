@extends('layouts.app')

@section('title', 'Site Workers Attendance')

@section('content')
<x-page-header title="Site Workers Attendance" subtitle="Weekly attendance records for site workers.">
    <x-slot:actions>
        <a href="{{ route('site-worker-attendances.pdf', ['month' => $filters['month']]) }}"
           class="btn btn-outline-secondary btn-sm" target="_blank">
            <i class="bi bi-file-earmark-pdf me-1"></i>Download PDF
        </a>
        @can('create', App\Models\SiteWorkerAttendance::class)
            <a href="{{ route('site-worker-attendances.mark') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-clipboard-check me-1"></i>Mark Attendance
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<form method="get" action="{{ route('site-worker-attendances.index') }}" class="mb-4" id="attFilterForm">
    <div class="row g-2 align-items-end">
        <div class="col-auto">
            <label class="form-label fw-semibold small mb-1">Month</label>
            <input type="month" class="form-control form-control-sm" name="month"
                   value="{{ $filters['month'] }}" max="{{ now()->format('Y-m') }}"
                   onchange="this.form.submit()" />
        </div>
    </div>
</form>

@if($weeks->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-clipboard-check" title="No attendance records"
            message="No attendance has been marked for this month." />
    </div>
@else
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Week</th>
                        <th class="text-center">Workers</th>
                        <th class="text-center d-none d-sm-table-cell">Days Entered</th>
                        <th class="text-end d-none d-sm-table-cell">Total W/D</th>
                        <th class="text-end"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($weeks as $week)
                    <tr>
                        <td>
                            <div class="fw-semibold">
                                {{ $week->week_start_co->format('d M') }} – {{ $week->week_end_co->format('d M Y') }}
                            </div>
                            <div class="text-muted small">
                                Week {{ $week->week_start_co->weekOfYear }}
                                · {{ $week->days_recorded }} day{{ $week->days_recorded !== 1 ? 's' : '' }} recorded
                            </div>
                        </td>
                        <td class="text-center">
                            <span class="badge badge-soft-primary">{{ $week->worker_count }}</span>
                        </td>
                        <td class="text-center d-none d-sm-table-cell">
                            {{ $week->days_recorded }}
                        </td>
                        <td class="text-end d-none d-sm-table-cell fw-semibold">
                            {{ number_format($week->total_units, 1) }}
                        </td>
                        <td class="text-end">
                            @can('create', App\Models\SiteWorkerAttendance::class)
                                <a href="{{ route('site-worker-attendances.mark', ['week_start' => $week->week_start]) }}"
                                   class="btn btn-icon btn-sm" title="Edit Week">
                                    <i class="bi bi-pencil"></i>
                                </a>
                            @endcan
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
