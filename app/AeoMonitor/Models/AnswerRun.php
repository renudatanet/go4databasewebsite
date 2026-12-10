<?php

namespace App\AeoMonitor\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One round of asking every active question to every active assistant. */
final class AnswerRun extends Model
{
    protected $table = 'aeo_answer_runs';
    protected $guarded = ['id'];
    protected $casts = ['started_at' => 'datetime', 'finished_at' => 'datetime', 'cost_usd' => 'float'];

    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class, 'run_id');
    }
}
