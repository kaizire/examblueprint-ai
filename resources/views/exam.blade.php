@extends('layouts.app')
@section('title','Review exam')
@section('crumb','Exam review')
@push('head')
<link rel="stylesheet" href="{{ asset('css/exam-review.css') }}">
@endpush
@section('content')
<div class="exam-review">
    <header class="review-hero">
        <div class="review-hero-copy">
            <div class="review-eyebrow"><i class="bi bi-journal-check"></i> REVIEW & APPROVE</div>
            <div class="review-title-row">
                <h1>{{ $exam->title }}</h1>
                <span class="review-status {{ $exam->status === 'approved' ? 'is-approved' : 'is-draft' }}">
                    <i class="bi {{ $exam->status === 'approved' ? 'bi-patch-check-fill' : 'bi-pencil-square' }}"></i>
                    {{ $exam->status === 'approved' ? 'Approved' : 'Draft' }}
                </span>
            </div>
            <p class="review-subtitle">Review the questions, verify the answers, and make any final edits before sharing.</p>
            <div class="review-meta">
                <span><i class="bi bi-book"></i>{{ $exam->subject_name }}</span>
                @if($exam->grade_level)<span><i class="bi bi-mortarboard"></i>{{ $exam->grade_level }}</span>@endif
                <span><i class="bi bi-list-ol"></i>{{ $exam->questions->count() }} questions</span>
                <span><i class="bi bi-clock"></i>{{ $exam->time_limit ? $exam->time_limit.' minutes' : 'No time limit' }}</span>
            </div>
        </div>
        <div class="review-toolbar" aria-label="Exam actions">
            <a class="btn btn-light" target="_blank" rel="noopener" href="{{ route('exams.print',$exam) }}"><i class="bi bi-printer me-1"></i> Print / PDF</a>
            <a href="{{ route('exams.download',$exam) }}" class="btn btn-light"><i class="bi bi-file-earmark-word me-1"></i> Word export</a>
            <form method="POST" action="{{ route('exams.duplicate',$exam) }}">@csrf<button class="btn btn-light"><i class="bi bi-copy me-1"></i> Duplicate</button></form>
        </div>
    </header>

    <div class="review-notice" role="note">
        <span class="review-notice-icon"><i class="bi bi-shield-check"></i></span>
        <div><strong>Your review matters</strong><p>AI-generated content is a draft. Verify subject-matter correctness, answer keys, fairness, and accessibility before approving or distributing.</p></div>
    </div>

    <form method="POST" action="{{ route('exams.update',$exam) }}" id="examEditForm">
        @csrf
        <section class="form-card review-details" aria-labelledby="examDetailsHeading">
            <div class="review-section-heading">
                <span class="review-section-icon"><i class="bi bi-sliders"></i></span>
                <div><h2 id="examDetailsHeading">Exam details</h2><p>Set the title, directions, and approval status.</p></div>
            </div>
            <div class="review-details-grid">
                <div>
                    <label class="form-label" for="examTitle">Exam title</label>
                    <input class="form-control" id="examTitle" name="title" value="{{ $exam->title }}" required>
                </div>
                <div>
                    <label class="form-label" for="examStatus">Approval status</label>
                    <select class="form-select" id="examStatus" name="status">
                        <option value="draft" @selected($exam->status==='draft')>Draft</option>
                        <option value="approved" @selected($exam->status==='approved')>Approved by me</option>
                    </select>
                </div>
                <div class="review-instructions">
                    <label class="form-label" for="examInstructions">Instructions <span>Optional</span></label>
                    <textarea class="form-control" id="examInstructions" name="instructions" rows="2" placeholder="Add directions students should read before starting.">{{ $exam->instructions }}</textarea>
                </div>
            </div>
        </section>

        <section class="panel review-questions" aria-labelledby="questionsHeading">
            <div class="review-questions-heading">
                <div class="review-section-heading">
                    <span class="review-section-icon"><i class="bi bi-card-checklist"></i></span>
                    <div><h2 id="questionsHeading">Questions <span class="review-count">{{ $exam->questions->count() }}</span></h2><p>Review and edit each question, answer key, and curriculum mapping.</p></div>
                </div>
                <div class="review-question-tools">
                    <button type="button" class="btn btn-light btn-sm" id="shuffleQuestions"><i class="bi bi-shuffle me-1"></i> Shuffle</button>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="addQuestion"><i class="bi bi-plus-lg me-1"></i> Add question</button>
                </div>
            </div>

            <div id="questionList" class="review-question-list">
                @foreach($exam->questions as $index=>$question)
                    <article class="question-card editable-question review-question-card">
                        <div class="review-question-header">
                            <div class="review-question-identity">
                                <span class="question-number question-index">{{ $index+1 }}</span>
                                <div class="review-question-labels">
                                    <strong>Question {{ $index+1 }}</strong>
                                    <div class="review-question-tags"><span class="pill blue">{{ $question->question_type }}</span><span class="pill">{{ $question->difficulty }}</span></div>
                                </div>
                            </div>
                            <div class="review-question-actions">
                                <button type="button" class="btn btn-light btn-sm topic-fit-check" data-action="{{ route('exams.questions.topic-fit',[$exam,$question]) }}"><i class="bi bi-stars me-1"></i> Check topic fit</button>
                                <button type="button" class="icon-button remove-question" title="Remove question" aria-label="Remove question"><i class="bi bi-trash3"></i></button>
                            </div>
                        </div>
                        <input type="hidden" name="questions[{{ $index }}][id]" value="{{ $question->id }}">
                        <input type="hidden" name="questions[{{ $index }}][source_basis]" value="{{ $question->source_basis }}">

                        <div class="review-question-content">
                            <div class="review-field">
                                <label class="form-label" for="questionText{{ $question->id }}">Question prompt</label>
                                <textarea class="form-control" id="questionText{{ $question->id }}" rows="2" name="questions[{{ $index }}][question_text]" required>{{ $question->question_text }}</textarea>
                            </div>
                            <div class="form-grid review-answer-grid">
                                <div class="review-field">
                                    <label class="form-label" for="questionChoices{{ $question->id }}">Answer choices <span>One per line · A, B, C, D</span></label>
                                    <textarea class="form-control choices-input" id="questionChoices{{ $question->id }}" rows="4" name="questions[{{ $index }}][choices]">{{ collect($question->choices ?? [])->values()->map(fn ($choice, $choiceIndex) => chr(65 + $choiceIndex).'. '.$choice)->implode("\n") }}</textarea>
                                    <button type="button" class="btn btn-sm btn-link px-0 shuffle-choices"><i class="bi bi-shuffle me-1"></i> Shuffle choices</button>
                                </div>
                                <div class="review-field">
                                    <label class="form-label" for="questionAnswer{{ $question->id }}">Suggested answer</label>
                                    <textarea class="form-control" id="questionAnswer{{ $question->id }}" rows="3" name="questions[{{ $index }}][correct_answer]" required>{{ $question->correct_answer }}</textarea>
                                </div>
                            </div>
                            <div class="form-grid review-mapping-grid">
                                <div class="review-field">
                                    <label class="form-label" for="questionExplanation{{ $question->id }}">Explanation</label>
                                    <textarea class="form-control" id="questionExplanation{{ $question->id }}" rows="2" name="questions[{{ $index }}][explanation]">{{ $question->explanation }}</textarea>
                                </div>
                                <div class="review-mapping">
                                    <div class="review-field">
                                        <label class="form-label" for="questionTopic{{ $question->id }}">Topic</label>
                                        <input class="form-control" id="questionTopic{{ $question->id }}" name="questions[{{ $index }}][topic]" value="{{ $question->topic }}">
                                    </div>
                                    <div class="review-field">
                                        <label class="form-label" for="questionObjective{{ $question->id }}">Learning objective</label>
                                        <input class="form-control" id="questionObjective{{ $question->id }}" name="questions[{{ $index }}][learning_objective]" value="{{ $question->learning_objective }}">
                                    </div>
                                </div>
                            </div>
                            @if($question->source_basis)
                                <div class="review-source">
                                    <span class="review-source-icon"><i class="bi bi-journal-text"></i></span>
                                    <div><strong>Lesson source used</strong><blockquote>{{ $question->source_basis }}</blockquote><p>AI-provided excerpt. Compare it with your lesson notes to confirm the question is supported.</p></div>
                                </div>
                            @endif
                        </div>
                        <div class="topic-fit-result mt-2" aria-live="polite" hidden></div>
                    </article>
                @endforeach
            </div>
        </section>

        <div class="sticky-actions review-save-bar">
            <a class="btn btn-light me-auto" href="{{ route('history') }}"><i class="bi bi-arrow-left me-1"></i> Back to history</a>
            <button type="button" class="btn btn-light" id="toggleAnswers"><i class="bi bi-eye-slash me-1"></i> Hide answers</button>
            <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i> Save draft</button>
            <button class="btn btn-success" onclick="document.querySelector('[name=status]').value='approved'"><i class="bi bi-patch-check me-1"></i> Approve & save</button>
        </div>
    </form>

    <form method="POST" action="{{ route('exams.destroy',$exam) }}" class="review-delete-form" data-confirm="Delete this examination and all its questions?">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger"><i class="bi bi-trash3 me-1"></i> Delete this examination</button></form>
