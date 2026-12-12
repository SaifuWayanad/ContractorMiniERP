@extends('layouts.app')

@section('title', $project->name)

@use('Illuminate\Support\Number')

@section('content')

{{-- Header --}}
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1 small">
                <li class="breadcrumb-item"><a href="{{ $backRoute ?? route('projects.index') }}">{{ $backLabel ?? 'Projects' }}</a></li>
                <li class="breadcrumb-item active">{{ $project->project_number }}</li>
            </ol>
        </nav>
        <h1 class="page-title mb-0">{{ $project->name }}</h1>
        <div class="d-flex flex-wrap align-items-center gap-2 mt-1 small">
            <x-status-badge :status="$project->status" />
            <span class="text-muted">{{ $project->project_number }}</span>
            @if ($project->type_of_work) <span class="text-muted">· {{ $project->type_of_work }}</span> @endif
            <span class="text-muted">· <a href="{{ route('clients.show', $project->client) }}">{{ $project->client->name }}</a></span>
            @if ($project->isOverdue()) <span class="badge badge-soft-danger">Overdue</span> @endif
        </div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        @can('update', $project)
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-arrow-repeat me-1"></i>Change Status
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    @foreach (App\Enums\ProjectStatus::cases() as $status)
                        <li>
                            <form method="post" action="{{ route('projects.status', $project) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="{{ $status->value }}" />
                                <button type="submit" class="dropdown-item d-flex align-items-center gap-2 @if($status === $project->status) active @endif">
                                    <span class="badge {{ $status->badgeClass() }}">{{ $status->label() }}</span>
                                    @if($status === $project->status) <i class="bi bi-check ms-auto"></i> @endif
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </div>
            <a href="{{ route('projects.edit', $project) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Edit</a>
        @endcan
        @can('delete', $project)
            <x-delete-button :action="route('projects.destroy', $project)" title="Delete this project?" :confirm="'Delete &quot;'.$project->name.'&quot;? This cannot be undone.'" class="btn btn-sm btn-outline-danger" />
        @endcan
    </div>
</div>

{{-- Tabs --}}
<ul class="nav nav-tabs mb-0" id="projectTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <a class="nav-link active" data-bs-toggle="tab" href="#overview" role="tab">Overview</a>
    </li>
    @can('viewAny', App\Models\Work::class)
    <li class="nav-item" role="presentation">
        <a class="nav-link" data-bs-toggle="tab" href="#works" role="tab">
            Works <span class="badge bg-secondary ms-1">{{ $works->count() }}</span>
        </a>
    </li>
    @endcan
    @if($project->category !== 'office')
    @can('viewAny', App\Models\Purchase::class)
    <li class="nav-item" role="presentation">
        <a class="nav-link" data-bs-toggle="tab" href="#purchases" role="tab">
            Purchases <span class="badge bg-secondary ms-1">{{ $purchases->count() }}</span>
        </a>
    </li>
    @endcan
    @can('viewAny', App\Models\Expense::class)
    <li class="nav-item" role="presentation">
        <a class="nav-link" data-bs-toggle="tab" href="#expenses" role="tab">
            Expenses <span class="badge bg-secondary ms-1">{{ $expenses->count() }}</span>
        </a>
    </li>
    @endcan
    @if($project->category !== 'site')
    <li class="nav-item" role="presentation">
        <a class="nav-link" data-bs-toggle="tab" href="#meetings" role="tab">
            Meetings @if($meetings->isNotEmpty()) <span class="badge bg-secondary ms-1">{{ $meetings->count() }}</span> @endif
        </a>
    </li>
    @endif
    @can('update', $project)
    <li class="nav-item" role="presentation">
        <a class="nav-link" data-bs-toggle="tab" href="#tab-employees" role="tab">
            Employees @if($employees->isNotEmpty()) <span class="badge bg-secondary ms-1">{{ $employees->count() }}</span> @endif
        </a>
    </li>
    @endcan
    @can('viewAny', App\Models\ProjectPayment::class)
    <li class="nav-item" role="presentation">
        <a class="nav-link" data-bs-toggle="tab" href="#receipts" role="tab">
            Receipts @if($payments->isNotEmpty()) <span class="badge bg-secondary ms-1">{{ $payments->count() }}</span> @endif
        </a>
    </li>
    @endcan
    @canany(['viewAny'], [App\Models\ProjectPayment::class, App\Models\Purchase::class, App\Models\Expense::class])
    <li class="nav-item" role="presentation">
        <a class="nav-link" data-bs-toggle="tab" href="#ledger" role="tab">
            Ledger
        </a>
    </li>
    @endcanany
    @endif
</ul>

