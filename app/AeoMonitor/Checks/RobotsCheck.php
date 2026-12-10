<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/**
 * robots.txt lets AI crawlers in. Search bots decide whether the site can be
 * found and cited at all; training bots only feed future models.
 */
final class RobotsCheck extends BaseCheck
{
    /** @param array{search: list<string>, training: list<string>} $bots */
    public function __construct(private array $bots)
    {
    }

    public function key(): string
    {
        return 'robots';
    }

    public function name(): string
    {
        return 'AI crawler access';
    }

    public function run(SiteSnapshot $site): iterable
    {
        $robots = $site->robotsTxt();
        if ($robots === null) {
            $status = $site->robots->status;
            if ($status === 0 || $status >= 500) {
                yield $this->finding(
                    'unreachable', Severity::Critical,
                    'robots.txt does not load (' . $site->robots->describe() . ')',
                    'Fetching ' . $site->url('/robots.txt') . ' answered ' . $site->robots->describe() . '.',
                    'When robots.txt errors or does not answer, Google and other crawlers stop crawling the site for safety until it works again (RFC 9309).',
                    'robots.txt is a file in public_html on the server; check it exists and is readable, and that the server is not overloaded.',
                );
            } elseif ($status !== 404) {
                yield $this->finding(
                    'refused', Severity::Info,
                    'robots.txt answers ' . $status . ' instead of the file',
                    'Fetching ' . $site->url('/robots.txt') . ' answered ' . $status . '.',
                    'Crawlers treat a 4xx robots.txt as "no rules" and crawl everything, so your blocks and the Sitemap line are ignored.',
                    'Make sure public_html/robots.txt exists and is readable by the web server (no 403 rule for it).',
                );
            }

            return;
        }

        $keyPaths = array_values(array_filter(array_keys($site->pages), fn ($p) => !SiteSnapshot::isBlogPost($p)));
        foreach (['search' => Severity::Critical, 'training' => Severity::Info] as $kind => $severity) {
            foreach ($this->bots[$kind] ?? [] as $bot) {
                $blocked = array_values(array_filter(array_merge(['/'], $keyPaths), fn ($p) => !$robots->allows($bot, $p)));
                if ($blocked === []) {
                    continue;
                }
                yield $this->finding(
                    'blocked-' . strtolower($bot), $severity,
                    $bot . ' is blocked by robots.txt',
                    'Blocked: ' . implode(', ', array_slice($blocked, 0, 8)) . (count($blocked) > 8 ? '…' : ''),
                    $kind === 'search'
                        ? $bot . ' is how its assistant finds and cites pages. While it is blocked, the site cannot appear in that assistant\'s answers.'
                        : $bot . ' collects pages to train future AI models. Blocking it does not stop citations today, but future models will know less about ' . $site->brand . '.',
                    'Edit robots.txt in public_html: remove the "Disallow" that applies to ' . $bot . ' (or to "*"), unless blocking it is a deliberate decision, in which case mute this issue.',
                );
            }
        }

        if ($robots->sitemaps() === []) {
            yield $this->finding(
                'no-sitemap-line', Severity::Info,
                'robots.txt does not point to the sitemap',
                'No "Sitemap:" line in robots.txt.',
                'Crawlers that do not know the sitemap address find new pages more slowly.',
                'Add "Sitemap: ' . $site->url('/sitemap.xml') . '" at the end of robots.txt.',
            );
        }
    }
}
