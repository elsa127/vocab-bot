<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuizSession extends Model
{
    protected $fillable = ['telegram_user_id', 'current_question_index', 'score', 'is_active', 'quiz_date'];

    public function questions()
    {
        return $this->hasMany(QuizQuestion::class);
    }
}