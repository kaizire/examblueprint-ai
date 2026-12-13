@extends('layouts.app')
@section('title','Exam generator')
@section('crumb','Exam generator')
@push('head')
<link rel="stylesheet" href="{{ asset('css/generator.css') }}">
@endpush
@section('content')
@php
    $topicRows = old('topics');
    if (!is_array($topicRows) || $topicRows === []) {
        $topicRows = $startingTopics !== '' ? [['name' => $startingTopics, 'lesson_content' => '']] : [['name' => '', 'lesson_content' => '']];
    }
@endphp
<div class="page-head"><div><span class="eyebrow">DESIGN A BALANCED ASSESSMENT</span><h1>Exam generator</h1><p>Set your coverage and learning goals. AI will draft questions for your review.</p></div><span class="pill blue"><i class="bi bi-stars me-1"></i>Powered by Gemini</span></div>
<section class="generator-guide" aria-labelledby="generatorGuideHeading">
    <div class="generator-guide-heading"><span class="generator-guide-icon"><i class="bi bi-signpost-split"></i></span><div><h2 id="generatorGuideHeading">How to generate an exam</h2><p>Follow these steps to create a curriculum-grounded draft.</p></div></div>
    <nav class="generator-steps" aria-label="Exam generation steps">
        <a class="generator-step" href="#exam-details"><span class="generator-step-number">1</span><span><strong>Set exam details</strong><small>Enter the title, subject, and grade level.</small></span><i class="bi bi-arrow-down-short"></i></a>
        <a class="generator-step" href="#coverage-objectives"><span class="generator-step-number">2</span><span><strong>Add coverage</strong><small>Enter topics, lesson content, and objectives.</small></span><i class="bi bi-arrow-down-short"></i></a>
        <a class="generator-step" href="#question-mix"><span class="generator-step-number">3</span><span><strong>Choose question mix</strong><small>Set the question count, type, and time limit.</small></span><i class="bi bi-arrow-down-short"></i></a>
        <a class="generator-step" href="#difficulty-distribution"><span class="generator-step-number">4</span><span><strong>Set difficulty</strong><small>Make easy, moderate, and difficult add to 100%.</small></span><i class="bi bi-arrow-down-short"></i></a>
        <a class="generator-step" href="#generator-submit"><span class="generator-step-number">5</span><span><strong>Generate and review</strong><small>Review, edit, then save or approve your draft.</small></span><i class="bi bi-arrow-down-short"></i></a>
    </nav>
