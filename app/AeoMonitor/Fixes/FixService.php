<?php

namespace App\AeoMonitor\Fixes;

use App\AeoMonitor\Fixes\Targets\RecordTarget;
use App\AeoMonitor\Fixes\Targets\StaticOptionTarget;
use App\AeoMonitor\Models\Fix;
use App\AeoMonitor\Models\Issue;
use Illuminate\Support\Facades\DB;

/**
 * One-click fixes for database texts only (meta titles and descriptions).
 * Each fix is shown before it is applied, refuses to run if the value
 * changed since it was shown, keeps the old value, and can be undone while
 * nobody has changed the field since. Code files are never touched.
 */
final class FixService
{
    private const MAX = ['title' => 120, 'description' => 320];

    public function __construct(private PageSources $sources)
    {
    }

    /** The field a fix for this issue would change, or null when the issue has no safe fix. */
    public function targetFor(Issue $issue): ?FixTarget
    {
        if ($issue->fix_key !== 'meta-text' || $issue->page === null) {
            return null;
        }
        $field = $issue->fix_context['field'] ?? null;

        return is_string($field) ? $this->sources->locate($issue->page)?->target($field) : null;
    }

    public function apply(Issue $issue, string $value, string $shownCurrent, ?int $adminId): Fix
    {
        $target = $this->targetFor($issue) ?? throw new FixException('This problem has no one-click fix. Use the link to the admin screen instead.');
        $field = (string) $issue->fix_context['field'];
        $value = trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? '');
        if ($value === '') {
            throw new FixException('The new text is empty.');
        }
        if (mb_strlen($value) > self::MAX[$field]) {
            throw new FixException('Keep the ' . ($field === 'title' ? 'title' : 'description') . ' under ' . self::MAX[$field] . ' characters.');
        }

        return DB::transaction(function () use ($issue, $target, $value, $shownCurrent, $adminId) {
            $current = $target->read();
            if (trim((string) $current) !== trim($shownCurrent)) {
                throw new FixException('This text was changed by someone else since you opened it. Reload the page to see the current value.');
            }
            if (trim((string) $current) === $value) {
                throw new FixException('The new text is the same as the current one.');
            }
            $fix = Fix::create([
                'issue_id' => $issue->id,
                'target_type' => $target->type(),
                'target_key' => $target->key(),
                'target_column' => $target->column(),
                'label' => $target->label(),
                'old_value' => $current,
                'new_value' => $value,
                'applied_by' => $adminId,
                'applied_at' => now(),
            ]);
            $target->write($value);

            return $fix;
        });
    }

    public function undo(Fix $fix, ?int $adminId): void
    {
        if ($fix->isUndone()) {
            throw new FixException('This fix was already undone.');
        }
        $target = $this->rebuild($fix);
        DB::transaction(function () use ($fix, $target, $adminId) {
            if (trim((string) $target->read()) !== trim((string) $fix->new_value)) {
                throw new FixException('The text was changed again after this fix, so undoing it would overwrite newer work. Change it by hand if needed.');
            }
            $target->write($fix->old_value); // NULL stays NULL: an exact restore
            $fix->update(['undone_at' => now(), 'undone_by' => $adminId]);
        });
    }

    private function rebuild(Fix $fix): FixTarget
    {
        return match ($fix->target_type) {
            'option' => new StaticOptionTarget($fix->target_key, $fix->label),
            'record' => RecordTarget::fromKey($fix->target_key, $fix->target_column, $fix->label),
            default => throw new FixException('Unknown fix target.'),
        };
    }
}
