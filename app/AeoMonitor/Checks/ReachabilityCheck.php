<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/** Every monitored page answers 200, quickly, without a chain of redirects. */
final class ReachabilityCheck extends BaseCheck
{
    public function key(): string
    {
        return 'reachability';
    }

    public function name(): string
    {
        return 'Pages load';
    }

    public function run(SiteSnapshot $site): iterable
    {
        foreach ($site->pages as $path => $page) {
            $r = $page->response;
            if ($r->status === 0 || $r->status >= 400) {
                yield $this->finding(
                    'not-ok', $r->status >= 500 || $r->status === 0 ? Severity::Critical : Severity::Warning,
                    'Page does not load (' . $r->describe() . ')',
                    'Fetching ' . $site->url($path) . ' answered ' . $r->describe() . '.',
                    'AI assistants and search engines can only quote a page they can open. A page that fails is dropped from answers and, after a while, from Google.',
                    $r->status >= 500 || $r->status === 0
                        ? 'Open the page in a browser. If it errors, check storage/logs/laravel.log on the server for the error at that time and fix it (or roll back the last change). If the page was removed on purpose, take it out of the pages list in AEO Monitor > Settings.'
                        : 'If the page moved, add a 301 redirect from the old address and update the links to it. If it was removed on purpose, take it out of the pages list in AEO Monitor > Settings.',
                    $path,
                );
                continue;
            }
            if (count($r->redirects) > 1) {
                yield $this->finding(
                    'redirect-chain', Severity::Info,
                    'Page reaches its address through ' . count($r->redirects) . ' redirects',
                    'Redirects: ' . implode(' → ', $r->redirects),
                    'Each redirect costs crawlers time and some give up after a few. One step is fine; a chain wastes crawl budget.',
                    'Point links and the sitemap straight at the final address, and make the first redirect go directly there.',
                    $path,
                );
            }
            if ($r->seconds > 6 && $r->ok()) {
                yield $this->finding(
                    'slow', Severity::Info,
                    'Page took ' . number_format($r->seconds, 1) . ' s to answer',
                    'Measured from the server running the check, with the other pages fetched alongside it.',
                    'Slow pages are fetched less often, and AI tools that fetch pages live (ChatGPT, Perplexity) may give up and cite someone else.',
                    'Check the page for slow database queries or large uncached work. If it is slow only once, ignore it; it will clear on the next run.',
                    $path,
                );
            }
        }
    }
}
