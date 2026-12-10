<?php

namespace App\Http\Controllers;

use App\Enums\SiteWorkerPaymentStatus;
use App\Models\SiteWorker;
use App\Models\SiteWorkerAttendance;
use App\Models\SiteWorkerPayment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SiteWorkerPaymentController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', SiteWorkerPayment::class);

        $filters = [
            'site_worker_id' => $request->integer('site_worker_id') ?: null,
            'status'         => $request->string('status')->value() ?: null,
        ];

        $payments = SiteWorkerPayment::query()
            ->with(['siteWorker:id,name'])
            ->when($filters['site_worker_id'], fn (Builder $q, int $wid) => $q->where('site_worker_id', $wid))
            ->when($filters['status'], fn (Builder $q, string $s) => $q->where('status', $s))
            ->orderByDesc('period_end')
            ->paginate($this->perPage())
            ->withQueryString();

        return view('site-worker-payments.index', [
            'payments'    => $payments,
            'filters'     => $filters,
            'siteWorkers' => SiteWorker::orderBy('name')->pluck('name', 'id'),
            'statuses'    => SiteWorkerPaymentStatus::options(),
        ]);
    }

    public function generate(Request $request): View
    {
        $this->authorize('create', SiteWorkerPayment::class);

        // Default to current week (Mon–Sun)
        $periodStart = $request->string('period_start')->value()
            ?: Carbon::now()->startOfWeek(Carbon::MONDAY)->toDateString();
        $periodEnd   = $request->string('period_end')->value()
            ?: Carbon::now()->endOfWeek(Carbon::SUNDAY)->toDateString();

        $workers = SiteWorker::where('status', 'active')->orderBy('name')->get();

        $summaries = $workers->map(function (SiteWorker $w) use ($periodStart, $periodEnd) {
            $summary = $w->attendanceSummary($periodStart, $periodEnd);

            $existingPayment = SiteWorkerPayment::where('site_worker_id', $w->id)
                ->where('period_start', $periodStart)
                ->where('period_end', $periodEnd)
                ->first();

            return array_merge($summary, [
                'worker'           => $w,
                'existing_payment' => $existingPayment,
            ]);
        });

        return view('site-worker-payments.generate', [
            'periodStart' => $periodStart,
            'periodEnd'   => $periodEnd,
            'summaries'   => $summaries,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', SiteWorkerPayment::class);

        $data = $request->validate([
            'period_start'           => ['required', 'date'],
            'period_end'             => ['required', 'date', 'after_or_equal:period_start'],
            'workers'                => ['required', 'array', 'min:1'],
            'workers.*.worker_id'    => ['required', 'integer', 'exists:site_workers,id'],
            'workers.*.include'      => ['sometimes', 'boolean'],
            'payment_method'         => ['nullable', 'string', 'max:60'],
            'reference_number'       => ['nullable', 'string', 'max:80'],
            'notes'                  => ['nullable', 'string', 'max:2000'],
        ]);

        $created = 0;

        DB::transaction(function () use ($data, &$created) {
            foreach ($data['workers'] as $row) {
                if (empty($row['include'])) {
                    continue;
                }

                $worker = SiteWorker::find($row['worker_id']);
                if (! $worker) {
                    continue;
                }

                $exists = SiteWorkerPayment::where('site_worker_id', $worker->id)
                    ->where('period_start', $data['period_start'])
                    ->where('period_end', $data['period_end'])
                    ->exists();

                if ($exists) {
                    continue;
                }

                $summary = $worker->attendanceSummary($data['period_start'], $data['period_end']);

                SiteWorkerPayment::create([
                    'site_worker_id'   => $worker->id,
                    'period_start'     => $data['period_start'],
                    'period_end'       => $data['period_end'],
                    'full_days'        => $summary['full'],
                    'half_days'        => $summary['half'],
                    'absent_days'      => $summary['absent'],
                    'daily_rate'       => $worker->daily_rate,
                    'total_amount'     => $summary['total_amount'],
                    'status'           => SiteWorkerPaymentStatus::Pending->value,
                    'payment_method'   => $data['payment_method'] ?? null,
                    'reference_number' => $data['reference_number'] ?? null,
                    'notes'            => $data['notes'] ?? null,
                ]);

                $created++;
            }
        });

        return to_route('site-worker-payments.index')
            ->with('toast', "{$created} payment record(s) generated.");
    }

    public function markPaid(Request $request, SiteWorkerPayment $siteWorkerPayment): RedirectResponse
    {
        $this->authorize('update', $siteWorkerPayment);

        $data = $request->validate([
            'payment_date'     => ['required', 'date'],
            'payment_method'   => ['nullable', 'string', 'max:60'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes'            => ['nullable', 'string', 'max:2000'],
        ]);

        $siteWorkerPayment->update(array_merge($data, [
            'status' => SiteWorkerPaymentStatus::Paid->value,
        ]));

        return back()->with('toast', "Payment for \"{$siteWorkerPayment->siteWorker->name}\" marked as paid.");
    }

    public function destroy(SiteWorkerPayment $siteWorkerPayment): RedirectResponse
    {
        $this->authorize('delete', $siteWorkerPayment);

        if ($siteWorkerPayment->status === SiteWorkerPaymentStatus::Paid) {
            return back()->with('toast', 'Cannot delete a paid payment record.');
        }

        $siteWorkerPayment->delete();

        return back()->with('toast', 'Payment record deleted.');
    }
}
