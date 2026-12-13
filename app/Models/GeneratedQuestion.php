<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GeneratedQuestion extends Model
{
    protected $fillable = ['generated_examination_id', 'question_text', 'choices', 'correct_answer', 'explanation', 'topic', 'learning_objective', 'difficulty', 'question_type', 'source_basis', 'position'];

    protected function casts(): array
    {
        return ['choices' => 'array'];
    }
}
