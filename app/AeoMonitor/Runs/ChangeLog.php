<?php

namespace App\AeoMonitor\Runs;

use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Models\Change;
use App\AeoMonitor\Models\PageState;
use App\AeoMonitor\Models\Run;
use Carbon\CarbonImmutable;

/**
 * Notices what changed since the last run, field by field, for every page
 * and for robots.txt and llms.txt: a title edited on the live server, a
 * canonical changed, structured data added or lost. The first run only
 * records the starting point.
 */
final class ChangeLog
{
    /** @param list<string> $fields signature fields to compare */
    public function __construct(private array $fields)
    {
    }

    public function record(Run $run, SiteSnapshot $site, CarbonImmutable $now): int
    {
        $changes = 0;
        $states = [];
        foreach ($site->htmlPages() as $path => $page) {
            $states[$path] = $page->signature();
        }
        foreach (['/robots.txt' => $site->robots, '/llms.txt' => $site->llms] as $path => $file) {
            if ($file->ok()) {
                $states[$path] = ['content' => hash('sha256', $file->body)];
            }
        }

        foreach ($states as $path => $signature) {
            $hash = hash('sha256', json_encode($signature));
            $state = PageState::where('path', $path)->first();
            if ($state === null) {
                PageState::create(['path' => $path, 'signature' => $signature, 'hash' => $hash, 'checked_at' => $now]);
                continue;
            }
            if ($state->hash !== $hash) {
                $old = (array) $state->signature;
                foreach ($signature as $field => $value) {
                    if ($field !== 'content' && !in_array($field, $this->fields, true)) {
                        continue;
                    }
                    $before = (string) ($old[$field] ?? '');
                    if ($before === (string) $value) {
                        continue;
                    }
                    Change::create([
                        'run_id' => $run->id, 'path' => $path, 'field' => $field === 'content' ? 'file' : $field,
                        'old_value' => $field === 'content' ? 'previous version' : mb_substr($before, 0, 2000),
                        'new_value' => $field === 'content' ? 'new version' : mb_substr((string) $value, 0, 2000),
                        'created_at' => $now,
                    ]);
                    $changes++;
                }
            }
            $state->update(['signature' => $signature, 'hash' => $hash, 'checked_at' => $now]);
        }

        return $changes;
    }
}
