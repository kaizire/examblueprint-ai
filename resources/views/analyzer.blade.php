@extends('layouts.app')
@section('title','Exam analyzer')
@section('crumb','Exam analyzer')
@section('content')
<div class="page-head"><div><span class="eyebrow">AI-POWERED REVIEW</span><h1>Exam analyzer</h1><p>Understand curriculum coverage, difficulty balance, and potential issues in an existing exam.</p></div><span class="pill blue"><i class="bi bi-shield-check me-1"></i>Teacher approval required</span></div>
<div class="dashboard-grid" style="grid-template-columns:minmax(0,1.3fr) minmax(270px,.7fr)">
    <div class="form-card">
        <h2>Upload an examination</h2><p class="section-hint">Upload a text-based PDF, DOCX, or TXT file. Your file stays private to your account.</p>
        <form method="POST" action="{{ route('analyzer.run') }}" enctype="multipart/form-data" data-loading>
            @csrf
            <div class="mb-3"><label class="form-label">Examination title</label><input class="form-control" name="title" value="{{ old('title') }}" placeholder="e.g. Midterm assessment — Unit 2" required maxlength="180"></div>
            <div class="mb-3"><label class="form-label">Curriculum subject <span class="fw-normal text-secondary">(optional)</span></label><select class="form-select" name="subject_id"><option value="">Analyze without a saved curriculum</option>@foreach($subjects as $subject)<option value="{{ $subject->id }}" @selected(old('subject_id')==$subject->id)>{{ $subject->name }}{{ $subject->grade_level ? ' · '.$subject->grade_level : '' }}</option>@endforeach</select><div class="form-text">Choose a subject to compare against your saved topics and objectives.</div></div>
            <label class="form-label">Examination file</label><label for="examFile" class="upload-zone d-block"><i class="bi bi-cloud-arrow-up"></i><strong id="fileName">Choose a file or drop it here</strong><span>PDF, DOCX or TXT · Up to 10 MB</span><input id="examFile" class="visually-hidden" type="file" name="file" accept=".pdf,.docx,.txt" required></label>
            <div class="d-flex justify-content-between align-items-center mt-4 flex-wrap gap-2"><span class="form-text"><i class="bi bi-lock me-1"></i>Encrypted session · Private file storage</span><button class="btn btn-primary"><i class="bi bi-stars me-1"></i> Analyze with AI</button></div>
        </form>
    </div>
    <div class="form-card">
        <h2>What you’ll get</h2><p class="section-hint">A structured, reviewable report in moments.</p>
        <div class="activity-list">
            <div class="activity-item"><span class="activity-symbol"><i class="bi bi-pie-chart"></i></span><span class="activity-text"><strong>Coverage & difficulty</strong><small>Distribution by curriculum topic and challenge level</small></span></div>
            <div class="activity-item"><span class="activity-symbol" style="color:#25a36e;background:#e8f8f0"><i class="bi bi-bullseye"></i></span><span class="activity-text"><strong>Learning objectives</strong><small>Objective alignment and topics needing attention</small></span></div>
            <div class="activity-item"><span class="activity-symbol" style="color:#e3912e;background:#fff3e5"><i class="bi bi-exclamation-diamond"></i></span><span class="activity-text"><strong>Quality signals</strong><small>Potential duplicates and unclear questions</small></span></div>
            <div class="activity-item"><span class="activity-symbol" style="color:#8963d7;background:#f1edfc"><i class="bi bi-lightbulb"></i></span><span class="activity-text"><strong>Actionable suggestions</strong><small>Accept, revise, or dismiss AI recommendations</small></span></div>
        </div>
        <div class="alert alert-info mt-3 mb-0" style="font-size:11px"><i class="bi bi-info-circle me-1"></i>AI classifications can be imperfect. Confirm every result before making assessment decisions.</div>
    </div>
</div>
<div class="loader-overlay" id="loadingOverlay"><span class="spinner"></span><strong>Analyzing your examination…</strong><span class="muted">Gemini is reading the document and mapping curriculum coverage.</span></div>
@endsection
