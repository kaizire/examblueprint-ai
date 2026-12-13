@extends('layouts.app')
@section('title','Analysis report')
@section('crumb','Analysis report')
@section('content')
@php($report=$exam->report)
<div class="page-head"><div><span class="eyebrow">AI ANALYSIS REPORT · {{ $exam->created_at->format('M j, Y') }}</span><h1>{{ $exam->title }}</h1><p>Review the findings before using them to make assessment decisions.</p></div><a href="{{ route('analyzer') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Analyze another</a></div>
<div class="alert alert-warning app-alert"><i class="bi bi-exclamation-triangle"></i><div><strong>Teacher review required.</strong> Topic, objective, difficulty, and quality labels are AI-generated suggestions and may be incorrect.</div></div>
<div class="form-card"><div class="report-kpis"><div class="report-kpi"><span>Total questions identified</span><strong>{{ $report?->total_questions ?? $exam->questions->count() }}</strong></div><div class="report-kpi"><span>Topics represented</span><strong>{{ count($report?->topic_distribution ?? []) }}</strong></div><div class="report-kpi"><span>Potential duplicate pairs</span><strong>{{ count($report?->duplicates ?? []) }}</strong></div></div><div class="mt-3 p-3 rounded-3" style="background:#f8faff;color:#536783;font-size:12px;line-height:1.6"><span class="eyebrow mb-1">OVERALL BALANCE</span>{{ $report?->balance_summary ?? 'No balance summary available.' }}</div></div>
<div class="dashboard-grid">
    <section class="panel"><div class="panel-heading"><div><h2>Topic coverage</h2><p>Share of identified questions by topic</p></div></div><div class="chart-holder"><canvas id="topicChart"></canvas></div></section>
    <section class="panel"><div class="panel-heading"><div><h2>Difficulty mix</h2><p>AI-estimated question challenge</p></div></div><div class="chart-holder"><canvas id="difficultyChart"></canvas></div></section>
</div>
<div class="dashboard-grid">
    <section class="panel"><div class="panel-heading"><div><h2>Missing or underrepresented topics</h2><p>Compare these against your intended learning plan.</p></div></div>
        @forelse($report?->missing_topics ?? [] as $topic)<div class="activity-item"><span class="activity-symbol" style="color:#e3912e;background:#fff3e5"><i class="bi bi-exclamation"></i></span><span class="activity-text"><strong>{{ is_string($topic)?$topic:json_encode($topic) }}</strong><small>Consider whether more coverage is appropriate.</small></span><a class="btn btn-sm btn-light" href="{{ route('generator',['topic'=>is_string($topic)?$topic:'']) }}">Draft questions</a></div>@empty<div class="empty-state"><i class="bi bi-check2-circle"></i><strong>No missing topics were reported</strong><p>Still verify this against the official curriculum.</p></div>@endforelse
    </section>
    <section class="panel"><div class="panel-heading"><div><h2>Learning objective coverage</h2><p>AI mapping to objectives from this subject</p></div></div>
        @forelse($report?->objective_coverage ?? [] as $objective)<div class="activity-item"><span class="activity-symbol" style="color:#25a36e;background:#e8f8f0"><i class="bi bi-bullseye"></i></span><span class="activity-text"><strong>{{ $objective['objective'] ?? 'Objective' }}</strong><small>{{ $objective['question_count'] ?? 0 }} question(s) mapped</small></span></div>@empty<div class="empty-state"><i class="bi bi-bullseye"></i><strong>No objective mappings returned</strong><p>Add curriculum objectives to your subject and try again.</p></div>@endforelse
    </section>