</section>
<form method="POST" action="{{ route('generator.run') }}" data-loading id="generatorForm">@csrf
    <div class="form-card" id="exam-details"><h2>Exam details</h2><p class="section-hint">Start with the context your learners need.</p><div class="form-grid">
        <div><label class="form-label">Examination title</label><input class="form-control" name="title" value="{{ old('title') }}" placeholder="e.g. Foundations of biology — Unit exam" required></div>
        <div><label class="form-label">Subject name</label><input class="form-control" name="subject_name" value="{{ old('subject_name') }}" placeholder="e.g. Biology" required list="subjectNames"><datalist id="subjectNames">@foreach($subjects as $subject)<option value="{{ $subject->name }}">@endforeach</datalist></div>
        <div><label class="form-label">Saved curriculum</label><select class="form-select" name="subject_id" id="curriculumSelect"><option value="">Enter coverage manually below</option>@foreach($subjects as $subject)<option value="{{ $subject->id }}" data-topics="{{ $subject->topics->pluck('name')->implode("\n") }}" data-objectives="{{ $subject->objectives->pluck('description')->implode("\n") }}" @selected(old('subject_id')==$subject->id)>{{ $subject->name }}</option>@endforeach</select><div class="form-text">Optional. Choose a subject to prefill the topic names and objectives.</div></div>
        <div><label class="form-label">Grade / year level</label><input class="form-control" name="grade_level" value="{{ old('grade_level') }}" placeholder="e.g. Grade 10"></div>
    </div></div>
    <div class="form-card" id="coverage-objectives"><div class="d-flex justify-content-between align-items-start gap-3"><div><h2>Coverage & objectives</h2><p class="section-hint">Add the lesson material for every topic. Gemini will use only this content to draft supported questions and answers.</p></div><button class="btn btn-sm btn-light flex-shrink-0" type="button" id="addTopic"><i class="bi bi-plus-lg me-1"></i> Add topic</button></div>
        <div id="topicRows">
            @foreach($topicRows as $index => $topic)
                <article class="topic-input-row">
                    <div class="form-grid"><div><label class="form-label">Topic {{ $index + 1 }}</label><input class="form-control" name="topics[{{ $index }}][name]" data-topic-field="name" value="{{ $topic['name'] ?? '' }}" placeholder="e.g. Cell structure" required maxlength="180"></div><div class="topic-row-actions"><span class="form-label">Lesson content</span><button type="button" class="icon-button remove-topic" title="Remove topic" aria-label="Remove topic"><i class="bi bi-trash3"></i></button></div></div>
                    <textarea class="form-control mt-2" name="topics[{{ $index }}][lesson_content]" data-topic-field="lesson_content" rows="5" placeholder="Paste or type the lesson notes, definitions, examples, formulas, or textbook excerpt for this topic. Questions and answer keys will be grounded in this material." required minlength="10" maxlength="15000">{{ $topic['lesson_content'] ?? '' }}</textarea>
                    <div class="form-text">Required · 10–15,000 characters · This topic’s questions must be supported by this material.</div>
                </article>
            @endforeach
        </div>
        <div class="mt-3"><label class="form-label">Learning objectives</label><textarea class="form-control" id="objectivesInput" name="objectives" rows="4" placeholder="Explain cell functions&#10;Predict inheritance patterns&#10;Analyze ecological relationships" required>{{ old('objectives') }}</textarea><div class="form-text">One objective per line. Questions will be mapped to these goals and the topic content above.</div></div>
        <div class="alert alert-info mt-3 mb-0" style="font-size:11px"><i class="bi bi-info-circle me-1"></i>AI will not fill gaps with outside facts. Add more lesson content if it is too brief to support your requested number of questions. Verify every generated answer.</div>
    </div>
    <div class="form-card" id="question-mix"><h2>Question mix</h2><p class="section-hint">Choose how many questions and which formats to use.</p><div class="form-grid mb-3"><div><label class="form-label">Total questions</label><input class="form-control" type="number" min="1" max="100" name="question_count" value="{{ old('question_count',20) }}" required></div><div><label class="form-label">Time limit (minutes)</label><input class="form-control" type="number" min="1" max="600" name="time_limit" value="{{ old('time_limit') }}" placeholder="Optional"></div></div>
        <label class="form-label">Question types <span class="fw-normal">(choose at least one)</span></label>
        <div class="check-grid">@foreach(['Multiple Choice','True or False','Identification','Fill in the Blanks','Matching Type','Enumeration','Short Answer','Essay'] as $type)<label class="check-option"><input class="form-check-input me-1" type="checkbox" name="question_types[]" value="{{ $type }}" @checked(in_array($type,old('question_types',['Multiple Choice','Short Answer'])))> {{ $type }}</label>@endforeach</div>
    </div>
    <div class="form-card" id="difficulty-distribution"><h2>Difficulty distribution</h2><p class="section-hint">Set percentages adding to 100. The AI will target this mix as closely as possible.</p><div class="difficulty-row">
        <div><label class="form-label">Easy (%)</label><input class="form-control difficulty-input" type="number" min="0" max="100" name="easy_percent" value="{{ old('easy_percent',30) }}" required></div>
        <div><label class="form-label">Moderate (%)</label><input class="form-control difficulty-input" type="number" min="0" max="100" name="moderate_percent" value="{{ old('moderate_percent',50) }}" required></div>
        <div><label class="form-label">Difficult (%)</label><input class="form-control difficulty-input" type="number" min="0" max="100" name="difficult_percent" value="{{ old('difficult_percent',20) }}" required></div>
    </div><div class="d-flex justify-content-between mt-2"><span class="form-text">Percentages must equal 100%.</span><span id="difficultyTotal" class="form-text fw-bold"></span></div></div>
    <div class="form-card"><h2>Instructions</h2><p class="section-hint">Optional directions that will appear at the beginning of the exam.</p><textarea class="form-control" name="instructions" rows="3" placeholder="Read each question carefully. Select the best answer.">{{ old('instructions') }}</textarea></div>
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3" id="generator-submit"><span class="muted"><i class="bi bi-shield-check me-1"></i>Generated questions and answers are drafts—not verified facts.</span><button class="btn btn-primary btn-lg"><i class="bi bi-magic me-1"></i> Generate exam draft</button></div>
</form>
<div class="loader-overlay" id="loadingOverlay"><span class="spinner"></span><strong>Building your exam…</strong><span class="muted">Questions are generated, checked for structure, and saved for review.</span></div>
<template id="topicTemplate"><article class="topic-input-row"><div class="form-grid"><div><label class="form-label">Topic</label><input class="form-control" data-topic-field="name" placeholder="e.g. Genetics" required maxlength="180"></div><div class="topic-row-actions"><span class="form-label">Lesson content</span><button type="button" class="icon-button remove-topic" title="Remove topic" aria-label="Remove topic"><i class="bi bi-trash3"></i></button></div></div><textarea class="form-control mt-2" data-topic-field="lesson_content" rows="5" placeholder="Paste or type the lesson notes, definitions, examples, formulas, or textbook excerpt for this topic." required minlength="10" maxlength="15000"></textarea><div class="form-text">Required · 10–15,000 characters · This topic’s questions must be supported by this material.</div></article></template>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded',function(){var rows=document.getElementById('topicRows'),template=document.getElementById('topicTemplate');function renumber(){Array.from(rows.querySelectorAll('.topic-input-row')).forEach(function(row,index){row.querySelector('.form-label').textContent='Topic '+(index+1);row.querySelectorAll('[data-topic-field]').forEach(function(field){field.name='topics['+index+']['+field.dataset.topicField+']'})})}document.getElementById('addTopic').addEventListener('click',function(){rows.appendChild(template.content.cloneNode(true));renumber()});rows.addEventListener('click',function(event){if(event.target.closest('.remove-topic')){if(rows.children.length>1){event.target.closest('.topic-input-row').remove();renumber()}}});var select=document.getElementById('curriculumSelect');if(select){select.addEventListener('change',function(){var option=select.options[select.selectedIndex];if(!option.value)return;var names=option.dataset.topics.split(/\\r?\\n/).filter(Boolean);rows.innerHTML='';(names.length?names:['']).forEach(function(name){rows.appendChild(template.content.cloneNode(true));var row=rows.lastElementChild;row.querySelector('[data-topic-field="name"]').value=name});renumber();document.getElementById('objectivesInput').value=option.dataset.objectives;document.querySelector('[name="subject_name"]').value=option.text.split(' · ')[0]})}var inputs=Array.from(document.querySelectorAll('.difficulty-input')),total=document.getElementById('difficultyTotal');function update(){var value=inputs.reduce(function(sum,item){return sum+(parseInt(item.value,10)||0)},0);total.textContent=value+'%';total.className='form-text fw-bold '+(value===100?'text-success':'text-danger')}inputs.forEach(function(input){input.addEventListener('input',update)});update()});
</script>
@endpush
