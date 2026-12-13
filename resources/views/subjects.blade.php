@extends('layouts.app')
@section('title','My subjects')
@section('crumb','My subjects')
@section('content')
<div class="page-head"><div><span class="eyebrow">CURRICULUM LIBRARY</span><h1>My subjects</h1><p>Save your topics and learning objectives to make analysis more curriculum-aware.</p></div></div>
<div class="dashboard-grid" style="grid-template-columns:minmax(0,.8fr) minmax(0,1.2fr)">
    <div class="form-card"><h2>Add a subject</h2><p class="section-hint">Topics and objectives are used as context for AI analysis and exam generation.</p><form method="POST" action="{{ route('subjects.store') }}">@csrf
        <div class="mb-3"><label class="form-label">Subject name</label><input class="form-control" name="name" value="{{ old('name') }}" placeholder="e.g. Mathematics" required></div>
        <div class="mb-3"><label class="form-label">Grade / year level</label><input class="form-control" name="grade_level" value="{{ old('grade_level') }}" placeholder="e.g. Grade 8"></div>
        <div class="mb-3"><label class="form-label">Topics <span class="fw-normal">(one per line)</span></label><textarea class="form-control" name="topics" rows="5" placeholder="Algebraic expressions&#10;Linear equations"></textarea></div>
        <div class="mb-3"><label class="form-label">Learning objectives <span class="fw-normal">(one per line)</span></label><textarea class="form-control" name="objectives" rows="5" placeholder="Simplify algebraic expressions&#10;Solve linear equations"></textarea></div>
        <button class="btn btn-primary w-100"><i class="bi bi-plus-lg me-1"></i> Save subject</button>
    </form></div>
    <section class="panel"><div class="panel-heading"><div><h2>Curriculum subjects</h2><p>{{ $subjects->count() }} saved subject(s)</p></div></div>
        @forelse($subjects as $subject)<article class="question-card"><div class="d-flex justify-content-between gap-2"><div><strong>{{ $subject->name }}</strong><div class="muted mt-1">{{ $subject->grade_level ?: 'Grade level not specified' }}</div></div><div class="d-flex gap-1"><span class="pill blue">{{ $subject->topics->count() }} topics</span><button class="icon-button" type="button" data-bs-toggle="collapse" data-bs-target="#editSubject{{ $subject->id }}" aria-label="Edit {{ $subject->name }}"><i class="bi bi-pencil"></i></button></div></div>
            @if($subject->topics->isNotEmpty())<div class="mt-3"><span class="eyebrow mb-2">TOPICS</span><div class="d-flex flex-wrap gap-1">@foreach($subject->topics as $topic)<span class="pill">{{ $topic->name }}</span>@endforeach</div></div>@endif
            @if($subject->objectives->isNotEmpty())<div class="mt-3"><span class="eyebrow mb-2">LEARNING OBJECTIVES</span><ul class="mb-0 ps-3" style="font-size:11px;color:#66758d">@foreach($subject->objectives as $objective)<li class="mb-1">{{ $objective->description }}</li>@endforeach</ul></div>@endif
            <div class="collapse mt-3" id="editSubject{{ $subject->id }}"><form method="POST" action="{{ route('subjects.update',$subject) }}" class="p-3 rounded-3" style="background:#f7f9fc">@csrf @method('PATCH')
                <div class="form-grid"><div><label class="form-label">Subject name</label><input class="form-control" name="name" value="{{ $subject->name }}" required></div><div><label class="form-label">Grade / year</label><input class="form-control" name="grade_level" value="{{ $subject->grade_level }}"></div></div>
                <div class="mt-2"><label class="form-label">Topics (one per line)</label><textarea class="form-control" name="topics" rows="3">{{ $subject->topics->pluck('name')->implode("\n") }}</textarea></div>
                <div class="mt-2"><label class="form-label">Learning objectives (one per line)</label><textarea class="form-control" name="objectives" rows="3">{{ $subject->objectives->pluck('description')->implode("\n") }}</textarea></div>
                <div class="d-flex justify-content-between mt-3"><button class="btn btn-sm btn-primary">Save curriculum</button></form>
                <form method="POST" action="{{ route('subjects.destroy',$subject) }}" data-confirm="Delete this subject and its curriculum? Existing exams will remain saved.">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger">Delete subject</button></form></div>
            </div>
        </article>@empty<div class="empty-state"><i class="bi bi-journal-bookmark"></i><strong>Your curriculum library starts here</strong><p>Add a subject with its learning goals to improve AI mapping.</p></div>@endforelse
    </section>
</div>
@endsection
