<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $exam->title }} · ExamBlueprint AI</title>
    <style>
        body{font-family:Arial,sans-serif;color:#172b4d;margin:38px auto;max-width:820px;padding:0 24px;font-size:12pt}.toolbar{display:flex;justify-content:flex-end;gap:8px;margin-bottom:24px}.toolbar a,.toolbar button{font:600 12px Arial;border:1px solid #dfe6ef;border-radius:6px;padding:9px 13px;background:#fff;color:#254d91;text-decoration:none;cursor:pointer}h1{font-size:22pt;margin-bottom:5px}.meta{color:#66758d;border-bottom:1px solid #ccd5e2;padding-bottom:15px;margin-bottom:18px}.instructions{margin:18px 0;padding:12px;background:#f4f7fb}.question{margin:18px 0;page-break-inside:avoid}.choice{margin:5px 0 5px 18px}.answer{color:#395f9f;font-size:10pt;margin:7px 0}.review-note{font-size:9pt;color:#7a8798;margin:24px 0}@media print{body{margin:0 auto;padding:0 12mm}.toolbar,.review-note{display:none}}
    </style>
</head>
<body>
<div class="toolbar"><a href="{{ request()->fullUrlWithQuery(['answers' => request()->boolean('answers') ? null : 1]) }}">{{ request()->boolean('answers') ? 'Hide answer key' : 'Show answer key' }}</a><button type="button" onclick="window.print()">Print / Save as PDF</button></div>
<h1>{{ $exam->title }}</h1>
<div class="meta">{{ $exam->subject_name }} @if($exam->grade_level) · {{ $exam->grade_level }} @endif · {{ $exam->questions->count() }} questions @if($exam->time_limit) · {{ $exam->time_limit }} minutes @endif</div>
@if($exam->instructions)<div class="instructions"><strong>Instructions</strong><br>{{ $exam->instructions }}</div>@endif
@foreach($exam->questions as $index=>$question)
    <div class="question"><strong>{{ $index+1 }}. {{ $question->question_text }}</strong>
        @foreach($question->choices ?? [] as $choice)<div class="choice">{{ chr(65+$loop->index) }}. {{ $choice }}</div>@endforeach
        @if(request()->boolean('answers'))<div class="answer"><strong>Suggested answer:</strong> {{ $question->correct_answer }} @if($question->explanation) — {{ $question->explanation }} @endif</div>@endif
    </div>
@endforeach
<p class="review-note">Generated content should be reviewed by the teacher before distribution.</p>
</body>
</html>
