<?php

namespace App\Http\Controllers;

use App\Enums\SiteWorkerAttendanceStatus;
use App\Models\Project;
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
            'project_id'     => $request->integer('project_id') ?: null,
            'site_worker_id' => $request->integer('site_worker_id') ?: null,
            'date'           => $request->string('date')->value() ?: null,
            'month'          => $request->string('month')->value() ?: now()->format('Y-m'),
        ];

        $query = SiteWorkerAttendance::query()
            ->with(['siteWorker:id,name,project_id', 'project:id,name'])
            ->when($filters['project_id'], fn (Builder $q, int $pid) => $q->where('project_id', $pid))
            ->when($filters['site_worker_id'], fn (Builder $q, int $wid) => $q->where('site_worker_id', $wid))
            ->when($filters['date'], fn (Builder $q, string $d) => $q->whereDate('date', $d))
            ->when(! $filters['date'] && $filters['month'], function (Builder $q) use ($filters) {
                [$y, $m] = explode('-', $filters['month']);
                $q->whereYear('date', $y)->whereMonth('date', $m);
            })
            ->orderByDesc('date')->orderBy('site_worker_id');

        return view('site-worker-attendances.index', [
            'records'     => $query->paginate($this->perPage())->withQueryString(),
            'filters'     => $filters,
            'projects'    => Project::where('category', 'site')->orderBy('name')->pluck('name', 'id'),
            'siteWorkers' => $filters['project_id']
                ? SiteWorker::where('project_id', $filters['project_id'])->orderBy('name')->pluck('name', 'id')
                : collect(),
            'statuses'    => SiteWorkerAttendanceStatus::options(),
        ]);
    }

    public function mark(Request $request, Project $project): View
    {
        $this->authorize('create', SiteWorkerAttendance::class);

        $date    = $request->string('date')->value() ?: today()->toDateString();
        $workers = SiteWorker::where('project_id', $project->id)
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        // Load any existing attendance for this date
        $existing = SiteWorkerAttendance::where('project_id', $project->id)
            ->whereDate('date', $date)
            ->get()
            ->keyBy('site_worker_id');

        return view('site-worker-attendances.mark', [
            'project'  => $project,
            'date'     => $date,
            'workers'  => $workers,
            'existing' => $existing,
            'statuses' => SiteWorkerAttendanceStatus::options(),
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('create', SiteWorkerAttendance::class);

        $data = $request->validate([
            'date'                   => ['required', 'date'],
            'attendance'             => ['required', 'array'],
            'attendance.*.worker_id' => ['required', 'integer', 'exists:site_workers,id'],
            'attendance.*.status'    => ['required', 'in:full,half,absent'],
            'attendance.*.notes'     => ['nullable', 'string', 'max:200'],
        ]);

        $date    = $data['date'];
        $saved   = 0;
        $updated = 0;

        foreach ($data['attendance'] as $row) {
            $worker = SiteWorker::find($row['worker_id']);
            if (! $worker || $worker->project_id !== $project->id) {
                continue;
            }

            $attendance = SiteWorkerAttendance::firstOrNew([
                'site_worker_id' => $worker->id,
                'date'           => $date,
            ]);

            $isNew = ! $attendance->exists;
            $attendance->fill([
                'contractor_id'       => $project->contractor_id,
                'project_id'          => $project->id,
                'status'              => $row['status'],
                'daily_rate_snapshot' => $worker->daily_rate,
                'notes'               => $row['notes'] ?? null,
            ])->save();

            $isNew ? $saved++ : $updated++;
        }

        return to_route('site-worker-attendances.mark', ['project' => $project, 'date' => $date])
            ->with('toast', "Attendance saved — {$saved} new, {$updated} updated.");
    }

    public function update(Request $request, SiteWorkerAttendance $siteWorkerAttendance): RedirectResponse
    {
        $this->authorize('update', $siteWorkerAttendance);

        $data = $request->validate([
            'status' => ['required', 'in:full,half,absent'],
            'notes'  => ['nullable', 'string', 'max:200'],
        ]);

        $siteWorkerAttendance->update($data);

        return back()->with('toast', 'Attendance updated.');
    }

    public function destroy(SiteWorkerAttendance $siteWorkerAttendance): RedirectResponse
    {
        $this->authorize('delete', $siteWorkerAttendance);

        $siteWorkerAttendance->delete();

        return back()->with('toast', 'Attendance record removed.');
    }
}
