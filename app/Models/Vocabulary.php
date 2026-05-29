<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Vocabulary extends Model
{
    protected $fillable = ['word', 'phonetic', 'definition', 'part_of_speech', 'example'];
}