<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Project;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkReassignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_assigned_employees_is_recorded_and_shown(): void
    {
        [$contractor, $owner] = $this->contractorWithOwner();
        $this->actingAs($owner);
        $work = Work::factory()->forProject(Project::factory()->for($contractor)->create())->create();
        [$first, $second] = [
            Employee::create(['name' => 'Emp One', 'status' => 'active', 'salary_type' => 'monthly']),
            Employee::create(['name' => 'Emp Two', 'status' => 'active', 'salary_type' => 'monthly']),
        ];
        $assign = fn (array $ids) => $this->put(route('works.update', $work), [
            'title' => $work->title, 'project_id' => $work->project_id, 'priority' => 'low', 'status' => 'pending', 'employee_ids' => $ids,
        ])->assertSessionHasNoErrors();

        $assign([$first->id]);
        $assign([$first->id]);
        $this->assertCount(0, $work->reassignments()->get());

        $assign([$second->id]);
        $this->assertCount(1, $work->reassignments()->get());
        $this->get(route('works.index'))->assertOk()->assertSee('from Emp One to Emp Two');
        $this->get(route('works.show', $work))->assertOk()->assertSee('Assignment History');
    }
}
