@extends('layouts.aceguard')
@section('title', 'Workspace Report')
@section('page-title', 'Workspace Report')
@section('page-subtitle', $client->company_name)
@include('work.style')

@section('content')
<div class="ag-work-card">
    <div class="ag-work-no-print">
        <a href="{{ route('reports.index') }}">All reports</a> |
        <a href="{{ route('clients.show', $client) }}">Open workspace</a>
        <button type="button" class="ag-work-button" onclick="window.print()">Print / Save PDF</button>
    </div>
    <h2>{{ $client->company_name }} — Delivery report</h2>
    <p>Generated {{ $generatedAt->format('d M Y H:i') }} UTC.</p>
    <div class="ag-work-stats">
        @foreach ($stats as $label => $value)
            <div class="ag-work-stat">{{ $label }}<strong>{{ $value }}</strong></div>
        @endforeach
    </div>
    <p>Totals include all projects, including completed and cancelled projects.
       Overdue means incomplete with a deadline before today in {{ config('app.timezone') }}.
       Blocked and overdue counts can overlap.</p>
</div>
<div class="ag-work-card">
    <h2>Open task schedule</h2>
    <p>Up to 20 open tasks, earliest deadlines first.</p>
    <p class="ag-work-no-print"><a href="{{ route('planner.index', ['workspace' => $client->id]) }}">View full workspace planner</a></p>
    <div class="ag-work-scroll">
        <table class="ag-work-table">
            <thead><tr><th scope="col">Task / project</th><th scope="col">Owner</th><th scope="col">Status</th><th scope="col">Due</th></tr></thead>
            <tbody>
            @forelse ($attentionTasks as $task)
                <tr>
                    <td>{{ $task->title }}<small>{{ $task->project->name }}</small></td>
                    <td>{{ $task->owner_name ?: 'Unassigned' }}</td>
                    <td>{{ ucfirst(str_replace('_', ' ', $task->status)) }}</td>
                    <td>{{ $task->due_date?->format('d M Y') ?? 'No due date' }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No open tasks.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection