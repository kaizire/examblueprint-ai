<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UploadedExamination extends Model
{
    protected $fillable = ['user_id', 'subject_id', 'title', 'file_path', 'file_type', 'status'];

    public function questions()
    {
        return $this->hasMany(ExaminationQuestion::class);
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function report()
    {
        return $this->hasOne(AiAnalysisReport::class);
    }
}
