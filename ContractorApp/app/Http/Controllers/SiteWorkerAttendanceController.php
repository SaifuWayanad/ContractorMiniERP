<?php

namespace App\Http\Controllers;

use App\Enums\SiteWorkerAttendanceStatus;
use App\Models\SiteWorker;
use App\Models\SiteWorkerAttendance;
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

        $dates = SiteWorkerAttendance::query()
            ->selectRaw('date,
                COUNT(*) as total,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as present_count,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as half_count,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as absent_count',
                ['full', 'half', 'absent'])
            ->whereYear('date', $y)
            ->whereMonth('date', $m)
            ->groupBy('date')
            ->orderByDesc('date')
            ->paginate($this->perPage())
            ->withQueryString();

        return view('site-worker-attendances.index', [
            'dates'   => $dates,
            'filters' => $filters,
        ]);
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

        $date    = $request->string('date')->value() ?: today()->toDateString();
        $workers = SiteWorker::where('status', 'active')->orderBy('name')->get();

        $existing = SiteWorkerAttendance::whereDate('date', $date)
            ->get()
            ->keyBy('site_worker_id');

        return view('site-worker-attendances.mark', [
            'date'     => $date,
            'workers'  => $workers,
            'existing' => $existing,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', SiteWorkerAttendance::class);

        $data = $request->validate([
            'date'                => ['required', 'date'],
            'att'                 => ['required', 'array'],
            'att.*.worker_id'     => ['required', 'integer', 'exists:site_workers,id'],
            'att.*.status'        => ['required', 'in:full,half,absent'],
            'att.*.morning_start' => ['nullable', 'date_format:H:i'],
            'att.*.evening_start' => ['nullable', 'date_format:H:i'],
        ]);

        $saved = $updated = 0;

        foreach ($data['att'] as $row) {
            $worker = SiteWorker::find($row['worker_id']);
            if (! $worker) {
                continue;
            }

            $att   = SiteWorkerAttendance::firstOrNew([
                'site_worker_id' => $worker->id,
                'date'           => $data['date'],
            ]);
            $isNew = ! $att->exists;

            $att->fill([
                'status'              => $row['status'],
                'daily_rate_snapshot' => $worker->daily_rate,
                'morning_start'       => $row['morning_start'] ?? null,
                'evening_start'       => $row['evening_start'] ?? null,
            ])->save();

            $isNew ? $saved++ : $updated++;
        }

        return to_route('site-worker-attendances.mark', ['date' => $data['date']])
            ->with('toast', "Attendance saved — {$saved} added, {$updated} updated.");
    }

    public function destroy(SiteWorkerAttendance $siteWorkerAttendance): RedirectResponse
    {
        $this->authorize('delete', $siteWorkerAttendance);

        $siteWorkerAttendance->delete();

        return back()->with('toast', 'Attendance record removed.');
    }
}
