@extends('layouts.app')
@section('title','Results report')
@section('crumb','Results report')
@push('head')
<link rel="stylesheet" href="{{ asset('css/results.css') }}">
@endpush
@section('content')
<div class="page-head results-page-head">
    <div><span class="eyebrow">POST-EXAM LEARNING LOOP</span><h1>{{ $analysis->name }}</h1><p>{{ $exam->title }} · {{ $exam->subject_name }}@if($analysis->assessment_date) · {{ $analysis->assessment_date->format('M j, Y') }}@endif</p></div>
    <div class="d-flex flex-wrap gap-2"><a class="btn btn-light" href="{{ route('exams.results.index',$exam) }}"><i class="bi bi-list-ul me-1"></i> All results</a><a class="btn btn-primary" href="{{ route('exams.show',$exam) }}"><i class="bi bi-pencil-square me-1"></i> Review exam</a></div>
</div>

<section class="results-privacy-note">
    <span><i class="bi bi-shield-lock"></i></span>
    <div><strong>Aggregate report only</strong><p>Individual student codes and responses were not retained. These results are descriptive signals; review them in classroom context, especially for small cohorts.</p></div>
</section>

<div class="stats-grid results-kpis">
    <article class="stat-card"><div class="stat-top"><span>Overall correct</span><span class="stat-icon tone-blue"><i class="bi bi-bullseye"></i></span></div><div class="stat-value">{{ number_format($analysis->summary['overall_percent_correct'],1) }}%</div><div class="stat-note">Across all answered and omitted items</div></article>
    <article class="stat-card"><div class="stat-top"><span>Responses analyzed</span><span class="stat-icon tone-green"><i class="bi bi-people"></i></span></div><div class="stat-value">{{ $analysis->respondent_count }}</div><div class="stat-note">Pseudonymous rows · individual records discarded</div></article>
    <article class="stat-card"><div class="stat-top"><span>Questions reviewed</span><span class="stat-icon tone-purple"><i class="bi bi-card-checklist"></i></span></div><div class="stat-value">{{ count($analysis->summary['items']) }}</div><div class="stat-note">From {{ $exam->title }}</div></article>
</div>

<section class="panel results-report-panel">
    <div class="panel-heading"><div><h2>Topic performance</h2><p>Mean correct response rate across each topic’s questions.</p></div></div>
    <div class="topic-performance-list">
        @foreach($analysis->summary['topics'] as $topic)
            @php($topicAccuracy = (float) $topic['mean_percent_correct'])
            <div class="topic-performance">
                <div class="topic-performance-label"><strong>{{ $topic['topic'] }}</strong><span>{{ number_format($topicAccuracy,1) }}% correct · {{ $topic['question_count'] }} {{ \Illuminate\Support\Str::plural('question',$topic['question_count']) }}</span></div>
                <div class="progress" role="progressbar" aria-label="{{ $topic['topic'] }} correct response rate" aria-valuenow="{{ $topicAccuracy }}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar {{ $topicAccuracy < 60 ? 'bg-warning' : 'bg-primary' }}" style="width: {{ min(100,max(0,$topicAccuracy)) }}%"></div></div>
            </div>
        @endforeach
    </div>
</section>

<section class="panel results-report-panel">
    <div class="panel-heading"><div><h2>Item analysis</h2><p>Observed difficulty is based on the percentage of learners answering correctly, not the AI’s original estimate.</p></div></div>
    <div class="table-responsive"><table class="table results-item-table mb-0"><thead><tr><th>ITEM</th><th>TOPIC</th><th>CORRECT</th><th>OBSERVED DIFFICULTY</th><th>DISCRIMINATION</th><th>ANSWER BREAKDOWN</th></tr></thead><tbody>
        @foreach($analysis->summary['items'] as $item)
            <tr>
                <td><strong>Q{{ $item['position'] }}</strong><div class="result-question-text">{{ $item['question_text'] }}</div><small>{{ $item['correct_count'] }} correct · {{ $item['incorrect_count'] }} incorrect · {{ $item['omitted_count'] }} omitted</small></td>
                <td>{{ $item['topic'] }}</td>
                <td><span class="result-accuracy {{ $item['percent_correct'] < 60 ? 'is-low' : 'is-ok' }}">{{ number_format($item['percent_correct'],1) }}%</span></td>
                <td>{{ $item['observed_difficulty'] }}</td>
                <td>
                    @if($item['discrimination_index'] === null)
                        <span class="text-secondary">Not calculated</span>
                    @else
                        @php($discrimination = (float) $item['discrimination_index'])
                        <span class="result-discrimination {{ $discrimination < 0 ? 'is-negative' : ($discrimination < .15 ? 'is-low' : 'is-good') }}">{{ number_format($discrimination * 100,0) }}%</span>
                        <small class="d-block text-secondary">{{ $discrimination < 0 ? 'Review key / wording' : ($discrimination < .15 ? 'Weak distinction' : 'Positive distinction') }}</small>
                    @endif
                </td>
                <td>
                    @if($item['choices'])
                        <details class="choice-breakdown"><summary>View choices</summary><div class="choice-breakdown-list">
                            @foreach($item['choices'] as $choice)
                                <div><span><strong>{{ $choice['label'] }}.</strong> {{ $choice['text'] }} @if($choice['is_correct'])<em>Answer key</em>@endif</span><b>{{ $choice['count'] }}</b></div>
                            @endforeach
                        </div></details>
                    @else
                        <span class="text-secondary">Teacher-scored</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </tbody></table></div>
</section>

<section class="panel results-report-panel">
    <div class="panel-heading"><div><h2>Suggested next steps</h2><p>Use these data-based flags as prompts for teacher review, not automatic decisions.</p></div></div>
    <div class="results-recommendations">
        @foreach($analysis->summary['recommendations'] as $recommendation)
            <div><span><i class="bi bi-lightbulb"></i></span><p>{{ $recommendation }}</p></div>
        @endforeach
    </div>
</section>

<section class="results-caveats" aria-label="Interpretation notes">
    <strong><i class="bi bi-info-circle me-1"></i>Interpretation notes</strong>
    @foreach($analysis->summary['caveats'] as $caveat)<p>{{ $caveat }}</p>@endforeach
    @if($analysis->respondent_count < 10)<p>Discrimination is not calculated below 10 responses. With 10 or more, it compares the top and bottom 27% by total score.</p>@endif
</section>
@endsection
