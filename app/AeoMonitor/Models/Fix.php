<?php

namespace App\AeoMonitor\Models;

use Illuminate\Database\Eloquent\Model;

/** A database text changed by a one-click fix: the old value is kept for undo. */
final class Fix extends Model
{
    protected $table = 'aeo_fixes';
    protected $guarded = ['id'];
    protected $casts = ['applied_at' => 'datetime', 'undone_at' => 'datetime'];

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }
}
