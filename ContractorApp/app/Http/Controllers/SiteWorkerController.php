<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\SiteWorker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SiteWorkerController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', SiteWorker::class);

        $filters = [
            'project_id' => $request->integer('project_id') ?: null,
            'status'     => $request->string('status')->value() ?: null,
            'search'     => $request->string('search')->trim()->value(),
        ];

        $workers = SiteWorker::query()
            ->with('project:id,name,category')
            ->when($filters['project_id'], fn (Builder $q, int $pid) => $q->where('project_id', $pid))
            ->when($filters['status'], fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($filters['search'] !== '', fn (Builder $q) => $q->where(function (Builder $q) use ($filters) {
                $like = '%' . $filters['search'] . '%';
                $q->where('name', 'like', $like)->orWhere('trade', 'like', $like)->orWhere('phone', 'like', $like);
            }))
            ->orderBy('name')
            ->paginate($this->perPage())
            ->withQueryString();

        return view('site-workers.index', [
            'workers'   => $workers,
            'filters'   => $filters,
            'projects'  => Project::where('category', 'site')->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create(Request $request, ?Project $project = null): View
    {
        $this->authorize('create', SiteWorker::class);

        // Allow calling from projects/{project}/site-workers/create
        $projectId = $project?->id ?? $request->integer('project_id') ?: null;

        return view('site-workers.create', [
            'worker'   => new SiteWorker(['project_id' => $projectId, 'status' => 'active', 'daily_rate' => 0]),
            'projects' => Project::where('category', 'site')->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', SiteWorker::class);

        $data = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'name'       => ['required', 'string', 'max:120'],
            'phone'      => ['nullable', 'string', 'max:20'],
            'daily_rate' => ['required', 'numeric', 'min:0'],
            'trade'      => ['nullable', 'string', 'max:80'],
            'status'     => ['required', 'in:active,inactive'],
            'notes'      => ['nullable', 'string', 'max:2000'],
        ]);

        $worker = SiteWorker::create($data);

        return to_route('projects.show', $worker->project_id)
            ->with('toast', "Site worker \"{$worker->name}\" added.");
    }

    public function edit(SiteWorker $siteWorker): View
    {
        $this->authorize('update', $siteWorker);

        return view('site-workers.edit', [
            'worker'   => $siteWorker,
            'projects' => Project::where('category', 'site')->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request, SiteWorker $siteWorker): RedirectResponse
    {
        $this->authorize('update', $siteWorker);

        $data = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'name'       => ['required', 'string', 'max:120'],
            'phone'      => ['nullable', 'string', 'max:20'],
            'daily_rate' => ['required', 'numeric', 'min:0'],
            'trade'      => ['nullable', 'string', 'max:80'],
            'status'     => ['required', 'in:active,inactive'],
            'notes'      => ['nullable', 'string', 'max:2000'],
        ]);

        $siteWorker->update($data);

        return to_route('projects.show', $siteWorker->project_id)
            ->with('toast', "Site worker \"{$siteWorker->name}\" updated.");
    }

    public function destroy(SiteWorker $siteWorker): RedirectResponse
    {
        $this->authorize('delete', $siteWorker);

        $projectId = $siteWorker->project_id;
        $name      = $siteWorker->name;
        $siteWorker->delete();

        return to_route('projects.show', $projectId)
            ->with('toast', "Site worker \"{$name}\" removed.");
    }
}
