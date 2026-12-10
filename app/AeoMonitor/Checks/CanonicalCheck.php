<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/** Each page names itself as the original (canonical), on this site. */
final class CanonicalCheck extends BaseCheck
{
    public function key(): string
    {
        return 'canonical';
    }

    public function name(): string
    {
        return 'Canonical address';
    }

    public function run(SiteSnapshot $site): iterable
    {
        foreach ($site->htmlPages() as $path => $page) {
            $canonical = $page->canonical();
            if ($canonical === null || $canonical === '') {
                yield $this->finding(
                    'missing', Severity::Warning,
                    'Page does not say which address is the original (no canonical)',
                    'No <link rel="canonical"> in the page.',
                    'Without a canonical, the same page under two addresses (with "?", with a slash) splits its credit, and Google may pick the wrong one to show and cite.',
                    'partials/header.blade.php prints the canonical for every page; check that this page uses the normal layout.',
                    $path,
                );
                continue;
            }
            $host = strtolower((string) parse_url($canonical, PHP_URL_HOST));
            if ($host === '') {
                yield $this->finding(
                    'relative', Severity::Info,
                    'Canonical is not a full address',
                    'Canonical: ' . self::quote($canonical),
                    'Google accepts relative canonicals but full addresses (https://www.…) leave no room for mistakes.',
                    'Print the canonical as a full https address.',
                    $path,
                );
                continue;
            }
            if ($host !== $site->host()) {
                yield $this->finding(
                    'other-host', Severity::Critical,
                    'Canonical points to another website',
                    'Canonical: ' . self::quote($canonical),
                    'This tells Google the real page is on ' . $host . ', so all credit for this page goes there and it will not be shown or cited as ours.',
                    'Fix the canonical in the page\'s SEO settings or template so it points to this page on ' . $site->host() . '.',
                    $path,
                );
                continue;
            }
            $target = rtrim((string) (parse_url($canonical, PHP_URL_PATH) ?: '/'), '/') ?: '/';
            if (strcasecmp($target, rtrim($path, '/') ?: '/') !== 0) {
                yield $this->finding(
                    'other-page', Severity::Warning,
                    'Canonical points to a different page',
                    'This page (' . $path . ') names ' . self::quote($canonical) . ' as the original.',
                    'Google treats this page as a copy of the other one and will normally not show or cite it.',
                    'If this page is its own page, make its canonical point to itself. If it really is a copy, that is fine: mute this issue.',
                    $path,
                );
            }
        }
    }
}
