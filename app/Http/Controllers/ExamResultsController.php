<?php

namespace App\Http\Controllers;

use App\Models\ExamResultAnalysis;
use App\Models\GeneratedExamination;
use App\Services\ExamResultsAnalyzer;
use Illuminate\Http\Request;

class ExamResultsController extends Controller
{
    public function index(GeneratedExamination $exam)
    {
        $this->owns($exam);
        $exam->load('questions', 'resultAnalyses');

        return view('exam-results', compact('exam'));
    }

    public function preview(Request $request, GeneratedExamination $exam, ExamResultsAnalyzer $analyzer)
    {
        $this->owns($exam);
        $data = $request->validate([
            'results_file' => 'required|file|max:5120|mimes:csv,txt',
        ]);

        return response()->json($analyzer->inspect($data['results_file'], $exam->questions()->get()));
    }

    public function store(Request $request, GeneratedExamination $exam, ExamResultsAnalyzer $analyzer)
    {
        $this->owns($exam);
        $exam->load('questions');
        $data = $request->validate([
            'name' => 'required|string|max:180',
            'assessment_date' => 'nullable|date',
            'results_file' => 'required|file|max:5120|mimes:csv,txt',
        ]);
        $mapping = null;
        if ($request->boolean('manual_mapping')) {
            $mappingData = $request->validate([
                'mapping.layout' => 'required|in:wide,long',
                'mapping.has_header' => 'required|boolean',
                'mapping.student_column' => 'required_if:mapping.layout,long|nullable|integer|min:0',
                'mapping.question_columns' => 'required_if:mapping.layout,wide|array|size:'.$exam->questions->count(),
                'mapping.question_columns.*' => 'required|integer|min:0',
                'mapping.question_column' => 'required_if:mapping.layout,long|integer|min:0',
                'mapping.response_column' => 'required_if:mapping.layout,long|integer|min:0',
                'mapping.question_is_id' => 'nullable|boolean',
            ]);
            $mapping = $mappingData['mapping'];
        }
        $summary = $analyzer->analyze($request->file('results_file'), $exam->questions, $mapping);
        $analysis = $exam->resultAnalyses()->create([
            'user_id' => auth()->id(),
            'name' => $data['name'],
            'assessment_date' => $data['assessment_date'] ?? null,
            'respondent_count' => $summary['respondent_count'],
            'summary' => $summary,
        ]);

        return redirect()->route('exams.results.show', [$exam, $analysis])->with('success', 'Results analyzed. Only aggregate statistics were saved; student codes and individual responses were discarded.');
    }

    public function show(GeneratedExamination $exam, ExamResultAnalysis $analysis)
    {
        $this->owns($exam);
        $analysis = $exam->resultAnalyses()->where('user_id', auth()->id())->findOrFail($analysis->id);

        return view('exam-results-show', compact('exam', 'analysis'));
    }

    private function owns(GeneratedExamination $exam): void
    {
        abort_unless((int) $exam->user_id === (int) auth()->id(), 404);
    }
}
