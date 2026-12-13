<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExaminationHistory extends Model
{
    protected $table = 'examination_history';

    protected $fillable = ['user_id', 'item_type', 'item_id', 'action'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
