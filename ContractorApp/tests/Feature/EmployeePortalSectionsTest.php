<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeePortalSectionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_only_opens_enabled_sections(): void
    {
        [$contractor, $owner] = $this->contractorWithOwner();
        $user = User::factory()->staffOf($contractor)->create();
        $this->actingAs($owner);
        $employee = Employee::create(['name' => 'Emp', 'status' => 'active', 'salary_type' => 'monthly']);
        $employee->user_id = $user->id;
        $employee->saveQuietly();
        $project = Project::factory()->for($contractor)->create();
        [$mine, $other] = [Work::factory()->forProject($project)->create(['title' => 'Mine']), Work::factory()->forProject($project)->create(['title' => 'Not mine'])];
        $mine->employees()->attach($employee);

        $pages = ['office_projects' => 'office-projects.index', 'site_projects' => 'site-projects.index', 'works' => 'works.index',
            'work_updates' => 'reports.work-updates', 'employee_expenses' => 'employee-expenses.index', 'site_workers' => 'site-workers.index',
            'site_worker_attendance' => 'site-worker-attendances.index', 'attendance' => 'attendance.calendar-view'];
        $as = function (array $sections) use ($contractor, $user) {
            $contractor->forceFill(['employee_portal_sections' => $sections])->save();
            $this->actingAs(User::find($user->id));
        };

        $as(['dashboard']);
        $this->get(route('dashboard'))->assertOk();
        foreach ($pages as $route) {
            $this->get(route($route))->assertForbidden();
        }

        $as(['dashboard', ...array_keys($pages)]);
        foreach ($pages as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('reports.work-updates'))->assertSee('Mine')->assertSee('Not mine');
        $this->get(route('works.index'))->assertSee('Mine')->assertSee('Not mine');
        $this->get(route('site-projects.index'))->assertOk();
        $this->get(route('dashboard'))->assertOk()->assertSee('Not mine')->assertDontSee('Assigned Projects')->assertSee('Assigned Works')
            ->assertDontSee('Purchase Value')->assertDontSee('Work Expenses')
            ->assertViewHas('summary', fn (array $summary): bool => array_keys($summary) === ['projects', 'works_count', 'assigned_works']);
        $this->get(route('works.show', $mine))->assertOk();
        $this->get(route('works.show', $other))->assertOk()->assertDontSee('Work Expenses')->assertDontSee('>Collections</h2>', false)->assertDontSee('Site Workers Log');
        foreach (['works.expenses.store', 'works.collections.store', 'works.daily-workers.store'] as $route) {
            $this->post(route($route, $mine))->assertForbidden();
        }
        $this->get(route('works.edit', $other))->assertOk();
        $this->patch(route('works.status', $other), ['status' => 'completed'])->assertRedirect();
        $this->delete(route('works.destroy', $other))->assertForbidden();
        $this->get(route('projects.show', $project))->assertOk()->assertSee(route('projects.employees.sync', $project), false)->assertDontSee('Log Meeting');
        $this->get(route('projects.edit', $project))->assertOk();
        $this->post(route('projects.employees.sync', $project), ['employee_ids' => [$employee->id]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([$employee->id], $project->employees()->pluck('employees.id')->all());
        $this->patch(route('projects.status', $project), ['status' => 'completed'])->assertRedirect();
        $this->delete(route('projects.destroy', $project))->assertForbidden();
        $this->patch(route('projects.discount', $project), ['discount' => 5])->assertForbidden();
        foreach (['salary-payments.index', 'expenses.index', 'attendance.mark', 'site-workers.create', 'employee-portal-settings.edit', 'reports.expenses'] as $route) {
            $this->get(route($route))->assertForbidden();
        }

        $this->actingAs($owner)->get(route('employee-portal-settings.edit'))->assertOk()->assertSee('Site Workers Attendance')->assertDontSee('view own salary payment history', false);
    }
}
