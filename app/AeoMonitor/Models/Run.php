<?php

namespace App\AeoMonitor\Models;

use Illuminate\Database\Eloquent\Model;

/** One check run: when, why (schedule, manual, deploy), the score and the counts. */
final class Run extends Model
{
    protected $table = 'aeo_runs';
    protected $guarded = ['id'];
    protected $casts = ['started_at' => 'datetime', 'finished_at' => 'datetime'];
}
