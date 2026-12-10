<?php

namespace App\AeoMonitor\Runs;

use App\AeoMonitor\Data\Finding;
use App\AeoMonitor\Fixes\PageSources;
use App\AeoMonitor\Models\Issue;
use App\AeoMonitor\Models\Run;
use Carbon\CarbonImmutable;

/**
 * Turns one run's findings into issue history: new problems are opened,
 * known ones updated (their streak grows), problems not seen this run are
 * resolved, and resolved ones that come back are reopened.
 */
final class IssueBook
{
    public function __construct(private PageSources $sources)
    {
    }

    /**
     * @param list<Finding> $findings
     * @param list<string> $checkedKeys checks that ran to the end; issues of a check that failed are left as they were
     * @param list<string> $readPages pages that loaded this run; issues of a page that did not load are left as they were
     * @param list<string> $requestedPages every page asked for this run; issues of pages no longer checked are closed
     * @param bool $complete whether everything loaded (pages, robots.txt, sitemaps); site-wide issues are only closed then,
     *                       since one page timing out must not make a problem found on it look fixed
     * @return array{new: int, resolved: int}
     */
    public function record(Run $run, array $findings, array $checkedKeys, array $readPages, CarbonImmutable $now, array $requestedPages = [], bool $complete = true): array
    {
        $new = 0;
        $seen = [];
        foreach ($findings as $finding) {
            $finding = $this->withSource($finding);
            $print = $finding->fingerprint();
            if (isset($seen[$print])) {
                continue;
            }
            $seen[$print] = true;

            $values = [
                'check_key' => $finding->check,
                'subject' => mb_substr($finding->subject, 0, 120),
                'severity' => $finding->severity->value,
                'page' => $finding->page,
                'title' => mb_substr($finding->title, 0, 255),
                'details' => $finding->details,
                'why' => $finding->why,
                'how' => $finding->how,
                'admin_route' => $finding->adminRoute,
                'admin_params' => $finding->adminParams ?: null,
                'fix_key' => $finding->fix,
                'fix_context' => $finding->fixContext ?: null,
                'last_seen_at' => $now,
                'last_run_id' => $run->id,
            ];

            $issue = Issue::where('fingerprint', $print)->first();
            if ($issue === null) {
                Issue::create($values + [
                    'fingerprint' => $print, 'status' => 'open', 'streak' => 1,
                    'first_seen_at' => $now, 'first_run_id' => $run->id,
                ]);
                $new++;
            } elseif ($issue->isOpen()) {
                $issue->update($values + ['streak' => $issue->streak + 1]);
            } else {
                $issue->update($values + ['status' => 'open', 'streak' => 1, 'resolved_at' => null, 'reopened' => $issue->reopened + 1]);
                $new++;
            }
        }

        $requested = array_flip($requestedPages ?: $readPages);
        $read = array_flip($readPages);
        $ids = Issue::where('status', 'open')
            ->whereIn('check_key', $checkedKeys)
            ->where(fn ($q) => $q->whereNull('last_run_id')->orWhere('last_run_id', '!=', $run->id))
            ->get(['id', 'page', 'check_key'])
            ->filter(fn (Issue $i) => match (true) {
                $i->page === null => $complete,
                $i->check_key === 'reachability', isset($read[$i->page]) => true,
                default => !isset($requested[$i->page]), // no longer checked (old blog sample, removed from Settings)
            })
            ->pluck('id');
        foreach ($ids->chunk(500) as $chunk) {
            Issue::whereIn('id', $chunk)->update(['status' => 'resolved', 'resolved_at' => $now, 'streak' => 0]);
        }
        $resolved = $ids->count();

        return ['new' => $new, 'resolved' => $resolved];
    }

    /** Points page findings at the admin screen (and fix) for that page, when the check did not. */
    private function withSource(Finding $finding): Finding
    {
        if ($finding->page === null || $finding->adminRoute !== null) {
            return $finding;
        }
        $source = $this->sources->locate($finding->page);
        if ($source === null) {
            return $finding->fix !== null ? new Finding(
                $finding->check, $finding->subject, $finding->severity, $finding->title, $finding->details, $finding->why, $finding->how,
                $finding->page, null, null, [], [],
            ) : $finding;
        }
        $field = $finding->fixContext['field'] ?? null;
        $fixable = $finding->fix !== null && is_string($field) && $source->target($field) !== null;

        return new Finding(
            $finding->check, $finding->subject, $finding->severity, $finding->title, $finding->details, $finding->why, $finding->how,
            $finding->page, $source->adminRoute, $fixable ? $finding->fix : null, $fixable ? $finding->fixContext : [], $source->adminParams,
        );
    }
}
