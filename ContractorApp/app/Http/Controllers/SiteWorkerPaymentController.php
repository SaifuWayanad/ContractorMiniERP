<?php

namespace App\Http\Controllers;

use App\Enums\SiteWorkerPaymentStatus;
use App\Models\SalaryPaymentMethod;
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

        $periods = SiteWorkerPayment::query()
            ->selectRaw('period_start, period_end, COUNT(*) as worker_count, SUM(total_amount) as total_amount, MIN(payment_date) as payment_date, MIN(payment_method) as payment_method')
            ->groupBy('period_start', 'period_end')
            ->orderByDesc('period_start')
            ->paginate($this->perPage())
            ->withQueryString();

        return view('site-worker-payments.index', [
            'periods' => $periods,
        ]);
    }

    public function showPeriod(Request $request): View
    {
        $this->authorize('viewAny', SiteWorkerPayment::class);

        $periodStart = $request->string('period_start')->value();
        $periodEnd   = $request->string('period_end')->value();

        abort_if(! $periodStart || ! $periodEnd, 404);

        try {
            $periodStart = \Carbon\Carbon::parse($periodStart)->format('Y-m-d');
            $periodEnd   = \Carbon\Carbon::parse($periodEnd)->format('Y-m-d');
        } catch (\Exception $e) {
            abort(404);
        }

        $payments = SiteWorkerPayment::query()
            ->with(['siteWorker:id,name,trade,daily_rate'])
            ->where('period_start', $periodStart)
            ->where('period_end', $periodEnd)
            ->orderBy('id')
            ->get();

        abort_if($payments->isEmpty(), 404);

        $attendances = SiteWorkerAttendance::whereBetween('date', [$periodStart, $periodEnd])
            ->whereIn('site_worker_id', $payments->pluck('site_worker_id'))
            ->orderBy('date')
            ->get()
            ->groupBy('site_worker_id');

        $periodDays = \Carbon\CarbonPeriod::create($periodStart, $periodEnd)->toArray();

        return view('site-worker-payments.period', [
            'payments'    => $payments,
            'periodStart' => $periodStart,
            'periodEnd'   => $periodEnd,
            'attendances' => $attendances,
            'periodDays'  => $periodDays,
        ]);
    }

    public function destroyPeriod(Request $request): RedirectResponse
    {
        $this->authorize('viewAny', SiteWorkerPayment::class);

        $periodStart = $request->string('period_start')->value();
        $periodEnd   = $request->string('period_end')->value();

        abort_if(! $periodStart || ! $periodEnd, 404);

        $sample = SiteWorkerPayment::where('period_start', $periodStart)
            ->where('period_end', $periodEnd)
            ->firstOrFail();

        $this->authorize('delete', $sample);

        SiteWorkerPayment::where('period_start', $periodStart)
            ->where('period_end', $periodEnd)
            ->delete();

        return to_route('site-worker-payments.index')
            ->with('toast', 'Payment period deleted.');
    }

    public function generate(Request $request): View
    {
        $this->authorize('create', SiteWorkerPayment::class);

        // Default to current week (Sun–Sat)
        $periodStart = $request->string('period_start')->value()
            ?: Carbon::now()->startOfWeek(Carbon::SUNDAY)->toDateString();
        $periodEnd   = $request->string('period_end')->value()
            ?: Carbon::now()->endOfWeek(Carbon::SATURDAY)->toDateString();

        $workers = SiteWorker::where('status', 'active')
            ->with(['attendances' => fn ($q) => $q->whereBetween('date', [$periodStart, $periodEnd])->orderBy('date')])
            ->orderBy('name')
            ->get();

        $existingPayments = SiteWorkerPayment::whereIn('site_worker_id', $workers->pluck('id'))
            ->where('period_start', $periodStart)
            ->where('period_end', $periodEnd)
            ->get()
            ->keyBy('site_worker_id');

        $summaries = $workers->map(function (SiteWorker $w) use ($existingPayments) {
            $attendances = $w->attendances;
            $payableDays = $attendances->sum(fn ($r) => $r->effectiveUnits());

            return [
                'worker'           => $w,
                'full'             => $attendances->filter(fn ($r) => $r->effectiveUnits() >= 1)->count(),
                'half'             => $attendances->filter(fn ($r) => $r->effectiveUnits() > 0 && $r->effectiveUnits() < 1)->count(),
                'absent'           => $attendances->filter(fn ($r) => $r->effectiveUnits() == 0)->count(),
                'payable_days'     => $payableDays,
                'total_amount'     => round($payableDays * (float) $w->daily_rate, 2),
                'daily_records'    => $attendances,
                'existing_payment' => $existingPayments->get($w->id),
            ];
        });

        return view('site-worker-payments.generate', [
            'periodStart'    => $periodStart,
            'periodEnd'      => $periodEnd,
            'summaries'      => $summaries,
            'paymentMethods' => SalaryPaymentMethod::orderBy('name')->pluck('name'),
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
            'workers.*.amount'       => ['nullable', 'numeric', 'min:0'],
            'payment_date'           => ['required', 'date'],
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

                $summary = $worker->attendanceSummary($data['period_start'], $data['period_end']);
                $amount  = isset($row['amount']) && $row['amount'] !== ''
                    ? (float) $row['amount']
                    : $summary['total_amount'];

                SiteWorkerPayment::updateOrCreate(
                    [
                        'site_worker_id' => $worker->id,
                        'period_start'   => $data['period_start'],
                        'period_end'     => $data['period_end'],
                    ],
                    [
                        'full_days'        => $summary['full'],
                        'half_days'        => $summary['half'],
                        'absent_days'      => $summary['absent'],
                        'daily_rate'       => $worker->daily_rate,
                        'total_amount'     => $amount,
                        'status'           => SiteWorkerPaymentStatus::Paid->value,
                        'payment_date'     => $data['payment_date'],
                        'payment_method'   => $data['payment_method'] ?? null,
                        'reference_number' => $data['reference_number'] ?? null,
                        'notes'            => $data['notes'] ?? null,
                    ]
                );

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

        $siteWorkerPayment->delete();

        return back()->with('toast', 'Payment record deleted.');
    }
}
