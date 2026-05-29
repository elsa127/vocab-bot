<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuizQuestion extends Model
{
    protected $fillable = ['quiz_session_id', 'vocabulary_id', 'options', 'answer_index', 'is_correct'];

    protected $casts = [
        'options' => 'array',
    ];

    public function vocabulary()
    {
        return $this->belongsTo(Vocabulary::class);
    }
}