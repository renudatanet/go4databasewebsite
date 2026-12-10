<?php

namespace App\AeoMonitor\Models;

use Illuminate\Database\Eloquent\Model;

/** The last seen SEO head of one page, to notice what changed. */
final class PageState extends Model
{
    protected $table = 'aeo_page_states';
    protected $guarded = ['id'];
    protected $casts = ['signature' => 'array', 'checked_at' => 'datetime'];
}
