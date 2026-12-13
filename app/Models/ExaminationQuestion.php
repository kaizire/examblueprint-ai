<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExaminationQuestion extends Model
{
    protected $fillable = ['uploaded_examination_id', 'question_text', 'topic', 'learning_objective', 'difficulty', 'question_type', 'issues'];

    protected function casts(): array
    {
        return ['issues' => 'array'];
    }
}
