<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiAnalysisReport extends Model
{
    protected $fillable = ['uploaded_examination_id', 'total_questions', 'topic_distribution', 'difficulty_distribution', 'objective_coverage', 'missing_topics', 'duplicates', 'issues', 'balance_summary'];

    protected function casts(): array
    {
        return ['topic_distribution' => 'array', 'difficulty_distribution' => 'array', 'objective_coverage' => 'array', 'missing_topics' => 'array', 'duplicates' => 'array', 'issues' => 'array'];
    }

    public function recommendations()
    {
        return $this->hasMany(AiRecommendation::class);
    }

    public function examination()
    {
        return $this->belongsTo(UploadedExamination::class, 'uploaded_examination_id');
    }
}
