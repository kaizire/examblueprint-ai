@extends('layouts.app')
@section('title','Exam results')
@section('hide-crumb', true)
@push('head')
<link rel="stylesheet" href="{{ asset('css/results.css') }}">
@endpush
@section('content')
<section class="panel results-history-panel">
    <div class="panel-heading">
        <div><h2>Previous result analyses</h2><p>Saved aggregate reports for {{ $exam->title }}.</p></div>
        <a class="btn btn-light" href="{{ route('exams.show',$exam) }}"><i class="bi bi-arrow-left me-1"></i> Back to exam</a>
    </div>
    @if($exam->resultAnalyses->isEmpty())
        <div class="empty-state"><i class="bi bi-bar-chart-line"></i><strong>No saved result analyses</strong><p>There are no saved reports for this examination.</p></div>
    @else
        <div class="table-responsive"><table class="table mb-0"><thead><tr><th>ASSESSMENT</th><th>DATE</th><th>RESPONSES</th><th>OVERALL CORRECT</th><th>ANALYZED</th><th></th></tr></thead><tbody>
            @foreach($exam->resultAnalyses as $analysis)
                <tr><td><strong>{{ $analysis->name }}</strong></td><td>{{ $analysis->assessment_date?->format('M j, Y') ?? '—' }}</td><td>{{ $analysis->respondent_count }}</td><td>{{ number_format($analysis->summary['overall_percent_correct'],1) }}%</td><td>{{ $analysis->created_at->format('M j, Y · g:i A') }}</td><td><a class="btn btn-sm btn-light" href="{{ route('exams.results.show',[$exam,$analysis]) }}">View report</a></td></tr>
            @endforeach
        </tbody></table></div>
    @endif
</section>
@endsection