</div>
<div class="dashboard-grid">
    <section class="panel"><div class="panel-heading"><div><h2>AI recommendations</h2><p>Edit the suggestion or record your decision.</p></div></div>
        @forelse($report?->recommendations ?? [] as $item)<div class="suggestion"><form method="POST" action="{{ route('recommendations.update',$item) }}">@csrf @method('PATCH')<textarea class="form-control" rows="2" name="recommendation" required>{{ $item->recommendation }}</textarea><select class="form-select" name="status" style="max-width:145px"><option value="pending" @selected($item->status==='pending')>Pending review</option><option value="accepted" @selected($item->status==='accepted')>Accept</option><option value="rejected" @selected($item->status==='rejected')>Dismiss</option></select><button class="btn btn-sm btn-primary">Save</button></form></div>@empty<div class="empty-state"><i class="bi bi-lightbulb"></i><strong>No recommendations found</strong><p>Review topic distribution and potential issues below.</p></div>@endforelse
    </section>
    <section class="panel"><div class="panel-heading"><div><h2>Potential duplicates & issues</h2><p>Items flagged for your attention</p></div></div>
        @forelse($report?->duplicates ?? [] as $duplicate)<div class="suggestion"><p><strong>Possible duplicate</strong><br>{{ $duplicate['reason'] ?? 'Similar question wording' }}</p><small>{{ implode(' · ', $duplicate['questions'] ?? []) }}</small></div>@empty<p class="muted">No duplicate pairs were flagged.</p>@endforelse
        @forelse($report?->issues ?? [] as $issue)<div class="suggestion"><p><strong>Review question</strong><br>{{ $issue['question'] ?? '' }}</p><small>{{ $issue['issue'] ?? '' }}</small></div>@empty<p class="muted">No question-specific concerns were flagged.</p>@endforelse
    </section>
</div>
<section class="panel">
    <div class="panel-heading">
        <div><h2>Question classifications</h2><p>{{ $exam->questions->count() }} questions · AI topic and difficulty labels. Accepted alternatives update this report only; the original uploaded file is unchanged.</p></div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary" id="checkAllTopicFits" data-action="{{ route('reports.questions.topic-fit-all',$exam) }}"><i class="bi bi-stars me-1"></i> Check all topic fits</button>
            <button type="button" class="btn btn-light" id="downloadTopicFitResults" data-action="{{ route('reports.questions.topic-fit-download',$exam) }}" hidden><i class="bi bi-download me-1"></i> Download Word report</button>
        </div>
    </div>
    <div class="report-topic-fit-bulk-status alert mt-2" id="allTopicFitStatus" aria-live="polite" hidden></div>
    @foreach($exam->questions as $index=>$question)
        <article class="question-card report-question-classification" data-question-id="{{ $question->id }}" data-topic-fit-url="{{ route('reports.questions.topic-fit',[$exam,$question]) }}" data-replace-url="{{ route('reports.questions.replace',[$exam,$question]) }}">
            <div class="question-top">
                <span class="question-number">{{ $index+1 }}</span>
                <strong class="report-question-text" style="font-size:12px;line-height:1.5">{{ $question->question_text }}</strong>
                <span class="question-tags"><span class="pill blue">{{ $question->topic ?: 'Unclassified' }}</span><span class="pill">{{ $question->difficulty ?: 'Unrated' }}</span></span>
            </div>
            <div class="question-meta">
                {{ $question->question_type ?: 'Question type not identified' }} @if($question->learning_objective) · {{ $question->learning_objective }} @endif
                <button type="button" class="btn btn-sm btn-outline-primary report-topic-fit-check"><i class="bi bi-stars me-1"></i> Check topic fit</button>
            </div>
            <div class="report-topic-fit-feedback mt-2" aria-live="polite" hidden></div>
        </article>
    @endforeach
