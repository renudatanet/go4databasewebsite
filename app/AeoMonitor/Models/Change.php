<?php

namespace App\AeoMonitor\Models;

use Illuminate\Database\Eloquent\Model;

/** One field of one page that changed between two runs (title, canonical, schema…). */
final class Change extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'aeo_changes';
    protected $guarded = ['id'];
    protected $casts = ['created_at' => 'datetime'];
}
