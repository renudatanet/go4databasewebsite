<?php

namespace App\AeoMonitor\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one assistant answered to one question, and how it was judged. */
final class Answer extends Model
{
    protected $table = 'aeo_answers';
    protected $guarded = ['id'];
    protected $casts = [
        'citations' => 'array', 'competitors' => 'array', 'mentioned' => 'boolean', 'linked' => 'boolean',
        'score' => 'float', 'cost_usd' => 'float',
    ];

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class, 'question_id');
    }
}