</section>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var topic = @json($report?->topic_distribution ?? []);
    var difficulty = @json($report?->difficulty_distribution ?? []);
    var colors = ['#3975e8', '#39b984', '#f1a341', '#8c68df', '#45b5bf', '#ec7180', '#8c9aad'];
    var topicChart = document.getElementById('topicChart');
    if (topicChart) {
        new Chart(topicChart, {
            type: 'bar',
            data: {labels: Object.keys(topic), datasets: [{data: Object.values(topic), backgroundColor: colors, borderRadius: 6, maxBarThickness: 36}]},
            options: {responsive: true, maintainAspectRatio: false, plugins: {legend: {display: false}}, scales: {x: {grid: {display: false}, ticks: {font: {size: 10}}}, y: {beginAtZero: true, grid: {color: '#edf1f6'}, ticks: {font: {size: 10}, callback: function (value) {return value + '%';}}}}}
        });
    }
    var difficultyChart = document.getElementById('difficultyChart');
    if (difficultyChart) {
        new Chart(difficultyChart, {
            type: 'doughnut',
            data: {labels: Object.keys(difficulty), datasets: [{data: Object.values(difficulty), backgroundColor: ['#37b781', '#f0a43b', '#e76e77'], borderWidth: 0, hoverOffset: 4}]},
            options: {responsive: true, maintainAspectRatio: false, cutout: '68%', plugins: {legend: {position: 'bottom', labels: {usePointStyle: true, padding: 18, font: {size: 10}}}}}
        });
    }

    var questionCards = Array.from(document.querySelectorAll('.report-question-classification'));
    var allTopicFitsButton = document.getElementById('checkAllTopicFits');
    var downloadTopicFitButton = document.getElementById('downloadTopicFitResults');
    var bulkStatus = document.getElementById('allTopicFitStatus');
    var lastBulkResults = null;

    function showBulkStatus(className, message) {
        bulkStatus.hidden = false;
        bulkStatus.className = 'report-topic-fit-bulk-status alert mt-2 ' + className;
        bulkStatus.textContent = message;
    }

    async function useAlternative(card, accept, replacement) {
        accept.disabled = true;
        try {
            var saveResponse = await fetch(card.dataset.replaceUrl, {
                method: 'PATCH',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({question_text: replacement.question_text})
            });
            var saved = await saveResponse.json();
            if (!saveResponse.ok) {
                var saveErrors = saved.errors || {};
                throw new Error(Object.keys(saveErrors).length ? saveErrors[Object.keys(saveErrors)[0]][0] : 'Could not save this alternative.');
            }
            window.location.reload();
        } catch (error) {
            accept.disabled = false;
            showMessage(card, 'alert-danger', error.message);
        }
    }

    function showMessage(card, className, message) {
        var feedback = card.querySelector('.report-topic-fit-feedback');
        feedback.hidden = false;
        feedback.className = 'report-topic-fit-feedback alert mt-2 ' + className;
        feedback.textContent = message;
    }

    function showTopicFitResult(card, result) {
        var feedback = card.querySelector('.report-topic-fit-feedback');
        if (result.status !== 'unrelated') {
            showMessage(card, result.status === 'aligned' ? 'alert-success' : 'alert-secondary',
                (result.status === 'aligned' ? 'Topic fit looks good: ' : 'Topic fit is uncertain: ') + result.reason);
            return;
        }

        feedback.replaceChildren();
        feedback.hidden = false;
        feedback.className = 'report-topic-fit-feedback alert alert-warning mt-2';
        var reason = document.createElement('p');
        reason.className = 'mb-2';
        reason.textContent = 'Possible topic mismatch: ' + result.reason;
        feedback.appendChild(reason);
        var suggestedQuestion = document.createElement('p');
        suggestedQuestion.textContent = result.replacement.question_text;
        feedback.appendChild(suggestedQuestion);
        if (result.replacement.source_basis) {
            var source = document.createElement('small');
            source.className = 'd-block mb-2';
            source.textContent = 'Source: ' + result.replacement.source_basis;
            feedback.appendChild(source);
        }
        var accept = document.createElement('button');
        accept.type = 'button';
        accept.className = 'btn btn-sm btn-primary';
        accept.textContent = 'Use alternative';
        accept.addEventListener('click', function () {
            useAlternative(card, accept, result.replacement);
        });
        feedback.appendChild(accept);
    }

    async function checkOneQuestion(card, check) {
        lastBulkResults = null;
        downloadTopicFitButton.hidden = true;
        check.disabled = true;
        showMessage(card, 'alert-info', 'Checking the question against its topic, learning objective, and uploaded source…');
        try {
            var response = await fetch(card.dataset.topicFitUrl, {
                method: 'POST',
                headers: {'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json'}
            });
            var result = await response.json();
            if (!response.ok) {
                var errors = result.errors || {};
                throw new Error(Object.keys(errors).length ? errors[Object.keys(errors)[0]][0] : 'Could not check this question.');
            }
            showTopicFitResult(card, result);
        } catch (error) {
            showMessage(card, 'alert-danger', error.message);
        } finally {
            check.disabled = false;
        }
    }

    questionCards.forEach(function (card) {
        var check = card.querySelector('.report-topic-fit-check');
        check.addEventListener('click', function () {
            checkOneQuestion(card, check);
        });
    });

    allTopicFitsButton.addEventListener('click', async function () {
        lastBulkResults = null;
        downloadTopicFitButton.hidden = true;
        allTopicFitsButton.disabled = true;
        questionCards.forEach(function (card) {
            card.querySelector('.report-topic-fit-check').disabled = true;
        });
        showBulkStatus('alert-info', 'Checking topic fit for ' + questionCards.length + ' questions…');
        try {
            var response = await fetch(allTopicFitsButton.dataset.action, {
                method: 'POST',
                headers: {'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json'}
            });
            var result = await response.json();
            if (!response.ok) {
                var errors = result.errors || {};
                throw new Error(Object.keys(errors).length ? errors[Object.keys(errors)[0]][0] : 'Could not check all questions.');
            }
            if (!Array.isArray(result.results) || result.results.length !== questionCards.length) {
                throw new Error('The AI response did not include a result for every question.');
            }
            var cardsById = {};
            questionCards.forEach(function (card) { cardsById[card.dataset.questionId] = card; });
            result.results.forEach(function (item) {
                var card = cardsById[String(item.question_id)];
                if (!card) throw new Error('The AI response included an unknown question.');
                showTopicFitResult(card, item);
            });
            var unrelatedCount = result.results.filter(function (item) { return item.status === 'unrelated'; }).length;
            lastBulkResults = result.results;
            downloadTopicFitButton.hidden = false;
            showBulkStatus('alert-success', 'Checked all ' + result.results.length + ' questions. ' + unrelatedCount + ' possible mismatch(es) flagged for review.');
        } catch (error) {
            showBulkStatus('alert-danger', error.message);
        } finally {
            allTopicFitsButton.disabled = false;
            questionCards.forEach(function (card) {
                card.querySelector('.report-topic-fit-check').disabled = false;
            });
        }
    });

    downloadTopicFitButton.addEventListener('click', async function () {
        if (!lastBulkResults) return;
        downloadTopicFitButton.disabled = true;
        showBulkStatus('alert-info', 'Preparing the Word report…');
        try {
            var response = await fetch(downloadTopicFitButton.dataset.action, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({results: lastBulkResults})
            });
            if (!response.ok) {
                var errorResult = await response.json();
                var errors = errorResult.errors || {};
                throw new Error(Object.keys(errors).length ? errors[Object.keys(errors)[0]][0] : 'Could not create the Word report.');
            }
            var reportBlob = await response.blob();
            var downloadUrl = window.URL.createObjectURL(reportBlob);
            var link = document.createElement('a');
            var disposition = response.headers.get('Content-Disposition') || '';
            var filename = disposition.match(/filename="?([^";]+)"?/i);
            link.href = downloadUrl;
            link.download = filename ? filename[1] : 'topic-fit-check.docx';
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(function () { window.URL.revokeObjectURL(downloadUrl); }, 1000);
            showBulkStatus('alert-success', 'Word report downloaded.');
        } catch (error) {
            showBulkStatus('alert-danger', error.message);
        } finally {
            downloadTopicFitButton.disabled = false;
        }
    });
});
</script>
@endpush
