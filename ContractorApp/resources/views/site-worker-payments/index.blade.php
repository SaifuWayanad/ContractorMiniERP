@extends('layouts.app')

@section('title', 'Site Worker Payments')

@section('content')
<x-page-header title="Site Worker Payments" subtitle="Payment records for site workers.">
    <x-slot:actions>
        @if($filters['project_id'])
            @can('create', App\Models\SiteWorkerPayment::class)
                <a href="{{ route('site-worker-payments.generate', $filters['project_id']) }}" class="btn btn-primary btn-sm">
                    <i class="bi bi-calculator me-1"></i>Generate Payments
                </a>
            @endcan
        @endif
    </x-slot:actions>
</x-page-header>

<form method="get" action="{{ route('site-worker-payments.index') }}" class="mb-4" id="swpFilterForm">
    <div class="row g-2 align-items-end">
        <div class="col-sm-6 col-md-3">
            <div class="cs-wrapper cs-sm" id="swpProjectWrapper">
                <div class="cs-trigger">
                    <span class="cs-value {{ $filters['project_id'] ? '' : 'cs-placeholder' }}">{{ $filters['project_id'] ? ($projects[$filters['project_id']] ?? 'All Projects') : 'All Projects' }}</span>
                    <i class="bi bi-chevron-down cs-arrow"></i>
                </div>
                <div class="cs-panel">
                    <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search…"></div>
                    <div class="cs-list">
                        <div class="cs-item" data-value="">All Projects</div>
                        @foreach($projects as $pid => $pname)
                            <div class="cs-item" data-value="{{ $pid }}">{{ $pname }}</div>
                        @endforeach
                    </div>
                </div>
                <input type="hidden" name="project_id" id="swpProjectInput" value="{{ $filters['project_id'] ?? '' }}">
            </div>
        </div>
        <div class="col-sm-6 col-md-2">
            <div class="cs-wrapper cs-sm" id="swpStatusWrapper">
                <div class="cs-trigger">
                    <span class="cs-value {{ $filters['status'] ? '' : 'cs-placeholder' }}">{{ $filters['status'] ? ucfirst($filters['status']) : 'All Statuses' }}</span>
                    <i class="bi bi-chevron-down cs-arrow"></i>
                </div>
                <div class="cs-panel">
                    <div class="cs-list">
                        <div class="cs-item" data-value="">All Statuses</div>
                        @foreach($statuses as $val => $label)
                            <div class="cs-item" data-value="{{ $val }}">{{ $label }}</div>
                        @endforeach
                    </div>
                </div>
                <input type="hidden" name="status" id="swpStatusInput" value="{{ $filters['status'] ?? '' }}">
            </div>
        </div>
        @if($filters['project_id'] || $filters['status'])
            <div class="col-auto">
                <a href="{{ route('site-worker-payments.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
            </div>
        @endif
    </div>
</form>

@if($payments->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-cash-coin" title="No payment records" message="Generate payment records from a site project page." />
    </div>
@else
    <x-table-card :paginator="$payments">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>Worker</th>
                    <th class="d-none d-sm-table-cell">Period</th>
                    <th class="d-none d-md-table-cell">Project</th>
                    <th class="d-none d-md-table-cell text-center">Days</th>
                    <th class="text-end">Amount</th>
                    <th>Status</th>
                    <th class="text-end"><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach($payments as $payment)
                <tr>
                    <td>
                        <span class="fw-semibold">{{ $payment->siteWorker->name ?? '—' }}</span>
                        <div class="cell-sub d-sm-none text-muted small">{{ $payment->periodLabel() }}</div>
                    </td>
                    <td class="d-none d-sm-table-cell text-muted small">{{ $payment->periodLabel() }}</td>
                    <td class="d-none d-md-table-cell text-muted">{{ $payment->project->name ?? '—' }}</td>
                    <td class="d-none d-md-table-cell text-center">
                        <span title="Full days">{{ $payment->full_days }}F</span>
                        @if($payment->half_days > 0) · <span title="Half days">{{ $payment->half_days }}H</span> @endif
                    </td>
                    <td class="text-end fw-semibold">₹{{ number_format($payment->total_amount, 2) }}</td>
                    <td>
                        <span class="badge {{ $payment->status->badgeClass() }}">{{ $payment->status->label() }}</span>
                        @if($payment->payment_date)
                            <div class="text-muted small">{{ $payment->payment_date->format('d M Y') }}</div>
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="dropdown">
                            <button class="btn btn-icon btn-sm" data-bs-toggle="dropdown" aria-label="Actions"><i class="bi bi-three-dots-vertical"></i></button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                @can('update', $payment)
                                    @if($payment->status->value === 'pending')
                                        <li>
                                            <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#markPaidModal{{ $payment->id }}">
                                                <i class="bi bi-check-circle me-2"></i>Mark as Paid
                                            </button>
                                        </li>
                                    @endif
                                @endcan
                                @can('delete', $payment)
                                    @if($payment->status->value === 'pending')
                                        <li><hr class="dropdown-divider" /></li>
                                        <li><x-delete-button :action="route('site-worker-payments.destroy', $payment)" class="dropdown-item text-danger" title="Delete payment record?" confirm="Delete this payment record? This cannot be undone." /></li>
                                    @endif
                                @endcan
                            </ul>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </x-table-card>

    {{-- Mark Paid modals --}}
    @foreach($payments as $payment)
        @if($payment->status->value === 'pending')
        <div class="modal fade" id="markPaidModal{{ $payment->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-sm">
                <div class="modal-content">
                    <form method="post" action="{{ route('site-worker-payments.mark-paid', $payment) }}">
                        @csrf
                        @method('PATCH')
                        <div class="modal-header">
                            <h5 class="modal-title"><i class="bi bi-check-circle me-2"></i>Mark as Paid</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <p class="text-muted small mb-3">{{ $payment->siteWorker->name ?? '' }} — ₹{{ number_format($payment->total_amount, 2) }}</p>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Payment Date <span class="text-danger">*</span></label>
                                <input type="date" class="form-control form-control-sm" name="payment_date" value="{{ today()->toDateString() }}" required />
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Payment Method</label>
                                <input type="text" class="form-control form-control-sm" name="payment_method" value="{{ $payment->payment_method }}" placeholder="Cash, Bank Transfer…" maxlength="60" />
                            </div>
                            <div class="mb-2">
                                <label class="form-label fw-semibold">Reference</label>
                                <input type="text" class="form-control form-control-sm" name="reference_number" value="{{ $payment->reference_number }}" maxlength="80" />
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-success btn-sm">Confirm Paid</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @endif
    @endforeach
@endif

@push('scripts')
<script>
(function () {
    var form = document.getElementById('swpFilterForm');
    var projectCs = new CustomSelect('swpProjectWrapper');
    var projectIn = document.getElementById('swpProjectInput');
    var origP = projectCs._select.bind(projectCs);
    projectCs._select = function(v, l) { origP(v, l); projectIn.value = v; form.submit(); };

    var statusCs = new CustomSelect('swpStatusWrapper');
    var statusIn = document.getElementById('swpStatusInput');
    var origS = statusCs._select.bind(statusCs);
    statusCs._select = function(v, l) { origS(v, l); statusIn.value = v; form.submit(); };
})();
</script>
@endpush
@endsection
