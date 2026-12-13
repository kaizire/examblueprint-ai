<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiRecommendation extends Model
{
    protected $fillable = ['ai_analysis_report_id', 'recommendation', 'status'];

    public function report()
    {
        return $this->belongsTo(AiAnalysisReport::class, 'ai_analysis_report_id');
    }
}
