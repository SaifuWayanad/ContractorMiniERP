<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Employee portal users may only open the pages of sections their contractor has enabled.
 * Anything not listed here is refused. Other users are not affected.
 */
class EnforcePortalSections
{
    /** Route name pattern => sections, any one of which opens it. */
    private const ROUTES = [
        'dashboard' => ['dashboard'],
        'dashboard.*' => ['dashboard'],
        'profile.*' => ['dashboard'],
        'office-projects.index' => ['office_projects'],
        'site-projects.index' => ['site_projects'],
        'projects.index' => ['office_projects', 'site_projects'],
        'projects.show' => ['office_projects', 'site_projects'],
        'projects.edit' => ['office_projects', 'site_projects'],
        'projects.update' => ['office_projects', 'site_projects'],
        'projects.status' => ['office_projects', 'site_projects'],
        'projects.employees.sync' => ['office_projects', 'site_projects'],
        'works.*' => ['works'],
        'reports.work-updates' => ['work_updates'],
        'employee-expenses.*' => ['employee_expenses'],
        'site-workers.index' => ['site_workers'],
        'site-worker-attendances.index' => ['site_worker_attendance'],
        'site-worker-attendances.pdf' => ['site_worker_attendance'],
        'site-worker-attendances.show-date' => ['site_worker_attendance'],
        'attendance.index' => ['attendance'],
        'attendance.calendar-view' => ['attendance'],
        'attendance.calendar' => ['attendance'],
    ];

    private const NEVER = [
        'works.create', 'works.store', 'works.destroy', 'employee-expenses.mark-paid',
        'works.expenses.*', 'works.collections.*', 'works.daily-workers.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->isEmployeePortal()) {
            abort_unless($this->allowed($request, $user), Response::HTTP_FORBIDDEN, 'This section is not enabled for your account.');
        }

        return $next($request);
    }

    private function allowed(Request $request, User $user): bool
    {
        if ($request->routeIs(...self::NEVER)) {
            return false;
        }

        $sections = collect(self::ROUTES)->first(fn (array $sections, string $pattern): bool => $request->routeIs($pattern));

        if ($sections === null || ! $user->portalAllows(...$sections)) {
            return false;
        }

        if ($expense = $request->route('employeeExpense')) {
            return $expense->paid_by_employee_id === $user->linkedEmployee()->id;
        }

        $category = $request->route('project')?->category;

        return $category === null || $user->portalAllows("{$category}_projects");
    }
}
