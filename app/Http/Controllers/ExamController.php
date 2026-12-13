<?php

namespace App\Http\Controllers;

use App\Models\AiRecommendation;
use App\Models\ExaminationBlueprint;
use App\Models\ExaminationHistory;
use App\Models\ExaminationQuestion;
use App\Models\GeneratedExamination;
use App\Models\GeneratedQuestion;
use App\Models\Subject;
use App\Models\UploadedExamination;
use App\Services\ExamTextExtractor;
use App\Services\GeminiService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExamController extends Controller
{
    public function analyzer()
    {
        return view('analyzer', ['subjects' => auth()->user()->subjects()->with('topics', 'objectives')->get()]);
    }

    public function analyze(Request $request, ExamTextExtractor $extractor, GeminiService $gemini)
    {
        $data = $request->validate([
            'title' => 'required|string|max:180',
            'subject_id' => 'nullable|integer|exists:subjects,id',
            'file' => 'required|file|max:10240|mimes:pdf,docx,txt',
        ]);
        if (! empty($data['subject_id'])) {
            abort_unless(auth()->user()->subjects()->whereKey($data['subject_id'])->exists(), 404);
        }

        $file = $request->file('file');
        $extracted = $extractor->extract($file);
        $subject = ! empty($data['subject_id']) ? auth()->user()->subjects()->with('topics', 'objectives')->findOrFail($data['subject_id']) : null;
        $analysis = $gemini->analyze(
            $extracted['text'],
            $subject?->topics->pluck('name')->all() ?? [],
            $subject?->objectives->pluck('description')->all() ?? [],
            $extracted['pdf']
        );

        $exam = DB::transaction(function () use ($data, $file, $extracted, $analysis, $subject) {
            $exam = UploadedExamination::create([
                'user_id' => auth()->id(),
                'subject_id' => $subject?->id,
                'title' => $data['title'],
                'file_path' => $file->store('examinations/'.auth()->id(), 'local'),
                'file_type' => $extracted['extension'],
            ]);
            foreach ($analysis['questions'] as $question) {
                $exam->questions()->create([
                    'question_text' => mb_substr($question['question_text'], 0, 6000),
                    'topic' => $question['topic'] ?? 'Unclassified',
                    'learning_objective' => $question['learning_objective'] ?? null,
                    'difficulty' => $question['difficulty'] ?? null,
                    'question_type' => $question['question_type'] ?? null,
                    'issues' => $question['issues'] ?? [],
                ]);
            }
            if ($exam->questions()->count() === 0) {
                throw new \RuntimeException('Gemini did not identify any questions in this examination. Please check the source file.');
            }
            $report = $exam->report()->create([
                'total_questions' => $exam->questions()->count(),
                'topic_distribution' => $analysis['topic_distribution'],
                'difficulty_distribution' => $analysis['difficulty_distribution'],
                'objective_coverage' => $analysis['objective_coverage'] ?? [],
                'missing_topics' => $analysis['missing_topics'] ?? [],
                'duplicates' => $analysis['duplicates'] ?? [],
                'issues' => $analysis['issues'] ?? [],
                'balance_summary' => $analysis['balance_summary'] ?? 'Review all AI classifications before using this report.',
            ]);
            foreach ($analysis['recommendations'] as $recommendation) {
                if (is_string($recommendation) && trim($recommendation) !== '') {
                    $report->recommendations()->create(['recommendation' => mb_substr($recommendation, 0, 3000)]);
                }
            }
            $this->recordHistory('uploaded_examination', $exam->id, 'analyzed');

            return $exam;
        });

        return redirect()->route('reports.show', $exam);
    }

    public function report(UploadedExamination $exam)
    {
        $this->owns($exam);
        $exam->load('questions', 'report.recommendations');

        return view('report', compact('exam'));
    }

    public function checkUploadedQuestionTopicFit(
        UploadedExamination $exam,
        ExaminationQuestion $question,
        ExamTextExtractor $extractor,
        GeminiService $gemini
    ) {
        $this->owns($exam);
        abort_unless((int) $question->uploaded_examination_id === (int) $exam->id, 404);
        [$context, $pdf] = $this->uploadedQuestionTopicFitContext($exam, $extractor);

        return response()->json($gemini->checkClassifiedQuestionTopicFit([
            'question_text' => $question->question_text,
            'topic' => $question->topic,
            'learning_objective' => $question->learning_objective,
            'difficulty' => $question->difficulty,
            'question_type' => $question->question_type,
        ], $context, $pdf));
    }

    public function checkAllUploadedQuestionTopicFits(
        UploadedExamination $exam,
        ExamTextExtractor $extractor,
        GeminiService $gemini
    ) {
        $this->owns($exam);
        $exam->load('questions');
        [$context, $pdf] = $this->uploadedQuestionTopicFitContext($exam, $extractor);
        $questions = $exam->questions->map(fn ($question) => [
            'id' => $question->id,
            'question_text' => $question->question_text,
            'topic' => $question->topic,
            'learning_objective' => $question->learning_objective,
            'difficulty' => $question->difficulty,
            'question_type' => $question->question_type,
        ])->all();

        return response()->json($gemini->checkClassifiedQuestionsTopicFit($questions, $context, $pdf));
    }

    public function downloadTopicFitResults(Request $request, UploadedExamination $exam)
    {
        $this->owns($exam);
        $data = $request->validate([
            'results' => 'required|array|min:1',
            'results.*.question_id' => 'required|integer',
            'results.*.status' => 'required|in:aligned,unrelated,uncertain',
            'results.*.reason' => 'required|string|max:1000',
            'results.*.replacement' => 'nullable|array',
            'results.*.replacement.question_text' => 'required_if:results.*.status,unrelated|nullable|string|max:6000',
            'results.*.replacement.source_basis' => 'nullable|string|max:1000',
        ]);
        $questionIds = $exam->questions()->pluck('id')->all();
        $submittedIds = array_map('intval', array_column($data['results'], 'question_id'));
        if (count($submittedIds) !== count(array_unique($submittedIds))
            || count($submittedIds) !== count($questionIds)
            || array_diff($questionIds, $submittedIds) !== []
            || array_diff($submittedIds, $questionIds) !== []) {
            throw ValidationException::withMessages(['results' => 'The download must include one topic-fit result for every question in this examination.']);
        }
        foreach ($data['results'] as $result) {
            if (($result['status'] === 'unrelated') !== is_array($result['replacement'] ?? null)) {
                throw ValidationException::withMessages(['results' => 'Only unrelated questions can include an alternative.']);
            }
        }

        $questions = $exam->questions()->orderBy('position')->orderBy('id')->get()->keyBy('id');
        $results = collect($data['results'])->keyBy('question_id');
        $paragraph = static fn (string $text, bool $bold = false): string => '<w:p><w:r>'.($bold ? '<w:rPr><w:b/></w:rPr>' : '').'<w:t xml:space="preserve">'.htmlspecialchars($text, ENT_XML1 | ENT_COMPAT, 'UTF-8').'</w:t></w:r></w:p>';
        $body = $paragraph('AI Topic Fit Check', true).$paragraph($exam->title);
        foreach ($questions as $questionId => $question) {
            $result = $results->get($questionId);
            $body .= $paragraph('Question '.$question->position.': '.$question->question_text, true)
                .$paragraph('Topic: '.($question->topic ?: 'Unclassified'))
                .$paragraph('Learning objective: '.($question->learning_objective ?: 'Not specified'))
                .$paragraph('Result: '.ucfirst($result['status']))
                .$paragraph('AI review: '.$result['reason']);
            if (is_array($result['replacement'] ?? null)) {
                $body .= $paragraph('Suggested alternative: '.$result['replacement']['question_text'], true);
                if (! empty($result['replacement']['source_basis'])) {
                    $body .= $paragraph('Source excerpt: '.$result['replacement']['source_basis']);
                }
            }
        }

        $path = tempnam(storage_path('app'), 'topic-fit-');
        if ($path === false) {
            throw new \RuntimeException('The topic-fit Word document could not be created.');
        }
        $zip = new \ZipArchive;
        if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
            unlink($path);
            throw new \RuntimeException('The topic-fit Word document could not be created.');
        }
        $added = $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>')
            && $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>')
            && $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'<w:sectPr><w:pgSz w:w="12240" w:h="15840"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440"/></w:sectPr></w:body></w:document>');
        $closed = $zip->close();
        if (! $added || ! $closed) {
            unlink($path);
            throw new \RuntimeException('The topic-fit Word document could not be completed.');
        }

        return response()->download(
            $path,
            str($exam->title)->slug().'-topic-fit-check.docx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']
        )->deleteFileAfterSend();
    }

    public function replaceUploadedQuestion(Request $request, UploadedExamination $exam, ExaminationQuestion $question)
    {
        $this->owns($exam);
        abort_unless((int) $question->uploaded_examination_id === (int) $exam->id, 404);
        $data = $request->validate(['question_text' => 'required|string|max:6000']);
        $oldQuestionText = $question->question_text;
        DB::transaction(function () use ($exam, $question, $data, $oldQuestionText): void {
            $question->update(['question_text' => $data['question_text'], 'issues' => []]);

            if ($report = $exam->report) {
                $report->update([
                    'issues' => collect($report->issues ?? [])
                        ->reject(fn ($issue) => ($issue['question'] ?? null) === $oldQuestionText)
                        ->values()->all(),
                    'duplicates' => collect($report->duplicates ?? [])
                        ->reject(fn ($duplicate) => in_array($oldQuestionText, $duplicate['questions'] ?? [], true))
                        ->values()->all(),
                ]);
            }
        });

        return response()->json([
            'question_text' => $data['question_text'],
            'message' => 'Alternative saved to this analysis. The original uploaded file is unchanged.',
        ]);
    }

    public function recommendation(Request $request, AiRecommendation $recommendation)
    {
        $recommendation->load('report');
        abort_unless($recommendation->report && UploadedExamination::where('id', $recommendation->report->uploaded_examination_id)->where('user_id', auth()->id())->exists(), 404);
        $data = $request->validate(['recommendation' => 'required|string|max:3000', 'status' => 'required|in:accepted,rejected,pending']);
        $recommendation->update($data);

        return back()->with('success', 'Recommendation updated. Review remains with you.');
    }

    public function generator(Request $request)
    {
        return view('generator', [
            'subjects' => auth()->user()->subjects()->with('topics', 'objectives')->get(),
            'startingTopics' => $request->query('topic', ''),
        ]);
    }

    public function generate(Request $request, GeminiService $gemini)
    {
        $input = $request->validate([
            'title' => 'required|string|max:180',
            'subject_name' => 'required|string|max:120',
            'subject_id' => 'nullable|integer|exists:subjects,id',
            'grade_level' => 'nullable|string|max:80',
            'topics' => 'required|array|min:1|max:20',
            'topics.*.name' => 'required|string|max:180',
            'topics.*.lesson_content' => 'required|string|min:10|max:15000',
            'objectives' => 'required|string|max:5000',
            'question_count' => 'required|integer|min:1|max:100',
            'question_types' => 'required|array|min:1',
            'question_types.*' => 'required|string|in:Multiple Choice,True or False,Identification,Fill in the Blanks,Matching Type,Enumeration,Short Answer,Essay',
            'easy_percent' => 'required|integer|min:0|max:100',
            'moderate_percent' => 'required|integer|min:0|max:100',
            'difficult_percent' => 'required|integer|min:0|max:100',
            'instructions' => 'nullable|string|max:3000',
            'time_limit' => 'nullable|integer|min:1|max:600',
        ]);
        $input['topics'] = collect($input['topics'])->map(fn ($topic) => [
            'name' => trim($topic['name']),
            'lesson_content' => trim($topic['lesson_content']),
        ])->values()->all();
        $topicNames = collect($input['topics'])->map(fn ($topic) => mb_strtolower($topic['name']));
        if ($topicNames->unique()->count() !== $topicNames->count()) {
            return back()->withErrors(['topics' => 'Each topic must have a unique name.'])->withInput();
        }
        if (collect($input['topics'])->sum(fn ($topic) => mb_strlen($topic['name']) + mb_strlen($topic['lesson_content'])) > 50000) {
            return back()->withErrors(['topics' => 'Keep the combined topic lesson content under 50,000 characters.'])->withInput();
        }
        if ($input['easy_percent'] + $input['moderate_percent'] + $input['difficult_percent'] !== 100) {
            return back()->withErrors(['difficulty' => 'Difficulty percentages must total 100.'])->withInput();
        }
        if (! empty($input['subject_id'])) {
            abort_unless(auth()->user()->subjects()->whereKey($input['subject_id'])->exists(), 404);
        }
        $ai = $gemini->generate($input);
        $exam = DB::transaction(function () use ($input, $ai) {
            $exam = GeneratedExamination::create([
                'user_id' => auth()->id(),
                'subject_id' => $input['subject_id'] ?? null,
                'title' => $input['title'],
                'subject_name' => $input['subject_name'],
                'grade_level' => $input['grade_level'] ?? null,
                'instructions' => $input['instructions'] ?? null,
                'time_limit' => $input['time_limit'] ?? null,
                'source_context' => [
                    'topics' => $input['topics'],
                    'objectives' => $input['objectives'],
                ],
            ]);
            foreach ($ai['questions'] as $index => $question) {
                $exam->questions()->create([
                    'question_text' => mb_substr($question['question_text'], 0, 6000),
                    'choices' => is_array($question['choices'] ?? null) ? $question['choices'] : [],
                    'correct_answer' => mb_substr($question['correct_answer'], 0, 3000),
                    'explanation' => mb_substr($question['explanation'] ?? '', 0, 3000),
                    'topic' => $question['topic'] ?? null,
                    'learning_objective' => $question['learning_objective'] ?? null,
                    'source_basis' => $question['source_basis'],
                    'difficulty' => $question['difficulty'],
                    'question_type' => $question['question_type'],
                    'position' => $index + 1,
                ]);
            }
            $this->recordHistory('generated_examination', $exam->id, 'generated');

            return $exam;
        });

        return redirect()->route('exams.show', $exam)->with('success', 'Draft created. Review every question and answer before approving.');
    }

    public function show(GeneratedExamination $exam)
    {
        $this->owns($exam);
        $exam->load('questions');

        return view('exam', compact('exam'));
    }

    public function printExam(GeneratedExamination $exam)
    {
        $this->owns($exam);
        $exam->load('questions');

        return view('exam-print', compact('exam'));
    }

    public function regenerateQuestion(Request $request, GeneratedExamination $exam, GeneratedQuestion $question, GeminiService $gemini)
    {
        $this->owns($exam);
        abort_unless((int) $question->generated_examination_id === (int) $exam->id, 404);
        $data = $request->validate(['guidance' => 'nullable|string|max:1000']);
        $replacement = $gemini->regenerateQuestion([
            'question_text' => $question->question_text,
            'choices' => $question->choices ?? [],
            'topic' => $question->topic,
            'learning_objective' => $question->learning_objective,
            'difficulty' => $question->difficulty,
            'question_type' => $question->question_type,
        ], [
            'subject' => $exam->subject_name,
            'grade_level' => $exam->grade_level,
            'source_context' => $exam->source_context ?? [],
            'guidance' => $data['guidance'] ?? '',
            'other_questions' => $exam->questions()->where('id', '<>', $question->id)->pluck('question_text')->all(),
        ]);
        $question->update([
            'question_text' => mb_substr($replacement['question_text'], 0, 6000),
            'choices' => is_array($replacement['choices'] ?? null) ? $replacement['choices'] : [],
            'correct_answer' => mb_substr($replacement['correct_answer'], 0, 3000),
            'explanation' => mb_substr($replacement['explanation'] ?? '', 0, 3000),
            'source_basis' => $replacement['source_basis'] ?? null,
            'topic' => $replacement['topic'] ?? $question->topic,
            'learning_objective' => $replacement['learning_objective'] ?? $question->learning_objective,
            'difficulty' => in_array($replacement['difficulty'] ?? '', ['Easy', 'Moderate', 'Difficult'], true) ? $replacement['difficulty'] : $question->difficulty,
            'question_type' => $replacement['question_type'] ?? $question->question_type,
        ]);

        return back()->with('success', 'Question regenerated. Review the new wording and answer before approving.');
    }

    public function checkQuestionTopicFit(Request $request, GeneratedExamination $exam, GeneratedQuestion $question, GeminiService $gemini)
    {
        $this->owns($exam);
        abort_unless((int) $question->generated_examination_id === (int) $exam->id, 404);
        $data = $request->validate([
            'question_text' => 'required|string|max:6000',
            'choices' => 'nullable|string|max:3000',
            'correct_answer' => 'required|string|max:3000',
            'explanation' => 'nullable|string|max:3000',
            'topic' => 'nullable|string|max:180',
            'learning_objective' => 'nullable|string|max:1000',
        ]);
        $current = [
            'question_text' => $data['question_text'],
            'choices' => collect(preg_split('/\r\n|\r|\n/', $data['choices'] ?? ''))->filter()->values()->all(),
            'correct_answer' => $data['correct_answer'],
            'explanation' => $data['explanation'] ?? '',
            'topic' => $data['topic'] ?? '',
            'learning_objective' => $data['learning_objective'] ?? '',
            'difficulty' => $question->difficulty,
            'question_type' => $question->question_type,
        ];
        $context = [
            'subject' => $exam->subject_name,
            'grade_level' => $exam->grade_level,
            'source_context' => $exam->source_context ?? [],
            'other_questions' => $exam->questions()->where('id', '<>', $question->id)->pluck('question_text')->all(),
        ];

        return response()->json($gemini->checkQuestionTopicFit($current, $context));
    }

    public function updateExam(Request $request, GeneratedExamination $exam)
    {
        $this->owns($exam);
        $data = $request->validate([
            'title' => 'required|string|max:180',
            'instructions' => 'nullable|string|max:3000',
            'status' => 'required|in:draft,approved',
            'questions' => 'required|array|min:1',
            'questions.*.id' => 'nullable|integer',
            'questions.*.question_text' => 'required|string|max:6000',
            'questions.*.choices' => 'nullable|string|max:3000',
            'questions.*.correct_answer' => 'required|string|max:3000',
            'questions.*.explanation' => 'nullable|string|max:3000',
            'questions.*.topic' => 'nullable|string|max:180',
            'questions.*.learning_objective' => 'nullable|string|max:1000',
            'questions.*.source_basis' => 'nullable|string|max:3000',
        ]);
        DB::transaction(function () use ($exam, $data) {
            $exam->update(['title' => $data['title'], 'instructions' => $data['instructions'] ?? null, 'status' => $data['status']]);
            $ids = collect($data['questions'])->pluck('id')->filter()->values()->all();
            if ($ids) {
                abort_unless($exam->questions()->whereIn('id', $ids)->count() === count($ids), 404);
            }
            $exam->questions()->whereNotIn('id', $ids)->delete();
            foreach ($data['questions'] as $index => $question) {
                $attributes = [
                    'question_text' => $question['question_text'],
                    'choices' => collect(preg_split('/\r\n|\r|\n/', $question['choices'] ?? ''))
                        ->map(fn ($choice) => trim(preg_replace('/^[A-Z][.)]\s*/i', '', trim($choice)) ?? trim($choice)))
                        ->filter()->values()->all(),
                    'correct_answer' => $question['correct_answer'],
                    'explanation' => $question['explanation'] ?? '',
                    'topic' => $question['topic'] ?? null,
                    'learning_objective' => $question['learning_objective'] ?? null,
                    'source_basis' => $question['source_basis'] ?? null,
                    'position' => $index + 1,
                ];
                if (! empty($question['id'])) {
                    $exam->questions()->whereKey($question['id'])->update($attributes);
                } else {
                    $exam->questions()->create($attributes + ['difficulty' => 'Moderate', 'question_type' => 'Short Answer']);
                }
            }
        });

        return back()->with('success', $data['status'] === 'approved' ? 'Examination approved and saved.' : 'Draft saved.');
    }

    public function destroyExam(GeneratedExamination $exam)
    {
        $this->owns($exam);
        $exam->delete();

        return redirect()->route('history')->with('success', 'Examination deleted.');
    }

    public function duplicate(GeneratedExamination $exam)
    {
        $this->owns($exam);
        $copy = DB::transaction(function () use ($exam) {
            $copy = $exam->replicate();
            $copy->title .= ' (copy)';
            $copy->status = 'draft';
            $copy->save();
            foreach ($exam->questions as $question) {
                $new = $question->replicate();
                $new->generated_examination_id = $copy->id;
                $new->save();
            }

            return $copy;
        });

        return redirect()->route('exams.show', $copy);
    }

    public function download(GeneratedExamination $exam)
    {
        $this->owns($exam);
        $exam->load('questions');
        $path = tempnam(storage_path('app'), 'exam-');
        $zip = new \ZipArchive;
        if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('The Word document could not be created.');
        }
        $paragraph = static fn (string $text, bool $bold = false): string => '<w:p><w:r>'.($bold ? '<w:rPr><w:b/></w:rPr>' : '').'<w:t xml:space="preserve">'.htmlspecialchars($text, ENT_XML1 | ENT_COMPAT, 'UTF-8').'</w:t></w:r></w:p>';
        $body = $paragraph($exam->title, true).$paragraph($exam->subject_name.($exam->grade_level ? ' · '.$exam->grade_level : '').' · '.$exam->questions->count().' questions');
        if ($exam->instructions) {
            $body .= $paragraph('Instructions: '.$exam->instructions);
        }
        foreach ($exam->questions as $index => $question) {
            $body .= $paragraph(($index + 1).'. '.$question->question_text, true);
            foreach ($question->choices ?? [] as $choiceIndex => $choice) {
                $body .= $paragraph(chr(65 + $choiceIndex).'. '.$choice);
            }
            $body .= $paragraph('Suggested answer: '.$question->correct_answer);
            if ($question->explanation) {
                $body .= $paragraph('Explanation: '.$question->explanation);
            }
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'<w:sectPr><w:pgSz w:w="12240" w:h="15840"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440"/></w:sectPr></w:body></w:document>');
        $zip->close();

        return response()->download($path, str($exam->title)->slug().'.docx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->deleteFileAfterSend();
    }

    public function history()
    {
        $uploads = auth()->user()->uploadedExaminations()->with('report')->latest()->get();
        $generated = auth()->user()->generatedExaminations()->withCount('questions')->latest()->get();

        return view('history', compact('uploads', 'generated'));
    }

    public function destroyUpload(UploadedExamination $exam)
    {
        $this->owns($exam);
        Storage::disk('local')->delete($exam->file_path);
        $exam->delete();

        return redirect()->route('history')->with('success', 'Uploaded examination deleted.');
    }

    public function downloadUpload(UploadedExamination $exam)
    {
        $this->owns($exam);
        abort_unless(Storage::disk('local')->exists($exam->file_path), 404);

        return Storage::disk('local')->download($exam->file_path, str($exam->title)->slug().'.'.$exam->file_type);
    }

    public function subjects()
    {
        return view('subjects', ['subjects' => auth()->user()->subjects()->with('topics', 'objectives')->latest()->get()]);
    }

    public function storeSubject(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('subjects')->where('user_id', auth()->id())],
            'grade_level' => 'nullable|string|max:80',
            'topics' => 'nullable|string|max:4000',
            'objectives' => 'nullable|string|max:4000',
        ]);
        $subject = DB::transaction(function () use ($data) {
            $subject = auth()->user()->subjects()->create(['name' => $data['name'], 'grade_level' => $data['grade_level'] ?? null]);
            $topicNames = collect(preg_split('/\r\n|\r|\n/', $data['topics'] ?? ''))
                ->map(fn ($topic) => trim($topic))->filter()->unique(fn ($topic) => mb_strtolower($topic));
            foreach ($topicNames as $topic) {
                $subject->topics()->create(['name' => $topic]);
            }
            $objectives = collect(preg_split('/\r\n|\r|\n/', $data['objectives'] ?? ''))
                ->map(fn ($objective) => trim($objective))->filter()->unique(fn ($objective) => mb_strtolower($objective));
            foreach ($objectives as $objective) {
                $subject->objectives()->create(['description' => $objective]);
            }

            return $subject;
        });

        return redirect()->route('subjects')->with('success', $subject->name.' added.');
    }

    public function updateSubject(Request $request, Subject $subject)
    {
        abort_unless((int) $subject->user_id === (int) auth()->id(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('subjects')->where('user_id', auth()->id())->ignore($subject->id)],
            'grade_level' => 'nullable|string|max:80',
            'topics' => 'nullable|string|max:4000',
            'objectives' => 'nullable|string|max:4000',
        ]);
        DB::transaction(function () use ($data, $subject) {
            $subject->update(['name' => $data['name'], 'grade_level' => $data['grade_level'] ?? null]);
            $subject->topics()->delete();
            $subject->objectives()->delete();
            $topicNames = collect(preg_split('/\r\n|\r|\n/', $data['topics'] ?? ''))
                ->map(fn ($topic) => trim($topic))->filter()->unique(fn ($topic) => mb_strtolower($topic));
            foreach ($topicNames as $topic) {
                $subject->topics()->create(['name' => $topic]);
            }
            $objectives = collect(preg_split('/\r\n|\r|\n/', $data['objectives'] ?? ''))
                ->map(fn ($objective) => trim($objective))->filter()->unique(fn ($objective) => mb_strtolower($objective));
            foreach ($objectives as $objective) {
                $subject->objectives()->create(['description' => $objective]);
            }
        });

        return redirect()->route('subjects')->with('success', $subject->name.' updated.');
    }

    public function destroySubject(Subject $subject)
    {
        abort_unless((int) $subject->user_id === (int) auth()->id(), 404);
        $subject->delete();

        return redirect()->route('subjects')->with('success', 'Subject deleted. Linked exam records are kept without a subject association.');
    }

    public function blueprints()
    {
        return view('blueprints', ['blueprints' => auth()->user()->blueprints()->with('topics')->latest()->get(), 'subjects' => auth()->user()->subjects()->get()]);
    }

    public function storeBlueprint(Request $request, GeminiService $gemini)
    {
        $data = $request->validate([
            'title' => 'required|string|max:180',
            'subject_id' => 'nullable|integer|exists:subjects,id',
            'topics' => 'required|array|min:1|max:50',
            'topics.*.topic' => 'required|string|max:180',
            'topics.*.learning_objective' => 'nullable|string|max:500',
            'topics.*.question_count' => 'required|integer|min:1|max:100',
            'topics.*.difficulty' => 'required|in:Easy,Moderate,Difficult',
            'topics.*.question_type' => 'required|string|in:Multiple Choice,True or False,Identification,Fill in the Blanks,Matching Type,Enumeration,Short Answer,Essay',
        ]);
        if (! empty($data['subject_id'])) {
            abort_unless(auth()->user()->subjects()->whereKey($data['subject_id'])->exists(), 404);
        }
        $total = collect($data['topics'])->sum('question_count');
        $reviewTopics = collect($data['topics'])->map(fn ($topic) => [
            'topic' => $topic['topic'],
            'question_count' => (int) $topic['question_count'],
            'coverage_percent' => round($topic['question_count'] / $total * 100, 1),
            'difficulty' => $topic['difficulty'],
            'question_type' => $topic['question_type'],
        ])->all();
        $review = $gemini->reviewBlueprint($reviewTopics);
        $blueprint = DB::transaction(function () use ($data, $review) {
            $recommendations = collect($review['recommendations'])->filter(fn ($item) => is_string($item) && trim($item) !== '')->values()->all();
            $blueprint = auth()->user()->blueprints()->create([
                'title' => $data['title'],
                'subject_id' => $data['subject_id'] ?? null,
                'recommendations' => $recommendations,
                'balance_summary' => mb_substr($review['balance_summary'], 0, 3000),
            ]);
            foreach ($data['topics'] as $topic) {
                $blueprint->topics()->create($topic);
            }
            $this->recordHistory('examination_blueprint', $blueprint->id, 'created');

            return $blueprint;
        });

        return redirect()->route('blueprints')->with('success', "Blueprint saved with {$total} questions. Coverage is calculated from each topic's question count.");
    }

    public function destroyBlueprint(ExaminationBlueprint $blueprint)
    {
        $this->owns($blueprint);
        $blueprint->delete();

        return redirect()->route('blueprints')->with('success', 'Blueprint deleted.');
    }

    private function recordHistory(string $type, int $id, string $action): void
    {
        ExaminationHistory::create(['user_id' => auth()->id(), 'item_type' => $type, 'item_id' => $id, 'action' => $action]);
    }

    private function owns($model): void
    {
        abort_unless((int) $model->user_id === (int) auth()->id(), 404);
    }

    private function uploadedQuestionTopicFitContext(UploadedExamination $exam, ExamTextExtractor $extractor): array
    {
        abort_unless(Storage::disk('local')->exists($exam->file_path), 404);
        $sourceFile = new UploadedFile(
            Storage::disk('local')->path($exam->file_path),
            'source.'.$exam->file_type,
            null,
            UPLOAD_ERR_OK,
            true
        );
        $source = $extractor->extract($sourceFile);
        $subject = $exam->subject()->with('topics', 'objectives')->first();

        return [[
            'subject' => $subject?->name,
            'grade_level' => $subject?->grade_level,
            'topics' => $subject?->topics->pluck('name')->all() ?? [],
            'objectives' => $subject?->objectives->pluck('description')->all() ?? [],
            'source_text' => $source['extension'] === 'pdf' ? '' : mb_substr($source['text'], 0, 50000),
        ], $source['pdf']];
    }
}
