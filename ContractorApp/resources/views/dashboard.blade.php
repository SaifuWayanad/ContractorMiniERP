@extends('layouts.app')

@section('title', 'Dashboard')

@php use App\Services\DashboardService; @endphp

@section('content')
<x-page-header :title="'Welcome, '.$user->firstName()" :subtitle="$isEmployeePortal ? 'Here\'s your personal activity overview.' : 'Here\'s an overview of your projects and business activity.'" />

{{-- KPI stat cards --}}
<div class="row g-3 mb-4">
    @if ($isEmployeePortal)
        <div class="col-6 col-lg-4">
            <x-stat-card label="My Projects" :value="number_format($summary['projects'])" icon="bi-building" accent="primary" :href="$user->can('projects.view') ? route('projects.index') : null" />
        </div>
        <div class="col-6 col-lg-4">
            <x-stat-card label="My Works" :value="number_format($summary['works_count'])" icon="bi-list-check" accent="info" :href="$user->can('works.view') ? route('works.index') : null" />
        </div>
    @else
        <div class="col-6 col-lg-4">
            <x-stat-card label="Total Projects" :value="number_format($summary['projects'])" icon="bi-building" accent="primary" :href="$user->can('projects.view') ? route('projects.index') : null" />
        </div>
        <div class="col-6 col-lg-4">
            <x-stat-card label="Total Customers" :value="number_format($summary['clients'])" icon="bi-people" accent="info" :href="$user->can('clients.view') ? route('clients.index') : null" />
        </div>
    @endif
    <div class="col-6 col-lg-4">
        <x-stat-card label="Purchase Value" :value="'₹'.number_format($summary['purchase_value'], 2)" icon="bi-cart3" accent="warning" :href="(!$isEmployeePortal && $user->can('purchases.view')) ? route('purchases.index') : null" />
    </div>
    <div class="col-6 col-lg-4">
        <x-stat-card label="Expenses" :value="'₹'.number_format($summary['expenses'], 2)" icon="bi-receipt" accent="danger" :href="(!$isEmployeePortal && $user->can('expenses.view')) ? route('expenses.index') : null" />
    </div>
    <div class="col-6 col-lg-4">
        <x-stat-card label="Collections" :value="'₹'.number_format($summary['collections'], 2)" icon="bi-cash-coin" accent="success" :href="(!$isEmployeePortal && $user->can('payments.view')) ? route('payments.index') : null" />
    </div>
    <div class="col-6 col-lg-4">
        <x-stat-card label="Work Expenses" :value="'₹'.number_format($summary['work_expenses'], 2)" icon="bi-hammer" accent="secondary" :href="$user->can('works.view') ? route('works.index') : null" />
    </div>
</div>

@if (! $isEmployeePortal)

{{-- Salary due today alert --}}
@if(isset($salaryDueToday) && $salaryDueToday->isNotEmpty())
<div class="alert alert-warning d-flex align-items-start gap-3 mb-3 shadow-sm" role="alert" style="border-left:4px solid #f59e0b;">
    <i class="bi bi-bell-fill fs-5 mt-1 flex-shrink-0 text-warning"></i>
    <div class="flex-grow-1 min-w-0">
        <div class="fw-semibold mb-1">
            Salary Due Today &mdash; {{ today()->format('d M Y') }}
            <span class="badge bg-warning text-dark ms-1">{{ $salaryDueToday->count() }}</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @foreach($salaryDueToday as $emp)
            <a href="{{ route('salary-payments.bulk', ['month' => now()->month, 'year' => now()->year]) }}"
               class="badge bg-white text-dark border text-decoration-none d-flex align-items-center gap-1"
               style="font-size:.8rem;padding:.35em .65em">
                <i class="bi bi-person-fill text-warning"></i>
                {{ $emp->name }}
                @if($emp->salary_amount)
                    <span class="text-muted ms-1">₹{{ number_format((float)$emp->salary_amount, 0) }}</span>
                @endif
            </a>
            @endforeach
        </div>
        <div class="mt-2">
            <a href="{{ route('salary-payments.bulk', ['month' => now()->month, 'year' => now()->year]) }}"
               class="btn btn-warning btn-sm">
                <i class="bi bi-cash-coin me-1"></i>Process Payroll
            </a>
        </div>
    </div>
