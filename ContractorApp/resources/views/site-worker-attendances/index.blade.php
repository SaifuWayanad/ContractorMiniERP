@extends('layouts.app')

@section('title', 'SW Attendance')

@section('content')
<x-page-header title="SW Attendance" subtitle="Daily attendance records for site workers.">
    <x-slot:actions>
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

@if($dates->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-clipboard-check" title="No attendance records"
            message="No attendance has been marked for this month." />
    </div>
@else
    <x-table-card :paginator="$dates">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>Date</th>
                    <th class="text-center">Total</th>
                    <th class="text-center d-none d-sm-table-cell">Present</th>
                    <th class="text-center d-none d-sm-table-cell">Half Day</th>
                    <th class="text-center d-none d-sm-table-cell">Absent</th>
                    <th class="text-end"><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach($dates as $row)
                <tr>
                    <td>
                        <a href="{{ route('site-worker-attendances.show-date', $row->date) }}" class="fw-semibold text-decoration-none">
                            {{ \Carbon\Carbon::parse($row->date)->format('l, d M Y') }}
                        </a>
                        <div class="d-sm-none text-muted small mt-1">
                            <span class="text-success me-2">{{ $row->present_count }}P</span>
                            @if($row->half_count > 0)<span class="text-warning me-2">{{ $row->half_count }}H</span>@endif
                            <span class="text-danger">{{ $row->absent_count }}A</span>
                        </div>
                    </td>
                    <td class="text-center">{{ $row->total }}</td>
                    <td class="text-center d-none d-sm-table-cell">
                        @if($row->present_count > 0)
                            <span class="badge badge-soft-success">{{ $row->present_count }}</span>
                        @else
                            <span class="text-muted">0</span>
                        @endif
                    </td>
                    <td class="text-center d-none d-sm-table-cell">
                        @if($row->half_count > 0)
                            <span class="badge badge-soft-warning">{{ $row->half_count }}</span>
                        @else
                            <span class="text-muted">0</span>
                        @endif
                    </td>
                    <td class="text-center d-none d-sm-table-cell">
                        @if($row->absent_count > 0)
                            <span class="badge badge-soft-danger">{{ $row->absent_count }}</span>
                        @else
                            <span class="text-muted">0</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="d-flex gap-1 justify-content-end">
                            <a href="{{ route('site-worker-attendances.show-date', $row->date) }}"
                               class="btn btn-icon btn-sm" title="View">
                                <i class="bi bi-eye"></i>
                            </a>
                            @can('create', App\Models\SiteWorkerAttendance::class)
                                <a href="{{ route('site-worker-attendances.mark', ['date' => $row->date]) }}"
                                   class="btn btn-icon btn-sm" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                            @endcan
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </x-table-card>
@endif
@endsection
