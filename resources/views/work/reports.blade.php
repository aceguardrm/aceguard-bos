@extends('layouts.aceguard')
@section('title', 'Reports')
@section('page-title', 'Reports')
@section('page-subtitle', 'Workspace delivery summaries you can print or save as PDF.')
@include('work.style')

@section('content')
<div class="ag-work-card">
    <h2>Workspace reports</h2>
    <div class="ag-work-scroll">
        <table class="ag-work-table">
            <thead><tr><th scope="col">Workspace</th><th scope="col">Projects</th><th scope="col">Report</th></tr></thead>
            <tbody>
            @forelse ($workspaces as $workspace)
                <tr>
                    <td>{{ $workspace->company_name }}</td>
                    <td>{{ $workspace->projects_count }}</td>
                    <td><a href="{{ route('workspace-report.show', $workspace) }}">View report</a></td>
                </tr>
            @empty
                <tr><td colspan="3">No accessible workspaces.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('work.pages', ['paginator' => $workspaces])
</div>
@endsection