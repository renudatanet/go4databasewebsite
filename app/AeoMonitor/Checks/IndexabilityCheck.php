<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/** No monitored page tells search engines to leave it out (noindex) or not to quote it (nosnippet). */
final class IndexabilityCheck extends BaseCheck
{
    public function key(): string
    {
        return 'indexability';
    }

    public function name(): string
    {
        return 'Allowed in search and AI answers';
    }

    public function run(SiteSnapshot $site): iterable
    {
        foreach ($site->htmlPages() as $path => $page) {
            if ($page->isNoindex()) {
                yield $this->finding(
                    'noindex', Severity::Critical,
                    'Page tells search engines not to index it',
                    'Robots instruction found: ' . self::quote($page->robots()),
                    'A "noindex" page is removed from Google, and so from Google\'s AI Overviews and from the assistants that search Google or Bing. One stray tag can hide a key page.',
                    'Find where the robots meta tag or X-Robots-Tag header is added for this page (page SEO settings, partials/header.blade.php, or the server config) and remove "noindex". The header adds it on purpose only to addresses with a "?" query.',
                    $path,
                );
            } elseif (preg_match('/\b(nosnippet|max-snippet:\s*0)\b/', $page->robots())) {
                yield $this->finding(
                    'nosnippet', Severity::Warning,
                    'Page forbids quoting it (nosnippet)',
                    'Robots instruction found: ' . self::quote($page->robots()),
                    'Google only uses pages that may be shown with a snippet in AI Overviews and AI Mode. "nosnippet" keeps the page out of those answers.',
                    'Remove "nosnippet" / "max-snippet:0" from the robots tag of this page.',
                    $path,
                );
            }
        }
    }
}
