@extends('layouts.app')
@section('title','Overview')
@section('crumb','Overview')
@section('content')
<div class="page-head"><div><span class="eyebrow">YOUR TEACHING WORKSPACE</span><h1>Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 18 ? 'afternoon' : 'evening') }}, {{ explode(' ', auth()->user()->name)[0] }} <span aria-hidden="true">✦</span></h1><p>Build balanced, curriculum-aligned assessments with confidence.</p></div><a href="{{ route('generator') }}" class="btn btn-primary"><i class="bi bi-magic me-1"></i> Create an exam</a></div>
<div class="stats-grid">
    <article class="stat-card"><div class="stat-top"><span>Exams analyzed</span><span class="stat-icon tone-blue"><i class="bi bi-radar"></i></span></div><div class="stat-value">{{ number_format($analysisCount) }}</div><div class="stat-note">Uploaded assessments reviewed</div></article>
    <article class="stat-card"><div class="stat-top"><span>Exams generated</span><span class="stat-icon tone-purple"><i class="bi bi-stars"></i></span></div><div class="stat-value">{{ number_format($generatedCount) }}</div><div class="stat-note">AI-assisted exam drafts</div></article>
    <article class="stat-card"><div class="stat-top"><span>My subjects</span><span class="stat-icon tone-green"><i class="bi bi-book"></i></span></div><div class="stat-value">{{ number_format($subjectCount) }}</div><div class="stat-note">With topics and learning goals</div></article>
    <article class="stat-card"><div class="stat-top"><span>Questions created</span><span class="stat-icon tone-orange"><i class="bi bi-patch-question"></i></span></div><div class="stat-value">{{ number_format($questionCount) }}</div><div class="stat-note">Across your generated exams</div></article>
</div>
<div class="dashboard-grid">
    <section class="panel"><div class="panel-heading"><div><h2>Assessment activity</h2><p>Your recent analysis and exam creation</p></div><a href="{{ route('history') }}">View history <i class="bi bi-arrow-right"></i></a></div>
        @if($recent->isEmpty() && $generatedRecent->isEmpty())<div class="empty-state"><i class="bi bi-clipboard2-check"></i><strong>Your workspace is ready</strong><p>Analyze an existing exam or generate your first assessment.</p></div>
        @else <div class="activity-list">
            @foreach($recent as $item)<a class="activity-item text-decoration-none" href="{{ route('reports.show',$item) }}"><span class="activity-symbol"><i class="bi bi-radar"></i></span><span class="activity-text"><strong>{{ $item->title }}</strong><small>Analysis · {{ $item->created_at->diffForHumans() }} · {{ $item->report?->total_questions ?? 0 }} questions</small></span><i class="bi bi-chevron-right text-secondary"></i></a>@endforeach
            @foreach($generatedRecent as $item)<a class="activity-item text-decoration-none" href="{{ route('exams.show',$item) }}"><span class="activity-symbol" style="color:#8963d7;background:#f1edfc"><i class="bi bi-stars"></i></span><span class="activity-text"><strong>{{ $item->title }}</strong><small>Exam draft · {{ $item->created_at->diffForHumans() }} · {{ ucfirst($item->status) }}</small></span><i class="bi bi-chevron-right text-secondary"></i></a>@endforeach
        </div>@endif
    </section>
    <section class="panel"><div class="panel-heading"><div><h2>Jump back in</h2><p>What would you like to work on?</p></div></div><div class="quick-grid">
        <a class="quick-card" href="{{ route('analyzer') }}"><span class="quick-icon"><i class="bi bi-radar"></i></span><strong>Analyze an exam</strong><span>Find coverage gaps and patterns</span></a>
        <a class="quick-card" href="{{ route('generator') }}"><span class="quick-icon" style="background:#f1edfc;color:#8963d7"><i class="bi bi-magic"></i></span><strong>Generate an exam</strong><span>Build from objectives and topics</span></a>
        <a class="quick-card" href="{{ route('blueprints') }}"><span class="quick-icon" style="background:#e8f8f0;color:#25a36e"><i class="bi bi-diagram-3"></i></span><strong>Plan a blueprint</strong><span>Set question weights up front</span></a>
        <a class="quick-card" href="{{ route('subjects') }}"><span class="quick-icon" style="background:#fff3e5;color:#e3912e"><i class="bi bi-book"></i></span><strong>Manage subjects</strong><span>Organize your curriculum</span></a>
    </div></section>
</div>
<section class="panel mb-3"><div class="panel-heading"><div><h2>Curriculum coverage snapshot</h2><p>Average topic distribution from your five most recent analyses</p></div><a href="{{ route('analyzer') }}">Analyze an exam <i class="bi bi-arrow-right"></i></a></div>
    @if(empty($topicCoverage))<div class="empty-state"><i class="bi bi-bar-chart"></i><strong>No coverage data yet</strong><p>Analyze an examination to see topic coverage here.</p></div>@else<div class="chart-holder"><canvas id="dashboardCoverage"></canvas></div>@endif
</section>
<section class="panel"><div class="panel-heading"><div><h2>Recent exam history</h2><p>Your latest saved assessments</p></div><a href="{{ route('history') }}">See all <i class="bi bi-arrow-right"></i></a></div>
    @if($generatedRecent->isEmpty())<div class="empty-state"><i class="bi bi-file-earmark-text"></i><strong>No generated exams yet</strong><p>Your saved exam drafts will appear here.</p></div>@else
    <div class="table-responsive"><table class="table mb-0"><thead><tr><th>EXAM TITLE</th><th>SUBJECT</th><th>QUESTIONS</th><th>STATUS</th><th>CREATED</th><th></th></tr></thead><tbody>@foreach($generatedRecent as $exam)<tr><td><strong>{{ $exam->title }}</strong></td><td>{{ $exam->subject_name }}</td><td>{{ $exam->questions()->count() }}</td><td><span class="pill {{ $exam->status === 'approved' ? 'success':'warning' }}">{{ ucfirst($exam->status) }}</span></td><td>{{ $exam->created_at->format('M j, Y') }}</td><td><a class="btn btn-sm btn-light" href="{{ route('exams.show',$exam) }}">Open</a></td></tr>@endforeach</tbody></table></div>@endif
</section>
@endsection
@push('scripts')
<script>document.addEventListener('DOMContentLoaded',function(){var canvas=document.getElementById('dashboardCoverage');if(canvas){var data=@json($topicCoverage);new Chart(canvas,{type:'bar',data:{labels:Object.keys(data),datasets:[{label:'Average share',data:Object.values(data),backgroundColor:'#3975e8',borderRadius:6,maxBarThickness:44}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{display:false},ticks:{font:{size:10}}},y:{beginAtZero:true,max:100,grid:{color:'#edf1f6'},ticks:{font:{size:10},callback:function(value){return value+'%'}}}}}})}});</script>
@endpush
