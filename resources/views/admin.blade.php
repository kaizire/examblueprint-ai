@extends('layouts.app')
@section('title','Administration')
@section('crumb','Administration')
@section('content')
<div class="page-head"><div><span class="eyebrow">INSTITUTION ADMINISTRATION</span><h1>System overview</h1><p>Manage account roles and monitor platform activity.</p></div></div>
<div class="stats-grid">
    <article class="stat-card"><div class="stat-top"><span>Teacher accounts</span><span class="stat-icon tone-blue"><i class="bi bi-people"></i></span></div><div class="stat-value">{{ number_format($teacherCount) }}</div></article>
    <article class="stat-card"><div class="stat-top"><span>Exams generated</span><span class="stat-icon tone-purple"><i class="bi bi-magic"></i></span></div><div class="stat-value">{{ number_format($examCount) }}</div></article>
    <article class="stat-card"><div class="stat-top"><span>Analysis runs</span><span class="stat-icon tone-green"><i class="bi bi-radar"></i></span></div><div class="stat-value">{{ number_format($analysisCount) }}</div></article>
    <article class="stat-card"><div class="stat-top"><span>Questions generated</span><span class="stat-icon tone-orange"><i class="bi bi-patch-question"></i></span></div><div class="stat-value">{{ number_format($questionCount) }}</div></article>
</div>
<div class="dashboard-grid">
<section class="panel"><div class="panel-heading"><div><h2>Teacher accounts</h2><p>Review and update user roles</p></div></div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>ACCOUNT</th><th>ACTIVITY</th><th>ROLE</th><th>UPDATE ROLE</th></tr></thead><tbody>@foreach($users as $user)<tr><td><strong>{{ $user->name }}</strong><div class="muted">{{ $user->email }}</div></td><td>{{ $user->uploaded_examinations_count }} analyses · {{ $user->generated_examinations_count }} exams</td><td><span class="pill {{ $user->role==='admin'?'blue':'' }}">{{ ucfirst($user->role) }}</span></td><td><form method="POST" action="{{ route('admin.users.update',$user) }}" class="d-flex gap-1">@csrf @method('PATCH')<select class="form-select form-select-sm" name="role" style="min-width:105px"><option value="teacher" @selected($user->role==='teacher')>Teacher</option><option value="admin" @selected($user->role==='admin')>Admin</option></select><button class="btn btn-sm btn-light">Save</button></form></td></tr>@endforeach</tbody></table></div></section>
<section class="panel"><div class="panel-heading"><div><h2>Recent system activity</h2><p>Latest analysis and exam events</p></div></div><div class="activity-list">@forelse($activities as $activity)<div class="activity-item"><span class="activity-symbol"><i class="bi bi-activity"></i></span><span class="activity-text"><strong>{{ ucfirst(str_replace('_',' ',$activity->action)) }} · {{ ucfirst(str_replace('_',' ',$activity->item_type)) }}</strong><small>{{ $activity->user?->name ?? 'Former user' }} · {{ $activity->created_at->diffForHumans() }}</small></span></div>@empty<div class="empty-state"><i class="bi bi-activity"></i><strong>No activity recorded</strong></div>@endforelse</div></section>
</div>
@endsection