</div>

<template id="questionTemplate">
    <article class="question-card editable-question review-question-card">
        <div class="review-question-header">
            <div class="review-question-identity"><span class="question-number question-index"></span><div class="review-question-labels"><strong>Question</strong><div class="review-question-tags"><span class="pill blue">New question</span></div></div></div>
            <div class="review-question-actions"><button type="button" class="icon-button remove-question" title="Remove question" aria-label="Remove question"><i class="bi bi-trash3"></i></button></div>
        </div>
        <input type="hidden" data-name="id" value="">
        <input type="hidden" data-name="source_basis" value="">
        <div class="review-question-content">
            <div class="review-field"><label class="form-label">Question prompt</label><textarea class="form-control" rows="2" data-name="question_text" required></textarea></div>
            <div class="form-grid review-answer-grid">
                <div class="review-field"><label class="form-label">Answer choices <span>One per line · A, B, C, D</span></label><textarea class="form-control choices-input" rows="4" data-name="choices" placeholder="A. First choice&#10;B. Second choice&#10;C. Third choice&#10;D. Fourth choice"></textarea><button type="button" class="btn btn-sm btn-link px-0 shuffle-choices"><i class="bi bi-shuffle me-1"></i> Shuffle choices</button></div>
                <div class="review-field"><label class="form-label">Suggested answer</label><textarea class="form-control" rows="3" data-name="correct_answer" required></textarea></div>
            </div>
            <div class="form-grid review-mapping-grid">
                <div class="review-field"><label class="form-label">Explanation</label><textarea class="form-control" rows="2" data-name="explanation"></textarea></div>
                <div class="review-mapping"><div class="review-field"><label class="form-label">Topic</label><input class="form-control" data-name="topic"></div><div class="review-field"><label class="form-label">Learning objective</label><input class="form-control" data-name="learning_objective"></div></div>
            </div>
        </div>
    </article>
