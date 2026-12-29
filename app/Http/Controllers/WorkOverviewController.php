<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\WorkspaceDocument;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WorkOverviewController extends Controller
{
    public function planner(Request $request)
    {
        $data = $request->validate([
            'workspace' => ['nullable', 'integer', 'min:1'],
            'filter' => ['nullable', Rule::in([
                'open', 'all', 'overdue', 'today', 'upcoming',
                'undated', 'blocked', 'completed',
            ])],
        ]);

        $workspace = !empty($data['workspace'])
            ? Client::visibleTo($request->user())->findOrFail($data['workspace'])
            : null;
        $filter = $data['filter'] ?? 'open';
        $today = today()->toDateString();

        $tasks = ProjectTask::query()
            ->whereHas('project', fn ($query) => $query->visibleTo($request->user()))
            ->when($workspace, fn ($query) => $query->whereHas(
                'project', fn ($project) => $project->where('client_id', $workspace->id)
            ));

        if (!in_array($filter, ['all', 'completed'], true)) {
            $tasks->where('status', '!=', 'completed');
        }

        switch ($filter) {
            case 'completed':
                $tasks->where('status', 'completed');
                break;
            case 'overdue':
                $tasks->whereDate('due_date', '<', $today);
                break;
            case 'today':
                $tasks->whereDate('due_date', $today);
                break;
            case 'upcoming':
                $tasks->whereDate('due_date', '>', $today)
                    ->whereDate('due_date', '<=', today()->addDays(7)->toDateString());
                break;
            case 'undated':
                $tasks->whereNull('due_date');
                break;
            case 'blocked':
                $tasks->where('status', 'blocked');
                break;
        }

        return response()->view('work.planner', [
            'tasks' => $tasks->with('project.client')
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_date')->orderBy('id')->paginate(25)->withQueryString(),
            'workspace' => $workspace,
            'filter' => $filter,
            'workspaces' => Client::visibleTo($request->user())
                ->orderBy('company_name')->get(['id', 'company_name']),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function reports(Request $request)
    {
        return response()->view('work.reports', [
            'workspaces' => Client::visibleTo($request->user())
                ->withCount('projects')->orderBy('company_name')->paginate(20),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function report(Request $request, Client $client)
    {
        abort_unless($request->user()->canAccessWorkspace($client), 404);

        $tasks = ProjectTask::whereHas(
            'project', fn ($query) => $query->where('client_id', $client->id)
        );

        return response()->view('work.report', [
            'client' => $client,
            'generatedAt' => now()->utc(),
            'stats' => [
                'Projects' => Project::where('client_id', $client->id)->count(),
                'Tasks' => (clone $tasks)->count(),
                'Completed' => (clone $tasks)->where('status', 'completed')->count(),
                'Open' => (clone $tasks)->where('status', '!=', 'completed')->count(),
                'Blocked' => (clone $tasks)->where('status', 'blocked')->count(),
                'Overdue' => (clone $tasks)->where('status', '!=', 'completed')
                    ->whereDate('due_date', '<', today()->toDateString())->count(),
                'Documents' => WorkspaceDocument::where('client_id', $client->id)->count(),
            ],
            'attentionTasks' => (clone $tasks)->with('project')
                ->where('status', '!=', 'completed')
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_date')->orderBy('id')->limit(20)->get(),
        ])->header('Cache-Control', 'private, no-store');
    }
}