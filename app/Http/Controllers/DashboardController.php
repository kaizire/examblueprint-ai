<?php

namespace App\Http\Controllers;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $user = auth()->user();
        $recent = $user->uploadedExaminations()->with('report')->latest()->take(5)->get();
        $generatedRecent = $user->generatedExaminations()->latest()->take(5)->get();
        $totalQuestions = $user->generatedExaminations()->withCount('questions')->get()->sum('questions_count');
        $coverage = [];
        foreach ($recent as $exam) {
            foreach ($exam->report?->topic_distribution ?? [] as $topic => $percentage) {
                if (is_numeric($percentage)) {
                    $coverage[$topic][] = (float) $percentage;
                }
            }
        }
        $topicCoverage = collect($coverage)->map(fn ($values) => round(array_sum($values) / count($values), 1))->all();

        return view('dashboard', [
            'analysisCount' => $user->uploadedExaminations()->count(),
            'generatedCount' => $user->generatedExaminations()->count(),
            'subjectCount' => $user->subjects()->count(),
            'questionCount' => $totalQuestions,
            'recent' => $recent,
            'generatedRecent' => $generatedRecent,
            'topicCoverage' => $topicCoverage,
        ]);
    }
}