</template>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var list = document.getElementById('questionList');
    var template = document.getElementById('questionTemplate');

    function renumber() {
        Array.from(list.querySelectorAll('.editable-question')).forEach(function (card, index) {
            card.querySelector('.question-index').textContent = index + 1;
            card.querySelectorAll('[data-name]').forEach(function (field) {
                field.name = 'questions[' + index + '][' + field.dataset.name + ']';
            });
        });
    }

    function field(card, name) {
        return card.querySelector('[name$="[' + name + ']"]');
    }

    function showTopicFit(card, result) {
        var feedback = card.querySelector('.topic-fit-result');
        feedback.hidden = false;
        feedback.replaceChildren();
        feedback.className = 'topic-fit-result alert mt-2 ' + (result.status === 'unrelated' ? 'alert-warning' : (result.status === 'uncertain' ? 'alert-secondary' : 'alert-success'));

        var reason = document.createElement('p');
        reason.className = 'mb-2';
        reason.textContent = (result.status === 'unrelated' ? 'Possible topic mismatch: ' : (result.status === 'uncertain' ? 'Topic fit is uncertain: ' : 'Topic fit looks good: ')) + result.reason;
        feedback.appendChild(reason);
        if (result.status !== 'unrelated') return;

        var replacement = result.replacement;
        card.topicFitReplacement = replacement;
        var title = document.createElement('strong');
        title.textContent = 'Suggested alternative';
        feedback.appendChild(title);
        var prompt = document.createElement('p');
        prompt.className = 'mb-2';
        prompt.textContent = replacement.question_text;
        feedback.appendChild(prompt);
        if (replacement.choices.length) {
            var choices = document.createElement('ul');
            choices.className = 'mb-2';
            replacement.choices.forEach(function (choice) {
                var item = document.createElement('li');
                item.textContent = choice;
                choices.appendChild(item);
            });
            feedback.appendChild(choices);
        }
        var answer = document.createElement('p');
        answer.className = 'mb-2';
        answer.textContent = 'Suggested answer: ' + replacement.correct_answer;
        feedback.appendChild(answer);
        if (replacement.explanation) {
            var explanation = document.createElement('p');
            explanation.className = 'mb-2';
            explanation.textContent = 'Explanation: ' + replacement.explanation;
            feedback.appendChild(explanation);
        }

        var accept = document.createElement('button');
        accept.type = 'button';
        accept.className = 'btn btn-sm btn-primary';
        accept.textContent = 'Use suggestion';
        accept.addEventListener('click', function () {
            field(card, 'question_text').value = replacement.question_text;
            field(card, 'choices').value = replacement.choices.join('\n');
            field(card, 'correct_answer').value = replacement.correct_answer;
            field(card, 'explanation').value = replacement.explanation;
            field(card, 'topic').value = replacement.topic;
            field(card, 'learning_objective').value = replacement.learning_objective;
            field(card, 'source_basis').value = replacement.source_basis || '';
            feedback.className = 'topic-fit-result alert alert-success mt-2';
            feedback.textContent = 'Suggestion added to the form. Review it, then save the exam to keep the change.';
        });
        feedback.appendChild(accept);
    }

    document.getElementById('addQuestion').addEventListener('click', function () {
        list.appendChild(template.content.cloneNode(true));
        renumber();
    });
    document.getElementById('shuffleQuestions').addEventListener('click', function () {
        Array.from(list.children).sort(function () { return Math.random() - 0.5; }).forEach(function (card) {
            list.appendChild(card);
        });
        renumber();
    });
    list.addEventListener('click', async function (event) {
        var shuffle = event.target.closest('.shuffle-choices');
        if (shuffle) {
            var input = shuffle.parentElement.querySelector('.choices-input');
            var items = input.value.split(/\r?\n/).filter(Boolean);
            for (var index = items.length - 1; index > 0; index--) {
                var swapIndex = Math.floor(Math.random() * (index + 1));
                [items[index], items[swapIndex]] = [items[swapIndex], items[index]];
            }
            input.value = items.join('\n');
            return;
        }

        var check = event.target.closest('.topic-fit-check');
        if (check) {
            var card = check.closest('.editable-question');
            var feedback = card.querySelector('.topic-fit-result');
            var originalLabel = check.textContent.trim();
            check.disabled = true;
            check.textContent = 'Checking topic fit…';
            feedback.hidden = false;
            feedback.className = 'topic-fit-result alert alert-info mt-2';
            feedback.textContent = 'Checking the question against its topic, objective, and available lesson source…';
            try {
                var response = await fetch(check.dataset.action, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        question_text: field(card, 'question_text').value,
                        choices: field(card, 'choices').value,
                        correct_answer: field(card, 'correct_answer').value,
                        explanation: field(card, 'explanation').value,
                        topic: field(card, 'topic').value,
                        learning_objective: field(card, 'learning_objective').value
                    })
                });
                var result = await response.json();
                if (!response.ok) {
                    var errors = result.errors || {};
                    var message = Object.keys(errors).length ? errors[Object.keys(errors)[0]][0] : 'Could not check this question.';
                    throw new Error(message);
                }
                showTopicFit(card, result);
            } catch (error) {
                feedback.className = 'topic-fit-result alert alert-danger mt-2';
                feedback.textContent = error.message;
            } finally {
                check.disabled = false;
                check.textContent = originalLabel;
            }
            return;
        }

        if (event.target.closest('.remove-question')) {
            event.target.closest('.editable-question').remove();
            renumber();
        }
    });

    var hidden = false;
    document.getElementById('toggleAnswers').addEventListener('click', function () {
        hidden = !hidden;
        list.querySelectorAll('[name$="[correct_answer]"],[name$="[explanation]"]').forEach(function (input) {
            input.closest('.form-grid').style.display = hidden ? 'none' : '';
        });
        this.innerHTML = hidden ? '<i class="bi bi-eye me-1"></i> Show answers' : '<i class="bi bi-eye-slash me-1"></i> Hide answers';
    });
});
</script>
@endpush
