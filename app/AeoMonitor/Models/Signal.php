<?php

namespace App\AeoMonitor\Models;

use Illuminate\Database\Eloquent\Model;

/** One number for one day: crawler hits per bot, AI-referred visits, search clicks. */
final class Signal extends Model
{
    protected $table = 'aeo_signals';
    protected $guarded = ['id'];
    // "day" stays a Y-m-d string: a date cast would store a time too, which breaks the unique day key on SQLite.
    protected $casts = ['value' => 'integer'];
}
