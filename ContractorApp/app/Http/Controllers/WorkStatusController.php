<?php

namespace App\Http\Controllers;

use App\Enums\WorkStatus;
use App\Models\Work;
use App\Models\WorkStatusOption;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Quick status change for a work item. A custom status counts as "In Progress".
 */
class WorkStatusController extends Controller
{
    public function __invoke(Request $request, Work $work): RedirectResponse
    {
        $this->authorize('update', $work);

        $validated = $request->validate([
            'status' => ['required_without_all:custom_status,new_status', Rule::enum(WorkStatus::class)],
            'custom_status' => ['nullable', 'string', Rule::exists('work_status_options', 'name')->where('contractor_id', $work->contractor_id)],
            'new_status' => ['nullable', 'string', 'max:50'],
        ]);

        $custom = $validated['custom_status'] ?? null;
        $status = WorkStatus::tryFrom($validated['status'] ?? '');

        if ($new = trim($validated['new_status'] ?? '')) {
            $status = collect(WorkStatus::cases())->first(fn (WorkStatus $case): bool => strcasecmp($case->label(), $new) === 0);

            if ($status === null) {
                $custom = (WorkStatusOption::whereRaw('lower(name) = ?', [mb_strtolower($new)])->first()
                    ?? WorkStatusOption::create(['name' => $new]))->name;
            }
        }

        $work->status = $custom ? WorkStatus::InProgress : $status;
        $work->custom_status = $custom;
        $work->save();

        $message = $work->status === WorkStatus::Completed
            ? "\"{$work->title}\" marked as completed."
            : "\"{$work->title}\" is now {$work->statusLabel()}.";

        return back()->with('toast', $message);
    }
}