</div>
@endif

{{-- Meetings (contractor users only) --}}
<div class="row g-3 mb-4">
    <div class="col-12 col-xl-6">
        <x-card :flush="true" class="h-100 border-warning">
            <x-slot:title><i class="bi bi-calendar-event me-1 text-warning"></i>Today's Meetings</x-slot:title>
            <x-slot:actions><span class="badge badge-soft-warning">{{ today()->format('d M Y') }}</span></x-slot:actions>
            @if ($todaysMeetings->isEmpty())
                <div class="empty-inline"><i class="bi bi-calendar-check d-block fs-4 mb-1"></i>No meetings today.</div>
            @else
                <ul class="feed">
                    @foreach ($todaysMeetings as $visit)
                        <li class="feed-item align-items-center">
                            <div class="deadline-date">
                                <span class="day">{{ $visit->next_meeting_date->format('d') }}</span>
                                <span class="month">{{ $visit->next_meeting_date->format('M') }}</span>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <span class="row-title d-block text-truncate">{{ $visit->purpose ?? 'Visit' }}</span>
                                <div class="feed-meta text-truncate">{{ $visit->client?->name }}@if($visit->location) · {{ $visit->location }}@endif</div>
                            </div>
                            <span class="badge badge-soft-warning">Today</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    </div>
    <div class="col-12 col-xl-6">
        <x-card :flush="true" class="h-100">
            <x-slot:title><i class="bi bi-calendar-week me-1 text-info"></i>Upcoming Meetings</x-slot:title>
            <x-slot:actions><span class="small text-muted">Next 30 days</span></x-slot:actions>
            @if ($upcomingMeetings->isEmpty())
                <div class="empty-inline"><i class="bi bi-calendar d-block fs-4 mb-1"></i>No upcoming meetings.</div>
            @else
                <ul class="feed">
                    @foreach ($upcomingMeetings as $visit)
                        @php $daysAway = (int) today()->diffInDays($visit->next_meeting_date, false); @endphp
                        <li class="feed-item align-items-center">
                            <div class="deadline-date">
                                <span class="day">{{ $visit->next_meeting_date->day }}</span>
                                <span class="month">{{ $visit->next_meeting_date->format('M') }}</span>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <span class="row-title d-block text-truncate">{{ $visit->purpose ?? 'Visit' }}</span>
                                <div class="feed-meta text-truncate">{{ $visit->client?->name }}@if($visit->location) · {{ $visit->location }}@endif</div>
                            </div>
                            <span @class(['badge text-nowrap', 'badge-soft-info' => $daysAway > 2, 'badge-soft-warning' => $daysAway <= 2])>
                                {{ $daysAway === 1 ? 'Tomorrow' : "In {$daysAway} days" }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    </div>
</div>
@endif

{{-- Recent Projects + Deadlines / My Works --}}
<div class="row g-3">
    <div class="{{ $isEmployeePortal ? 'col-12 col-xl-7' : 'col-12 col-xl-8' }}">
        <x-table-card :title="$isEmployeePortal ? 'My Projects' : 'Recent Projects'" class="h-100">
            <x-slot:headerActions>
                @can('projects.view') <a href="{{ route('projects.index') }}" class="card-link">View All</a> @endcan
            </x-slot:headerActions>
            @if ($recentProjects->isEmpty())
                <x-empty-state icon="bi-building" title="No projects yet" :message="$isEmployeePortal ? 'No projects have been assigned to you yet.' : 'You haven\'t created any projects yet.'" />
            @else
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Project Name</th>
                            <th class="d-none d-md-table-cell">Customer</th>
                            @unless ($isEmployeePortal)
                                <th class="d-none d-sm-table-cell text-end">Budget</th>
                            @endunless
                            <th class="d-none d-sm-table-cell">Added</th>
                            <th class="text-center">View</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recentProjects as $project)
                            <tr>
                                <td>
                                    <a href="{{ route('projects.show', $project) }}" class="row-title">{{ $project->name }}</a>
                                    <div class="cell-sub d-md-none">{{ $project->client?->name }}</div>
                                </td>
                                <td class="d-none d-md-table-cell">{{ $project->client?->name ?? '—' }}</td>
                                @unless ($isEmployeePortal)
                                    <td class="d-none d-sm-table-cell text-end">
                                        {{ $project->budget ? '₹'.number_format((float)$project->budget, 2) : '—' }}
                                    </td>
                                @endunless
                                <td class="d-none d-sm-table-cell text-nowrap">{{ $project->created_at->format('d M Y') }}</td>
                                <td class="text-center">
                                    <a href="{{ route('projects.show', $project) }}" class="btn btn-icon btn-sm text-primary" aria-label="View {{ $project->name }}">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-table-card>
    </div>
    <div class="{{ $isEmployeePortal ? 'col-12 col-xl-5' : 'col-12 col-xl-4' }}">
        @if ($isEmployeePortal)
            {{-- My Works listing for employee portal --}}
            <x-table-card title="My Works" class="h-100">
                <x-slot:headerActions>
                    @can('works.view') <a href="{{ route('works.index') }}" class="card-link">View All</a> @endcan
                </x-slot:headerActions>
                @if ($employeeWorks->isEmpty())
                    <x-empty-state icon="bi-list-check" title="No works yet" message="No works have been assigned to you yet." />
                @else
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Title</th>
                                <th class="d-none d-sm-table-cell">Status</th>
                                <th class="text-center">View</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($employeeWorks as $work)
                                @php
                                    $statusColor = match ($work->status?->value ?? '') {
                                        'completed' => 'success',
                                        'in_progress' => 'primary',
                                        'on_hold' => 'warning',
                                        default => 'secondary',
                                    };
                                @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('works.show', $work) }}" class="row-title">{{ $work->title }}</a>
                                        <div class="cell-sub d-sm-none">{{ $work->project?->name }}</div>
                                    </td>
                                    <td class="d-none d-sm-table-cell">
                                        <span class="badge badge-soft-{{ $statusColor }}">{{ $work->status?->label() ?? $work->status }}</span>
                                    </td>
                                    <td class="text-center">
                                        <a href="{{ route('works.show', $work) }}" class="btn btn-icon btn-sm text-primary" aria-label="View {{ $work->title }}">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-table-card>
        @else
            <x-card title="Upcoming Deadlines" :flush="true" class="h-100">
                <x-slot:actions><span class="small text-muted">Next {{ DashboardService::DEADLINE_WINDOW_DAYS }} days</span></x-slot:actions>
                @if ($deadlines === [])
                    <div class="empty-inline"><i class="bi bi-calendar-check d-block fs-4 mb-1"></i>Nothing due in the next {{ DashboardService::DEADLINE_WINDOW_DAYS }} days.</div>
                @else
                    <ul class="feed">
                        @foreach ($deadlines as $deadline)
                            <li class="feed-item align-items-center">
                                <div class="deadline-date">
                                    <span class="day">{{ $deadline['date']->day }}</span>
                                    <span class="month">{{ $deadline['date']->format('M') }}</span>
                                </div>
                                <div class="flex-grow-1 min-w-0">
                                    <a href="{{ $deadline['url'] }}" class="row-title d-block text-truncate">{{ $deadline['title'] }}</a>
                                    <div class="feed-meta text-truncate">{{ $deadline['type'] }}{{ $deadline['subtitle'] ? ' · '.$deadline['subtitle'] : '' }}</div>
                                </div>
                                <span @class(['badge text-nowrap', 'badge-soft-danger' => $deadline['days'] < 0, 'badge-soft-warning' => $deadline['days'] >= 0 && $deadline['days'] <= 2, 'badge-soft-info' => $deadline['days'] > 2])>
                                    {{ DashboardService::dueLabel($deadline['days']) }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        @endif
    </div>
</div>
@endsection
