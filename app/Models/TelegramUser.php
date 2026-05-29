<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramUser extends Model
{
    protected $fillable = ['chat_id', 'username', 'first_name', 'state', 'score'];

    public function dailyVocabs()
    {
        return $this->hasMany(DailyVocab::class);
    }

    public function quizSessions()
    {
        return $this->hasMany(QuizSession::class);
    }
}