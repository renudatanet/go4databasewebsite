<?php

namespace App\AeoMonitor\Models;

use App\AeoMonitor\Data\Severity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A problem across runs. The same fingerprint seen again updates it; not
 * seen in a run, it is resolved; seen again later, it is reopened.
 */
final class Issue extends Model
{
    protected $table = 'aeo_issues';
    protected $guarded = ['id'];
    protected $casts = [
        'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'resolved_at' => 'datetime', 'muted_at' => 'datetime',
        'admin_params' => 'array', 'fix_context' => 'array',
    ];

    public function severityEnum(): Severity
    {
        return Severity::from($this->severity);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function isMuted(): bool
    {
        return $this->muted_at !== null;
    }

    /** Open, not muted, and either critical or seen in enough runs in a row to count. */
    public function scopeCounting(Builder $query, int $confirmAfter): Builder
    {
        return $query->where('status', 'open')->whereNull('muted_at')
            ->where(fn (Builder $q) => $q->where('severity', Severity::Critical->value)->orWhere('streak', '>=', $confirmAfter));
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByRaw("CASE severity WHEN 'critical' THEN 0 WHEN 'warning' THEN 1 ELSE 2 END")->orderByDesc('last_seen_at')->orderBy('id');
    }
}