<div class="tab-content card border-top-0" style="border-radius:0 0 8px 8px;">

    {{-- ── OVERVIEW TAB ── --}}
    <div class="tab-pane fade show active p-3" id="overview" role="tabpanel">

        {{-- Financial KPI cards --}}
        @if($project->category !== 'office')
        @canany(['viewAny'], [App\Models\Purchase::class, App\Models\Expense::class, App\Models\ProjectPayment::class])
        <p class="text-muted small fw-semibold text-uppercase mb-2" style="letter-spacing:.05em;">Financial Summary</p>
        @php
            $bal      = $financials['outstanding'];
            $discount = (float) ($project->discount ?? 0);
            $balAfterDiscount = $bal - $discount;
        @endphp
        {{-- Top row: 4 metric cards --}}
        <div class="row g-3 mb-2">
            @if($financials['budget'] > 0)
            <div class="col-6 col-md-3">
                <div class="card kpi-card h-100" style="border-left-color:#3b82f6;background:#eff6ff;">
                    <div class="card-body d-flex align-items-center gap-3 py-3 px-3">
                        <div class="kpi-icon" style="background:#dbeafe;color:#2563eb;"><i class="bi bi-wallet2"></i></div>
                        <div>
                            <div class="kpi-label">Budget</div>
                            <div class="kpi-value">₹{{ number_format($financials['budget'], 2) }}</div>
                        </div>
                    </div>
                </div>
            </div>
            @endif
            <div class="col-6 col-md-3">
                <div class="card kpi-card h-100" style="border-left-color:#0891b2;background:#ecfeff;">
                    <div class="card-body d-flex align-items-center gap-3 py-3 px-3">
                        <div class="kpi-icon" style="background:#cffafe;color:#0e7490;"><i class="bi bi-cart3"></i></div>
                        <div>
                            <div class="kpi-label">Purchases</div>
                            <div class="kpi-value">₹{{ number_format($financials['purchases_total'], 2) }}</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card kpi-card h-100" style="border-left-color:#d97706;background:#fffbeb;">
                    <div class="card-body d-flex align-items-center gap-3 py-3 px-3">
                        <div class="kpi-icon" style="background:#fef3c7;color:#b45309;"><i class="bi bi-receipt"></i></div>
                        <div>
                            <div class="kpi-label">Expenses</div>
                            <div class="kpi-value">₹{{ number_format($financials['expenses_total'], 2) }}</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card kpi-card h-100" style="border-left-color:#16a34a;background:#f0fdf4;">
                    <div class="card-body d-flex align-items-center gap-3 py-3 px-3">
                        <div class="kpi-icon" style="background:#dcfce7;color:#15803d;"><i class="bi bi-cash-coin"></i></div>
                        <div>
                            <div class="kpi-label">Collection</div>
                            <div class="kpi-value">₹{{ number_format($financials['payments_total'], 2) }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        {{-- Discount KPI (only if set) --}}
        @if($discount > 0)
        <div class="row g-3 mb-2">
            <div class="col-6 col-md-3">
                <div class="card kpi-card h-100" style="border-left-color:#f59e0b;background:#fffbeb;">
                    <div class="card-body d-flex align-items-center gap-3 py-3 px-3">
                        <div class="kpi-icon" style="background:#fef3c7;color:#b45309;"><i class="bi bi-tag"></i></div>
                        <div>
                            <div class="kpi-label">Discount</div>
                            <div class="kpi-value">₹{{ number_format($discount, 2) }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @endif
        {{-- Balance Due: full-width summary strip --}}
        <div class="balance-due-strip rounded-3 d-flex align-items-center justify-content-between px-4 py-3 mb-4"
             style="background:{{ $balAfterDiscount <= 0 ? '#f0fdf4' : '#fef2f2' }};border:1.5px solid {{ $balAfterDiscount <= 0 ? '#bbf7d0' : '#fecaca' }};">
            <div class="d-flex align-items-center gap-3">
                <div class="kpi-icon" style="background:{{ $balAfterDiscount <= 0 ? '#dcfce7' : '#fee2e2' }};color:{{ $balAfterDiscount <= 0 ? '#15803d' : '#b91c1c' }};">
                    <i class="bi bi-{{ $balAfterDiscount <= 0 ? 'check-circle-fill' : 'hourglass-split' }}"></i>
                </div>
                <div>
                    <div class="kpi-label mb-0">Balance Due</div>
                    <div class="text-muted small">
                        {{ $balAfterDiscount <= 0 ? 'Fully collected' : 'Amount still outstanding' }}
                        @if($discount > 0) <span class="ms-1">(after ₹{{ number_format($discount, 2) }} discount)</span> @endif
                    </div>
                </div>
            </div>
            <div class="fw-bold fs-5" style="color:{{ $balAfterDiscount <= 0 ? '#15803d' : '#b91c1c' }};">
                ₹{{ number_format(abs($balAfterDiscount), 2) }}
            </div>
        </div>
        {{-- Discount inline editor --}}
        @if (! auth()->user()->isEmployeePortal() && auth()->user()->can('update', $project))
        <div class="d-flex align-items-center gap-3 mb-4">
            <div class="text-muted small">
                <span class="fw-semibold">Discount:</span>
                <span id="discountDisplay">
                    {{ $project->discount ? '₹'.number_format((float)$project->discount, 2) : 'None' }}
                </span>
            </div>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="toggleDiscountForm">
                <i class="bi bi-pencil me-1"></i>{{ $project->discount ? 'Edit' : 'Add Discount' }}
            </button>
        </div>
        <div id="discountFormWrap" style="display:none;" class="mb-4">
            <form method="post" action="{{ route('projects.discount', $project) }}" class="d-flex align-items-end gap-2 flex-wrap">
                @csrf @method('PATCH')
                <div>
                    <label class="form-label form-label-sm fw-semibold mb-1">Discount Amount</label>
                    <div class="input-group input-group-sm" style="width:200px">
                        <span class="input-group-text">₹</span>
                        <input type="number" class="form-control" name="discount" step="0.01" min="0"
                               value="{{ $project->discount }}" placeholder="0.00" />
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Save</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="cancelDiscountForm">Cancel</button>
            </form>
        </div>
        @endif

        <hr class="my-3">
        @endcanany
        @endif

        {{-- Project Details --}}
        <h6 class="text-muted fw-semibold mb-3">Project Details</h6>
        <div class="row g-3 row-cols-2 row-cols-md-4">
            <div>
                <div class="text-muted small fw-semibold">Customer</div>
                <div><a href="{{ route('clients.show', $project->client) }}">{{ $project->client->name }}</a></div>
            </div>
            @if ($project->type_of_work)
            <div>
                <div class="text-muted small fw-semibold">Type of Work</div>
                <div>{{ $project->type_of_work }}</div>
            </div>
            @endif
            @if ($project->location)
            <div>
                <div class="text-muted small fw-semibold">Location</div>
                <div>{{ $project->location }}</div>
            </div>
            @endif
            @if ($project->budget !== null)
            <div>
                <div class="text-muted small fw-semibold">Budget</div>
                <div>{{ Number::currency((float) $project->budget, 'INR', 'en_IN', 0) }}</div>
            </div>
            @endif
            @if ($project->discount !== null && $project->discount > 0)
            <div>
                <div class="text-muted small fw-semibold">Discount</div>
                <div class="text-warning fw-semibold">₹{{ number_format((float) $project->discount, 2) }}</div>
            </div>
            @endif
            @if ($project->start_date)
            <div>
                <div class="text-muted small fw-semibold">Start Date</div>
                <div>{{ $project->start_date->format('d M Y') }}</div>
            </div>
            @endif
            @if ($project->expected_end_date)
            <div>
                <div class="text-muted small fw-semibold">Expected End</div>
                <div>{{ $project->expected_end_date->format('d M Y') }}</div>
            </div>
            @endif
            @if ($project->actual_end_date)
            <div>
                <div class="text-muted small fw-semibold">Completed Date</div>
                <div class="text-success fw-semibold">{{ $project->actual_end_date->format('d M Y') }}</div>
            </div>
            @endif
            @if ($project->client->phone)
            <div>
                <div class="text-muted small fw-semibold">Phone</div>
                <div><a href="tel:{{ $project->client->phone }}">{{ $project->client->phone }}</a></div>
            </div>
            @endif
            @if ($project->client->email)
            <div>
                <div class="text-muted small fw-semibold">Email</div>
                <div><a href="mailto:{{ $project->client->email }}">{{ $project->client->email }}</a></div>
            </div>
            @endif
        </div>
        @if ($project->description || $project->notes)
        <div class="mt-3">
            @if ($project->description)
                <div class="mb-2">
                    <div class="text-muted small fw-semibold mb-1">Description</div>
                    <div style="white-space:pre-line;">{{ $project->description }}</div>
                </div>
            @endif
            @if ($project->notes)
                <div>
                    <div class="text-muted small fw-semibold mb-1">Notes</div>
                    <div style="white-space:pre-line;">{{ $project->notes }}</div>
                </div>
            @endif
        </div>
        @endif

        {{-- Activity --}}
        @can('activity.view')
        <hr class="my-3">
        <h6 class="text-muted fw-semibold mb-2">Recent Activity</h6>
        @include('partials.activity-feed', ['activity' => $activity])
        @endcan
    </div>

    {{-- ── WORKS TAB ── --}}
    @can('viewAny', App\Models\Work::class)
    <div class="tab-pane fade" id="works" role="tabpanel">
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Works <span class="badge bg-secondary ms-1">{{ $works->count() }}</span></h6>
            @can('create', App\Models\Work::class)
                <a href="{{ route('works.create', ['project_id' => $project->id, 'from' => 'project']) }}" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-circle me-1"></i>Add Work
                </a>
            @endcan
        </div>
        @if ($works->isEmpty())
            <div class="empty-state"><i class="bi bi-list-check d-block"></i><p>No works recorded yet.</p></div>
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr>
                        <th>Title</th>
                        <th class="d-none d-md-table-cell">Description</th>
                        <th class="d-none d-sm-table-cell">Dates</th>
                        <th class="d-none d-lg-table-cell">Assigned To</th>
                        <th>Status</th>
                        <th class="text-center"></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($works as $work)
                        <tr>
                            <td><a href="{{ route('works.show', $work) }}" class="row-title">{{ $work->title }}</a></td>
                            <td class="d-none d-md-table-cell text-muted" style="max-width:200px">
                                @if($work->description)
                                    <span class="d-inline-block text-truncate" style="max-width:190px" title="{{ $work->description }}">{{ $work->description }}</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="d-none d-sm-table-cell" style="font-size:.82rem">
                                @if($work->start_date)
                                    <div class="text-muted"><span class="fw-semibold text-body">Start:</span> {{ $work->start_date->format('d M Y') }}</div>
                                @endif
                                @if($work->due_date)
                                    <div>
                                        <span class="fw-semibold">Due:</span> {{ $work->due_date->format('d M Y') }}
                                        @if($work->isOverdue()) <span class="badge badge-soft-danger ms-1">Overdue</span> @endif
                                    </div>
                                @endif
                                @if($work->completed_at)
                                    <div class="text-success"><span class="fw-semibold">Done:</span> {{ $work->completed_at->format('d M Y') }}</div>
                                @endif
                                @if(!$work->start_date && !$work->due_date && !$work->completed_at)
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="d-none d-lg-table-cell text-muted">
                                @if($work->assignee)
                                    {{ $work->assignee->name }}
                                @elseif($work->employees->isNotEmpty())
                                    {{ $work->employees->pluck('name')->implode(', ') }}
                                @else
                                    —
                                @endif
                            </td>
                            <td><x-status-badge :status="$work->status" /></td>
                            <td class="text-center">
                                @can('update', $work)
                                    <a href="{{ route('works.show', $work) }}" class="btn-action" title="View"><i class="bi bi-eye"></i></a>
                                @endcan
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    @endcan

    @if($project->category !== 'office')
    {{-- ── PURCHASES TAB ── --}}
    @can('viewAny', App\Models\Purchase::class)
    <div class="tab-pane fade" id="purchases" role="tabpanel">
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Product List — Total: <strong>₹{{ number_format($financials['purchases_total'], 2) }}</strong></h6>
            @can('create', App\Models\Purchase::class)
                <a href="{{ route('projects.add-purchases', $project) }}" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-circle me-1"></i>Add Purchase
                </a>
            @endcan
        </div>
        @if ($purchases->isEmpty())
            <div class="empty-state"><i class="bi bi-cart3 d-block"></i><p>No purchases yet.</p></div>
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr>
                        <th>Date</th>
                        <th>Purchased From</th>
                        <th class="text-end fw-semibold">Amount</th>
                        <th class="text-center"></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($purchases as $purchase)
                        @php
                            $isBatch      = $purchase->items->isNotEmpty();
                            $myItems      = $isBatch ? $purchase->items->where('project_id', $project->id) : collect();
                            $displayTotal = $isBatch
                                ? (float) $myItems->sum('line_total')
                                : (float) ($purchase->total_amount ?? $purchase->line_total);
                        @endphp
                        <tr>
                            <td class="text-nowrap">{{ $purchase->purchase_date?->format('d M Y') ?? '—' }}</td>
                            <td>
                                {{ $purchase->supplier ?: '—' }}
                                @if($purchase->notes)
                                    <div class="cell-sub">{{ Str::limit($purchase->notes, 60) }}</div>
                                @endif
                            </td>
                            <td class="text-end fw-semibold">₹{{ number_format($displayTotal, 2) }}</td>
                            <td class="text-center text-nowrap">
                                @can('view', $purchase)
                                    <a href="{{ route('purchases.show', $purchase) }}?project_id={{ $project->id }}" class="btn-action" title="View"><i class="bi bi-eye"></i></a>
                                @endcan
                                @can('update', $purchase)
                                    <a href="{{ route('projects.edit-purchase', [$project, $purchase]) }}" class="btn-action" title="Edit"><i class="bi bi-pencil"></i></a>
                                @endcan
                                @can('delete', $purchase)
                                    <form method="post" action="{{ route('purchases.destroy', $purchase) }}" class="d-inline" onsubmit="return confirm('Delete this purchase?')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn-action text-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    @endcan

    {{-- ── EXPENSES TAB ── --}}
    @can('viewAny', App\Models\Expense::class)
    <div class="tab-pane fade" id="expenses" role="tabpanel">
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Expenses — Total: <strong>₹{{ number_format($financials['expenses_total'], 2) }}</strong></h6>
            @can('create', App\Models\Expense::class)
                <a href="{{ route('expenses.create', ['project_id' => $project->id, 'from' => 'project']) }}" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-circle me-1"></i>Add Expense
                </a>
            @endcan
        </div>
        @if ($expenses->isEmpty())
            <div class="empty-state"><i class="bi bi-receipt d-block"></i><p>No expenses yet.</p></div>
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr>
                        <th>Date</th>
                        <th>Heading</th>
                        <th class="d-none d-md-table-cell">Category</th>
                        <th class="d-none d-md-table-cell">Method</th>
                        <th class="text-end fw-semibold">Amount</th>
                        <th class="text-center"></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($expenses as $expense)
                        <tr>
                            <td class="text-nowrap">{{ $expense->expense_date?->format('d M Y') ?? '—' }}</td>
                            <td>{{ $expense->heading }}</td>
                            <td class="d-none d-md-table-cell">{{ $expense->category ?? '—' }}</td>
                            <td class="d-none d-md-table-cell">{{ $expense->payment_method ?? '—' }}</td>
                            <td class="text-end fw-semibold">₹{{ number_format((float)$expense->amount, 2) }}</td>
                            <td class="text-center">
                                @can('update', $expense)
                                    <a href="{{ route('expenses.edit', [$expense, 'from' => 'project']) }}" class="btn-action" title="Edit"><i class="bi bi-pencil"></i></a>
                                @endcan
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    @endcan

    {{-- ── MEETINGS TAB ── --}}
    @if($project->category !== 'site')
    <div class="tab-pane fade" id="meetings" role="tabpanel">
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0"><i class="bi bi-journal-text me-1"></i>Meeting History</h6>
            @if (! auth()->user()->isEmployeePortal() && auth()->user()->can('update', $project))
                <button type="button" class="btn btn-sm btn-primary" id="toggleLogMeeting">
                    <i class="bi bi-plus-circle me-1"></i>Log Meeting
                </button>
            @endif
        </div>

        @if (! auth()->user()->isEmployeePortal() && auth()->user()->can('update', $project))
        <div class="p-3 border-bottom" id="logMeetingFormWrap" style="display:none;">
            <form method="post" action="{{ route('projects.meetings.store', $project) }}" id="logMeetingForm">
                @csrf
                <div class="row g-2">
                    <div class="col-sm-6">
                        <label for="log_meeting_at" class="form-label form-label-sm fw-semibold">Date &amp; Time <span class="req">*</span></label>
                        <input type="datetime-local" class="form-control form-control-sm @error('meeting_at') is-invalid @enderror"
                            name="meeting_at" id="log_meeting_at"
                            value="{{ old('meeting_at', now()->format('Y-m-d\TH:i')) }}" required />
                        @error('meeting_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label for="log_purpose" class="form-label form-label-sm fw-semibold">Purpose <span class="req">*</span></label>
                        <input type="text" class="form-control form-control-sm @error('purpose') is-invalid @enderror"
                            name="purpose" id="log_purpose"
                            value="{{ old('purpose') }}" maxlength="500" placeholder="e.g. Site inspection…" required autocomplete="off" />
                        @error('purpose')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="d-flex gap-2 mt-2">
                    <button type="submit" class="btn btn-primary btn-sm">Save</button>
                    <button type="button" class="btn btn-secondary btn-sm" id="cancelLogMeeting">Cancel</button>
                </div>
            </form>
        </div>
        @endif

        @if ($meetings->isEmpty())
            <div class="empty-state"><i class="bi bi-journal-text d-block"></i><p>No meetings logged yet.</p></div>
        @else
            <ul class="feed">
                @foreach ($meetings as $meeting)
                    <li class="feed-item align-items-start">
                        <div class="deadline-date flex-shrink-0">
                            <span class="day">{{ $meeting->meeting_at->day }}</span>
                            <span class="month">{{ $meeting->meeting_at->format('M Y') }}</span>
                        </div>
                        <div class="flex-grow-1 min-w-0">
                            <div class="fw-semibold">{{ $meeting->purpose }}</div>
                            <div class="feed-meta">
                                {{ $meeting->meeting_at->format('h:i A') }}
                                @if ($meeting->createdBy) · {{ $meeting->createdBy->name }} @endif
                                · {{ $meeting->created_at->diffForHumans() }}
                            </div>
                        </div>
                        @if (! auth()->user()->isEmployeePortal() && auth()->user()->can('update', $project))
                            <form method="post" action="{{ route('projects.meetings.destroy', [$project, $meeting]) }}" class="flex-shrink-0 ms-2">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn-action btn-action-danger" onclick="return confirm('Remove this meeting entry?')" title="Delete">
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
    @endif

    {{-- ── EMPLOYEES TAB ── --}}
    @can('update', $project)
    <div class="tab-pane fade" id="tab-employees" role="tabpanel">
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Assigned Employees <span class="badge bg-secondary ms-1">{{ $employees->count() }}</span></h6>
        </div>
        <div class="p-3">
            @if($allEmployees->isEmpty())
                <p class="text-muted small mb-0">No active employees found. <a href="{{ route('employees.create') }}">Add employees first</a>.</p>
            @else
                <form method="post" action="{{ route('projects.employees.sync', $project) }}">
                    @csrf
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        @foreach($allEmployees as $emp)
                        @php $checked = in_array($emp->id, $selectedEmployeeIds); @endphp
                        <div class="form-check form-check-inline border rounded px-3 py-2 {{ $checked ? 'border-primary bg-primary bg-opacity-10' : '' }}" style="cursor:pointer">
                            <input class="form-check-input" type="checkbox" name="employee_ids[]"
                                   value="{{ $emp->id }}" id="projEmpCheck_{{ $emp->id }}"
                                   {{ $checked ? 'checked' : '' }}>
                            <label class="form-check-label d-flex flex-column" for="projEmpCheck_{{ $emp->id }}" style="cursor:pointer">
                                <span class="fw-semibold" style="font-size:.88rem">{{ $emp->name }}</span>
                                @if($emp->designation) <span class="text-muted" style="font-size:.78rem">{{ $emp->designation }}</span> @endif
                            </label>
                        </div>
                        @endforeach
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Save Assignments</button>
                </form>
            @endif
        </div>
    </div>
    @endcan




    {{-- ── RECEIPTS TAB ── --}}
    @can('viewAny', App\Models\ProjectPayment::class)
    <div class="tab-pane fade" id="receipts" role="tabpanel">
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Receipts — Total: <strong>₹{{ number_format($financials['payments_total'], 2) }}</strong></h6>
            @can('create', App\Models\ProjectPayment::class)
                <a href="{{ route('payments.create', ['project_id' => $project->id, 'from' => 'project']) }}" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-circle me-1"></i>Add Receipt
                </a>
            @endcan
        </div>
        @if($payments->isEmpty())
            <div class="empty-state"><i class="bi bi-cash-coin d-block"></i><p>No receipts recorded yet.</p></div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th class="d-none d-sm-table-cell">Reference</th>
                            <th class="d-none d-md-table-cell">Method</th>
                            <th class="text-end fw-semibold">Amount</th>
                            <th class="text-end"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($payments as $pmt)
                        <tr>
                            <td class="text-nowrap">{{ $pmt->payment_date?->format('d M Y') ?? '—' }}</td>
                            <td class="d-none d-sm-table-cell text-muted">{{ $pmt->receipt_reference ?: '—' }}</td>
                            <td class="d-none d-md-table-cell text-muted">{{ $pmt->payment_method ?: '—' }}</td>
                            <td class="text-end fw-semibold text-success">₹{{ number_format((float)$pmt->amount_received, 2) }}</td>
                            <td class="text-end">
                                @can('update', $pmt)
                                    <a href="{{ route('payments.edit', $pmt) }}?from=project" class="btn-action" title="Edit"><i class="bi bi-pencil"></i></a>
                                @endcan
                                @can('delete', $pmt)
                                    <form method="post" action="{{ route('payments.destroy', $pmt) }}" class="d-inline" onsubmit="return confirm('Delete this receipt?')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn-action text-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    @endcan

    {{-- ── LEDGER TAB ── --}}
    @canany(['viewAny'], [App\Models\ProjectPayment::class, App\Models\Purchase::class, App\Models\Expense::class])
    <div class="tab-pane fade" id="ledger" role="tabpanel">

        @php
            $ledgerEntries = collect();

            foreach ($payments as $pmt) {
                $ledgerEntries->push([
                    'date'        => $pmt->payment_date,
                    'type'        => 'payment',
                    'heading'     => $pmt->receipt_reference ? 'Receipt #'.$pmt->receipt_reference : 'Client Payment',
                    'category'    => 'Collection',
                    'detail'      => $pmt->payment_method,
                    'credit'      => (float) $pmt->amount_received,
                    'debit'       => 0.0,
                ]);
            }

            foreach ($purchases as $pur) {
                $isBatch = $pur->items->isNotEmpty();
                $purAmt  = $isBatch
                    ? (float) $pur->items->where('project_id', $project->id)->sum('line_total')
                    : (float) ($pur->total_amount ?? $pur->line_total);
                $ledgerEntries->push([
                    'date'        => $pur->purchase_date,
                    'type'        => 'purchase',
                    'heading'     => 'Purchase',
                    'category'    => 'Purchase',
                    'detail'      => $pur->notes ?: null,
                    'credit'      => 0.0,
                    'debit'       => $purAmt,
                ]);
            }

            foreach ($expenses as $exp) {
                $ledgerEntries->push([
                    'date'        => $exp->expense_date,
                    'type'        => 'expense',
                    'heading'     => $exp->heading,
                    'category'    => $exp->category ?? 'Expense',
                    'detail'      => $exp->category,
                    'credit'      => 0.0,
                    'debit'       => (float) $exp->amount,
                ]);
            }

            $discountAmt = (float) ($project->discount ?? 0);
            if ($discountAmt > 0) {
                $ledgerEntries->push([
                    'date'        => today(),
                    'type'        => 'discount',
                    'heading'     => 'Discount Given to Client',
                    'category'    => 'Discount',
                    'detail'      => null,
                    'credit'      => 0.0,
                    'debit'       => $discountAmt,
                ]);
            }

            // Compute running balance on ascending sort, display newest first
            $sorted = $ledgerEntries->sortBy('date')->values();
            $runBal = 0.0;
            $ledgerRows = $sorted->map(function ($e) use (&$runBal) {
                $runBal += $e['credit'] - $e['debit'];
                return array_merge($e, ['balance' => $runBal]);
            })->reverse()->values();

            $totalCredits    = $ledgerEntries->sum('credit');
            $totalDebits     = $ledgerEntries->sum('debit');
            $netBalance      = $totalCredits - $totalDebits;
            $ledgerHeadings  = $ledgerEntries->pluck('heading')->filter()->unique()->sort()->values();
        @endphp

        {{-- Tab header --}}
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Transaction Ledger</h6>
            @can('create', App\Models\ProjectPayment::class)
                <a href="{{ route('payments.create', ['project_id' => $project->id, 'from' => 'project']) }}"
                   class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-circle me-1"></i>Record Collection
                </a>
            @endcan
        </div>

        {{-- Summary strip --}}
        <div class="p-3 border-bottom">
            <div class="row g-2 text-center">
                <div class="col-4">
                    <div class="text-muted small">Total Receipts</div>
                    <div class="fw-semibold text-success">₹{{ number_format($totalCredits, 2) }}</div>
                </div>
                <div class="col-4">
                    <div class="text-muted small">Total Payments</div>
                    <div class="fw-semibold text-danger">₹{{ number_format($totalDebits, 2) }}</div>
                </div>
                <div class="col-4">
                    <div class="text-muted small">Net Balance</div>
                    <div class="fw-semibold {{ $netBalance >= 0 ? 'text-success' : 'text-danger' }}">
                        ₹{{ number_format(abs($netBalance), 2) }}
                        <span class="text-muted small fw-normal">({{ $netBalance >= 0 ? 'surplus' : 'deficit' }})</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Filters --}}
        @if($ledgerRows->isNotEmpty())
        <div class="p-3 border-bottom">
            <div class="row g-2 align-items-center">
                <div class="col-sm-4 col-md-3">
                    <div class="cs-wrapper cs-sm" id="ledgerTypeWrapper">
                        <div class="cs-trigger">
                            <span class="cs-value cs-placeholder">All Types</span>
                            <i class="bi bi-chevron-down cs-arrow"></i>
                        </div>
                        <div class="cs-panel">
                            <div class="cs-list">
                                <div class="cs-item" data-value="">All Types</div>
                                <div class="cs-item" data-value="Collection">Collection</div>
                                <div class="cs-item" data-value="Purchase">Purchase</div>
                                <div class="cs-item" data-value="Expense">Expense</div>
                                <div class="cs-item" data-value="Discount">Discount</div>
                            </div>
                        </div>
                        <input type="hidden" id="ledgerTypeInput" value="">
                    </div>
                </div>
                <div class="col-sm-5 col-md-4">
                    <div class="cs-wrapper cs-sm" id="ledgerCatWrapper">
                        <div class="cs-trigger">
                            <span class="cs-value cs-placeholder">All Categories</span>
                            <i class="bi bi-chevron-down cs-arrow"></i>
                        </div>
                        <div class="cs-panel">
                            <div class="cs-list">
                                <div class="cs-item" data-value="">All Categories</div>
                                @foreach($ledgerHeadings as $lh)
                                    <div class="cs-item" data-value="{{ $lh }}">{{ $lh }}</div>
                                @endforeach
                            </div>
                        </div>
                        <input type="hidden" id="ledgerCatInput" value="">
                    </div>
                </div>
            </div>
        </div>
        @endif

        @if($ledgerRows->isEmpty())
            <div class="empty-state"><i class="bi bi-journal-bookmark d-block"></i><p>No transactions recorded yet.</p></div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="ledgerTable">
                    <thead>
                        <tr>
                            <th class="text-nowrap">Date</th>
                            <th>Type</th>
                            <th>Category</th>
                            <th class="d-none d-md-table-cell">Subcategory</th>
                            <th class="text-end text-success text-nowrap">Receipts (₹)</th>
                            <th class="text-end text-danger text-nowrap">Payments (₹)</th>
                            <th class="text-end d-none d-lg-table-cell text-nowrap">Balance (₹)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($ledgerRows as $row)
                        <tr data-category="{{ $row['category'] }}"
                            data-heading="{{ $row['heading'] }}">
                            <td class="text-nowrap text-muted small">
                                {{ $row['date']?->format('d M Y') ?? '—' }}
                            </td>
                            <td class="text-nowrap">
                                @if($row['type'] === 'payment')
                                    <span class="badge badge-soft-success">Collection</span>
                                @elseif($row['type'] === 'purchase')
                                    <span class="badge badge-soft-primary">Purchase</span>
                                @elseif($row['type'] === 'discount')
                                    <span class="badge badge-soft-danger">Discount</span>
                                @else
                                    <span class="badge badge-soft-warning">Expense</span>
                                @endif
                            </td>
                            <td>
                                <div style="font-size:.88rem">{{ $row['heading'] }}</div>
                                {{-- Mobile: show detail below heading --}}
                                @if($row['detail'])
                                    <div class="d-md-none text-muted small">{{ $row['detail'] }}</div>
                                @endif
                            </td>
                            <td class="d-none d-md-table-cell text-muted small">{{ $row['detail'] ?? '—' }}</td>
                            <td class="text-end fw-semibold {{ $row['credit'] > 0 ? 'text-success' : 'text-muted' }}">
                                {{ $row['credit'] > 0 ? '₹'.number_format($row['credit'], 2) : '—' }}
                            </td>
                            <td class="text-end fw-semibold {{ $row['debit'] > 0 ? 'text-danger' : 'text-muted' }}">
                                {{ $row['debit'] > 0 ? '₹'.number_format($row['debit'], 2) : '—' }}
                            </td>
                            <td class="text-end d-none d-lg-table-cell {{ $row['balance'] >= 0 ? 'text-success' : 'text-danger' }}">
                                ₹{{ number_format(abs($row['balance']), 2) }}
                                @if($row['balance'] < 0)<span class="small text-muted"> Dr</span>@endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="table-light fw-semibold" id="ledgerTotalsRow">
                        <tr>
                            <td colspan="4" class="text-end text-muted small d-none d-md-table-cell">Totals</td>
                            <td colspan="2" class="text-end text-muted small d-md-none">Totals</td>
                            <td class="text-end text-success">₹{{ number_format($totalCredits, 2) }}</td>
                            <td class="text-end text-danger">₹{{ number_format($totalDebits, 2) }}</td>
                            <td class="text-end d-none d-lg-table-cell {{ $netBalance >= 0 ? 'text-success' : 'text-danger' }}">
                                ₹{{ number_format(abs($netBalance), 2) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div class="p-3 text-center text-muted small" id="ledgerNoResults" style="display:none;">
                No transactions match your filters.
            </div>
        @endif
    </div>
    @endcanany
    @endif

</div>{{-- end tab-content --}}
@endsection

@push('scripts')
<script>
(function () {
    /* ── Ledger filters ── */
    (function () {
        var table     = document.getElementById('ledgerTable');
        var noResults = document.getElementById('ledgerNoResults');
        if (!table) return;

        var rows       = Array.from(table.querySelectorAll('tbody tr'));
        var typeInput  = document.getElementById('ledgerTypeInput');
        var catInput   = document.getElementById('ledgerCatInput');

        var activeType = '';
        var activeCat  = '';

        function applyFilters() {
            var visible = 0;
            rows.forEach(function (row) {
                var matchType = activeType === '' || row.dataset.category === activeType;
                var matchCat  = activeCat  === '' || row.dataset.heading  === activeCat;
                row.style.display = (matchType && matchCat) ? '' : 'none';
                if (matchType && matchCat) visible++;
            });
            if (noResults) noResults.style.display = visible === 0 ? '' : 'none';
        }

        if (document.getElementById('ledgerTypeWrapper')) {
            var csType    = new CustomSelect('ledgerTypeWrapper');
            var origType  = csType._select.bind(csType);
            csType._select = function (v, l) { origType(v, l); typeInput.value = v; activeType = v; applyFilters(); };
        }

        if (document.getElementById('ledgerCatWrapper')) {
            var csCat    = new CustomSelect('ledgerCatWrapper');
            var origCat  = csCat._select.bind(csCat);
            csCat._select = function (v, l) { origCat(v, l); catInput.value = v; activeCat = v; applyFilters(); };
        }
    })();

    /* ── Discount toggle ── */
    (function () {
        var toggle  = document.getElementById('toggleDiscountForm');
        var wrap    = document.getElementById('discountFormWrap');
        var cancel  = document.getElementById('cancelDiscountForm');
        if (!toggle) return;
        toggle.addEventListener('click', function () { wrap.style.display = wrap.style.display === 'none' ? '' : 'none'; });
        if (cancel) cancel.addEventListener('click', function () { wrap.style.display = 'none'; });
    })();

    /* ── Log meeting toggle ── */
    var toggleLog = document.getElementById('toggleLogMeeting');
    if (toggleLog) {
        var logWrap = document.getElementById('logMeetingFormWrap');
        var cancelLog = document.getElementById('cancelLogMeeting');
        @if ($errors->has('meeting_at') || $errors->has('purpose'))
        if (logWrap) logWrap.style.display = '';
        var meetingsTab = document.querySelector('[href="#meetings"]');
        if (meetingsTab) new bootstrap.Tab(meetingsTab).show();
        @endif
        toggleLog.addEventListener('click', function () {
            logWrap.style.display = logWrap.style.display === 'none' ? '' : 'none';
        });
        if (cancelLog) cancelLog.addEventListener('click', function () { logWrap.style.display = 'none'; });
    }


})();
</script>
@endpush
