<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExamResultAnalysis extends Model
{
    protected $fillable = ['generated_examination_id', 'user_id', 'name', 'assessment_date', 'respondent_count', 'summary'];

    protected function casts(): array
    {
        return [
            'assessment_date' => 'date',
            'summary' => 'array',
        ];
    }

    public function examination()
    {
        return $this->belongsTo(GeneratedExamination::class, 'generated_examination_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
