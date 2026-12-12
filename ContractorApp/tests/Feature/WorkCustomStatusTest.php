<?php

namespace Tests\Feature;

use App\Enums\WorkStatus;
use App\Models\Project;
use App\Models\Work;
use App\Models\WorkStatusOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkCustomStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_custom_status_can_be_added_applied_and_cleared(): void
    {
        [$contractor, $owner] = $this->contractorWithOwner();
        $this->actingAs($owner);
        $work = Work::factory()->forProject(Project::factory()->for($contractor)->create())->create();

        $this->patch(route('works.status', $work), ['new_status' => 'Waiting for material'])->assertSessionHasNoErrors();
        $this->assertSame('Waiting for material', $work->fresh()->custom_status);
        $this->assertSame(WorkStatus::InProgress, $work->fresh()->status);
        $this->get(route('works.index'))->assertOk()->assertSee('Waiting for material');
        $this->get(route('works.index', ['status' => 'custom:Waiting for material']))->assertSee($work->title);
        $this->get(route('works.show', $work))->assertOk();

        $this->patch(route('works.status', $work), ['status' => 'completed']);
        $this->assertNull($work->fresh()->custom_status);
        $this->assertNotNull($work->fresh()->completed_at);

        $this->delete(route('work-status-options.destroy', WorkStatusOption::first()))->assertRedirect();
        $this->assertSame(0, WorkStatusOption::count());
    }
}
