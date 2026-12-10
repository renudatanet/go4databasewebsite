<?php

namespace App\AeoMonitor\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A question asked of the AI assistants on every answers run. */
final class Question extends Model
{
    protected $table = 'aeo_questions';
    protected $guarded = ['id'];
    protected $casts = ['active' => 'boolean'];

    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class, 'question_id');
    }
}
