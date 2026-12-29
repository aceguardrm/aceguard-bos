@extends('layouts.aceguard')
@section('title', 'Planner')
@section('page-title', 'Planner')
@section('page-subtitle', 'Tasks and milestones across your accessible workspaces.')
@include('work.style')

@section('content')
<div class="ag-work-card">
    <h2>Plan your work</h2>
    <p>Open a project to update its tasks. Deadline dates use {{ config('app.timezone') }}.</p>
    <form method="GET" action="{{ route('planner.index') }}" class="ag-work-filters">
        <div>
            <label for="workspace">Workspace</label>
            <select id="workspace" name="workspace">
                <option value="">All accessible workspaces</option>
                @foreach ($workspaces as $item)
                    <option value="{{ $item->id }}" @selected($workspace?->id === $item->id)>
                        {{ $item->company_name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filter">Show</label>
            <select id="filter" name="filter">
                @foreach (['open'=>'Open tasks','overdue'=>'Overdue','today'=>'Due today','upcoming'=>'Next seven days','undated'=>'No due date','blocked'=>'Blocked','completed'=>'Completed','all'=>'All tasks'] as $value=>$label)
                    <option value="{{ $value }}" @selected($filter === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button class="ag-work-button" type="submit">Apply filters</button>
    </form>
    <p>{{ $tasks->total() }} matching task(s)</p>
    <div class="ag-work-scroll">
        <table class="ag-work-table">
            <thead><tr>
                <th scope="col">Task</th><th scope="col">Workspace / project</th>
                <th scope="col">Owner</th><th scope="col">Status</th><th scope="col">Due</th>
            </tr></thead>
            <tbody>
            @forelse ($tasks as $task)
                <tr>
                    <td>{{ $task->title }}@if($task->is_milestone)<small>Milestone</small>@endif</td>
                    <td>
                        {{ $task->project->client->company_name }}
                        <small><a href="{{ route('projects.show', $task->project) }}">{{ $task->project->name }}</a></small>
                    </td>
                    <td>{{ $task->owner_name ?: 'Unassigned' }}</td>
                    <td>{{ ucfirst(str_replace('_', ' ', $task->status)) }}<small>{{ ucfirst($task->priority) }} priority</small></td>
                    <td class="{{ $task->due_date && $task->due_date->lt(today()) && $task->status !== 'completed' ? 'ag-work-overdue' : '' }}">
                        {{ $task->due_date?->format('d M Y') ?? 'No due date' }}
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">No tasks match these filters.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('work.pages', ['paginator' => $tasks])
</div>
@endsection