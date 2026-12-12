<?php

namespace App\Http\Controllers;

use App\Enums\SiteWorkerAttendanceStatus;
use App\Models\SiteWorker;
use App\Models\SiteWorkerAttendance;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SiteWorkerAttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', SiteWorkerAttendance::class);

        $filters = [
            'month' => $request->string('month')->value() ?: now()->format('Y-m'),
        ];

        [$y, $m] = explode('-', $filters['month']);

        // Fetch all records for the month, group into weeks (Sun–Sat) in PHP
        $records = SiteWorkerAttendance::query()
            ->whereYear('date', $y)
            ->whereMonth('date', $m)
            ->get(['site_worker_id', 'date', 'status', 'units']);

        // Group by week_start (Sunday)
        $weeks = $records
            ->groupBy(fn ($r) => \Carbon\Carbon::parse($r->date)
                ->startOfWeek(\Carbon\Carbon::SUNDAY)
                ->toDateString())
            ->map(function ($rows, $weekStartStr) {
                $weekStart = \Carbon\Carbon::parse($weekStartStr);
                $weekEnd   = $weekStart->copy()->endOfWeek(\Carbon\Carbon::SATURDAY);

                $totalUnits   = $rows->sum(function ($r) {
                    if ($r->units !== null) return (float) $r->units;
                    return match ($r->status) { 'full' => 1.0, 'half' => 0.5, default => 0.0 };
                });
                $workerCount  = $rows->pluck('site_worker_id')->unique()->count();
                $daysRecorded = $rows->pluck('date')->unique()->count();

                return (object) [
                    'week_start'    => $weekStartStr,
                    'week_end'      => $weekEnd->toDateString(),
                    'week_start_co' => $weekStart,
                    'week_end_co'   => $weekEnd,
                    'total_units'   => $totalUnits,
                    'worker_count'  => $workerCount,
                    'days_recorded' => $daysRecorded,
                ];
            })
            ->sortByDesc('week_start')
            ->values();

        return view('site-worker-attendances.index', [
            'weeks'   => $weeks,
            'filters' => $filters,
        ]);
    }

    public function pdf(Request $request): \Illuminate\Http\Response
    {
        $this->authorize('viewAny', SiteWorkerAttendance::class);

        $month = $request->string('month')->value() ?: now()->format('Y-m');
        [$y, $m] = explode('-', $month);

        $records = SiteWorkerAttendance::query()
            ->with('siteWorker:id,name,trade,daily_rate')
            ->whereYear('date', $y)
            ->whereMonth('date', $m)
            ->get();

        // Build a worker → date → status map
        $days = collect(range(1, cal_days_in_month(CAL_GREGORIAN, (int) $m, (int) $y)));

        $byWorker = $records->groupBy('site_worker_id')->map(function ($rows) use ($days, $m, $y) {
            $worker    = $rows->first()->siteWorker;
            $byDate    = $rows->keyBy(fn ($r) => (int) date('j', strtotime($r->date)));
            $present   = $rows->where('status', 'full')->count();
            $half      = $rows->where('status', 'half')->count();
            $absent    = $rows->where('status', 'absent')->count();
            $earned    = $rows->sum(fn ($r) => $r->payableAmount());

            return compact('worker', 'byDate', 'present', 'half', 'absent', 'earned');
        })->sortBy(fn ($row) => $row['worker']?->name ?? '');

        $contractor  = auth()->user()?->contractor;
        $monthLabel  = \Carbon\Carbon::createFromDate($y, $m, 1)->format('F Y');

        $pdf = Pdf::loadView('site-worker-attendances.pdf', compact(
            'byWorker', 'days', 'monthLabel', 'contractor', 'y', 'm'
        ))->setPaper('a4', 'landscape');

        return $pdf->download("attendance-{$month}.pdf");
    }

    public function showDate(string $date): View
    {
        $this->authorize('viewAny', SiteWorkerAttendance::class);

        $records = SiteWorkerAttendance::query()
            ->with(['siteWorker:id,name,trade'])
            ->whereDate('date', $date)
            ->orderBy('status')
            ->orderByRaw("(SELECT name FROM site_workers WHERE site_workers.id = site_worker_id)")
            ->get();

        return view('site-worker-attendances.show-date', [
            'date'    => $date,
            'records' => $records,
        ]);
    }

    public function mark(Request $request): View
    {
        $this->authorize('create', SiteWorkerAttendance::class);

        // Resolve the Sunday of the requested week
        $weekStart = $request->string('week_start')->value() ?: today()->startOfWeek(\Carbon\Carbon::SUNDAY)->toDateString();
        $weekStart = \Carbon\Carbon::parse($weekStart)->startOfWeek(\Carbon\Carbon::SUNDAY);
        $weekEnd   = $weekStart->copy()->endOfWeek(\Carbon\Carbon::SATURDAY);

        $workers = SiteWorker::where('status', 'active')->orderBy('name')->get();

        // Load all attendance for this week, keyed by worker_id → date_string
        $existing = SiteWorkerAttendance::whereBetween('date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->get()
            ->groupBy('site_worker_id')
            ->map(fn ($rows) => $rows->keyBy(fn ($r) => $r->date->toDateString()));

        // Build the 7 dates for the week
        $days = collect();
        for ($i = 0; $i < 7; $i++) {
            $days->push($weekStart->copy()->addDays($i));
        }

        return view('site-worker-attendances.mark', [
            'weekStart' => $weekStart,
            'weekEnd'   => $weekEnd,
            'days'      => $days,
            'workers'   => $workers,
            'existing'  => $existing,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', SiteWorkerAttendance::class);

        $data = $request->validate([
            'week_start'              => ['required', 'date'],
            'att'                     => ['required', 'array'],
            'att.*.worker_id'         => ['required', 'integer', 'exists:site_workers,id'],
            'att.*.days'              => ['required', 'array'],
            'att.*.days.*'            => ['nullable', 'numeric', 'in:0,0.5,1,1.5,2'],
        ]);

        $saved = $updated = 0;
        $unitToStatus = fn (float $u): string => $u >= 1 ? 'full' : ($u > 0 ? 'half' : 'absent');

        foreach ($data['att'] as $row) {
            $worker = SiteWorker::find($row['worker_id']);
            if (! $worker) {
                continue;
            }
            foreach ($row['days'] as $dateString => $unitsRaw) {
                $units = (float) ($unitsRaw ?? 0);

                $att   = SiteWorkerAttendance::firstOrNew([
                    'site_worker_id' => $worker->id,
                    'date'           => $dateString,
                ]);
                $isNew = ! $att->exists;

                $att->fill([
                    'units'               => $units,
                    'status'              => $unitToStatus($units),
                    'daily_rate_snapshot' => $worker->daily_rate,
                ])->save();

                $isNew ? $saved++ : $updated++;
            }
        }

        return to_route('site-worker-attendances.mark', ['week_start' => $data['week_start']])
            ->with('toast', "Attendance saved — {$saved} added, {$updated} updated.");
    }

    public function destroy(SiteWorkerAttendance $siteWorkerAttendance): RedirectResponse
    {
        $this->authorize('delete', $siteWorkerAttendance);

        $siteWorkerAttendance->delete();

        return back()->with('toast', 'Attendance record removed.');
    }
}
