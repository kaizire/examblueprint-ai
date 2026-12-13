<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExaminationBlueprint extends Model
{
    protected $fillable = ['user_id', 'subject_id', 'title', 'recommendations', 'balance_summary'];

    protected function casts(): array
    {
        return ['recommendations' => 'array'];
    }

    public function topics()
    {
        return $this->hasMany(BlueprintTopic::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
