<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BlueprintTopic extends Model
{
    protected $fillable = ['examination_blueprint_id', 'topic', 'learning_objective', 'question_count', 'difficulty', 'question_type'];
}
