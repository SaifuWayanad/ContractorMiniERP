@extends('layouts.app')

@section('title', 'Site Worker Payments')

@section('content')
<x-page-header title="Site Worker Payments" subtitle="Weekly payment records for site workers.">
    <x-slot:actions>
        @can('create', App\Models\SiteWorkerPayment::class)
            <a href="{{ route('site-worker-payments.generate') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-calculator me-1"></i>Generate Payments
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

@if($periods->isEmpty())
    <div class="card">
        <x-empty-state icon="bi-cash-coin" title="No payment records" message="Generate weekly payment records using the button above." />
    </div>
@else
    <x-table-card :paginator="$periods">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>Period</th>
                    <th class="text-center d-none d-md-table-cell">Workers</th>
                    <th class="d-none d-sm-table-cell">Payment Info</th>
                    <th class="text-end">Total Amount</th>
                    <th class="text-end"><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach($periods as $period)
                @php
                    $start = \Carbon\Carbon::parse($period->period_start);
                    $end   = \Carbon\Carbon::parse($period->period_end);
                    $label = $start->format('d M') . ' – ' . $end->format('d M Y');
                    $ps    = $start->format('Y-m-d');
                    $pe    = $end->format('Y-m-d');
                @endphp
                <tr>
                    <td>
                        <span class="fw-semibold">{{ $label }}</span>
                        <div class="text-muted small d-md-none">{{ $period->worker_count }} worker{{ $period->worker_count != 1 ? 's' : '' }}</div>
                    </td>
                    <td class="text-center d-none d-md-table-cell text-muted">
                        {{ $period->worker_count }} worker{{ $period->worker_count != 1 ? 's' : '' }}
                    </td>
                    <td class="d-none d-sm-table-cell text-muted small">
                        @if($period->payment_date)
                            <div>{{ \Carbon\Carbon::parse($period->payment_date)->format('d M Y') }}</div>
                        @endif
                        @if($period->payment_method)
                            <div>{{ $period->payment_method }}</div>
                        @endif
                    </td>
                    <td class="text-end fw-semibold">₹{{ number_format($period->total_amount, 2) }}</td>
                    <td class="text-end">
                        <div class="d-flex gap-1 justify-content-end align-items-center">
                            <a href="{{ route('site-worker-payments.period', ['period_start' => $ps, 'period_end' => $pe]) }}"
                               class="btn btn-sm btn-outline-primary" title="View details">
                                <i class="bi bi-eye me-1"></i>View
                            </a>
                            <form method="post"
                                  action="{{ route('site-worker-payments.destroy-period') }}"
                                  class="d-inline"
                                  data-confirm="Delete all {{ $period->worker_count }} payment record(s) for {{ $label }}? This cannot be undone."
                                  data-confirm-title="Delete payment period?"
                                  data-confirm-variant="danger">
                                @csrf @method('DELETE')
                                <input type="hidden" name="period_start" value="{{ $ps }}" />
                                <input type="hidden" name="period_end" value="{{ $pe }}" />
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete period">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </x-table-card>
@endif
@endsection
