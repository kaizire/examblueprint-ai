<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GeneratedExamination extends Model
{
    protected $fillable = ['user_id', 'subject_id', 'title', 'subject_name', 'grade_level', 'instructions', 'time_limit', 'status', 'source_context'];

    protected function casts(): array
    {
        return ['source_context' => 'array'];
    }

    public function questions()
    {
        return $this->hasMany(GeneratedQuestion::class)->orderBy('position');
    }

    public function resultAnalyses()
    {
        return $this->hasMany(ExamResultAnalysis::class)->latest();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
