<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyVocab extends Model
{
    protected $fillable = ['telegram_user_id', 'vocabulary_id', 'sent_date'];

    public function vocabulary()
    {
        return $this->belongsTo(Vocabulary::class);
    }
}