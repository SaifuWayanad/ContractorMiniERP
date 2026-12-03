<?php

namespace App\Http\Controllers;

use App\Enums\SiteWorkerPaymentStatus;
use App\Models\Project;
use App\Models\SiteWorker;
use App\Models\SiteWorkerAttendance;
use App\Models\SiteWorkerPayment;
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
            'project_id' => $request->integer('project_id') ?: null,
            'status'     => $request->string('status')->value() ?: null,
        ];

        $payments = SiteWorkerPayment::query()
            ->with(['siteWorker:id,name', 'project:id,name'])
            ->when($filters['project_id'], fn (Builder $q, int $pid) => $q->where('project_id', $pid))
            ->when($filters['status'], fn (Builder $q, string $s) => $q->where('status', $s))
            ->orderByDesc('period_end')
            ->orderBy('project_id')
            ->paginate($this->perPage())
            ->withQueryString();

        return view('site-worker-payments.index', [
            'payments'  => $payments,
            'filters'   => $filters,
            'projects'  => Project::where('category', 'site')->orderBy('name')->pluck('name', 'id'),
            'statuses'  => SiteWorkerPaymentStatus::options(),
        ]);
    }

    public function generate(Request $request, Project $project): View
    {
        $this->authorize('create', SiteWorkerPayment::class);

        $periodStart = $request->string('period_start')->value() ?: now()->startOfWeek()->toDateString();
        $periodEnd   = $request->string('period_end')->value()   ?: now()->endOfWeek()->toDateString();

        $workers = SiteWorker::where('project_id', $project->id)
            ->orderBy('name')
            ->get();

        // Calculate attendance summary for each worker in the period
        $summaries = $workers->map(function (SiteWorker $w) use ($periodStart, $periodEnd) {
            $summary = $w->attendanceSummary($periodStart, $periodEnd);

            // Check if already paid for this period
            $existingPayment = SiteWorkerPayment::where('site_worker_id', $w->id)
                ->where('period_start', $periodStart)
                ->where('period_end', $periodEnd)
                ->first();

            return array_merge($summary, [
                'worker'          => $w,
                'existing_payment' => $existingPayment,
            ]);
        });

        return view('site-worker-payments.generate', [
            'project'     => $project,
            'periodStart' => $periodStart,
            'periodEnd'   => $periodEnd,
            'summaries'   => $summaries,
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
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

        DB::transaction(function () use ($data, $project, &$created) {
            foreach ($data['workers'] as $row) {
                if (empty($row['include'])) {
                    continue;
                }

                $worker = SiteWorker::find($row['worker_id']);
                if (! $worker || $worker->project_id !== $project->id) {
                    continue;
                }

                $summary = $worker->attendanceSummary($data['period_start'], $data['period_end']);

                // Skip if already paid for this period (unique constraint protection)
                $exists = SiteWorkerPayment::where('site_worker_id', $worker->id)
                    ->where('period_start', $data['period_start'])
                    ->where('period_end', $data['period_end'])
                    ->exists();

                if ($exists) {
                    continue;
                }

                SiteWorkerPayment::create([
                    'contractor_id'    => $project->contractor_id,
                    'site_worker_id'   => $worker->id,
                    'project_id'       => $project->id,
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

        return to_route('site-worker-payments.index', ['project_id' => $project->id])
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
