<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlannerReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Tests require SQLite in memory.');
        }
    }

    private function workspace(string $name): Client
    {
        return Client::create([
            'company_name' => $name,
            'contact_name' => 'Contact',
            'email' => strtolower($name).'@example.test',
            'status' => 'Active',
        ]);
    }

    private function project(Client $client): Project
    {
        return Project::create([
            'client_id' => $client->id,
            'name' => 'Delivery',
        ]);
    }

    private function task(Project $project, string $title, $due = null, string $status = 'pending'): void
    {
        ProjectTask::create([
            'project_id' => $project->id,
            'title' => $title,
            'status' => $status,
            'priority' => 'medium',
            'due_date' => $due,
        ]);
    }

    public function test_guests_require_login(): void
    {
        $this->get('/planner')->assertRedirect(route('login'));
        $this->get('/reports')->assertRedirect(route('login'));
    }

    public function test_viewer_only_sees_authorized_workspace_data(): void
    {
        $visible = $this->workspace('Visible');
        $foreign = $this->workspace('Foreign');
        $user = User::factory()->create();
        $visible->members()->attach($user->id, ['role' => 'viewer']);

        $this->task($this->project($visible), 'Visible task');
        $this->task($this->project($foreign), 'Secret task');

        $this->actingAs($user);
        $response = $this->get('/planner')->assertOk()
            ->assertSee('Visible task')->assertDontSee('Secret task');

        $this->assertStringContainsString(
            'no-store', $response->headers->get('Cache-Control')
        );

        $this->get('/reports')->assertOk()
            ->assertSee('Visible')->assertDontSee('Foreign');

        $this->get('/clients/'.$visible->id.'/report')->assertOk()
            ->assertSee('Visible task')->assertDontSee('Secret task')
            ->assertViewHas('stats', fn ($stats) => $stats['Tasks'] === 1);

        $this->get('/clients/'.$foreign->id.'/report')->assertNotFound();
        $this->get('/planner?workspace='.$foreign->id)->assertNotFound();
    }

    public function test_deadline_filters_and_report_totals(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(12));
        $client = $this->workspace('Dates');
        $user = User::factory()->create();
        $client->members()->attach($user->id, ['role' => 'editor']);
        $project = $this->project($client);

        $this->task($project, 'Yesterday task', today()->subDay());
        $this->task($project, 'Today task', today());
        $this->task($project, 'Future task', today()->addDays(7));
        $this->task($project, 'Later task', today()->addDays(8));
        $this->task($project, 'Finished task', today()->subDay(), 'completed');
        $this->task($project, 'Undated task', null, 'blocked');

        $this->actingAs($user);

        $this->get('/planner?filter=overdue')->assertOk()
            ->assertSee('Yesterday task')->assertDontSee('Today task')
            ->assertDontSee('Finished task');

        $this->get('/planner?filter=today')->assertOk()
            ->assertSee('Today task')->assertDontSee('Yesterday task');

        $this->get('/planner?filter=upcoming')->assertOk()
            ->assertSee('Future task')->assertDontSee('Later task')
            ->assertDontSee('Today task');

        $this->get('/planner?filter=undated')->assertOk()
            ->assertSee('Undated task')->assertDontSee('Yesterday task');

        $this->get('/planner?filter=completed')->assertOk()
            ->assertSee('Finished task')->assertDontSee('Yesterday task');

        $this->get('/clients/'.$client->id.'/report')->assertOk()
            ->assertViewHas('stats', fn ($stats) =>
                $stats['Tasks'] === 6
                && $stats['Completed'] === 1
                && $stats['Open'] === 5
                && $stats['Blocked'] === 1
                && $stats['Overdue'] === 1
            );
    }
}