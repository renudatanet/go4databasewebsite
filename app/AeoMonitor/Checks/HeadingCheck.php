<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/** Exactly one H1 per page, saying what the page is about. */
final class HeadingCheck extends BaseCheck
{
    public function key(): string
    {
        return 'headings';
    }

    public function name(): string
    {
        return 'Main heading (H1)';
    }

    public function run(SiteSnapshot $site): iterable
    {
        foreach ($site->htmlPages() as $path => $page) {
            $h1s = $page->h1s();
            if ($h1s === []) {
                yield $this->finding(
                    'h1-missing', Severity::Warning,
                    'Page has no main heading (H1)',
                    'No <h1> in the page.',
                    'The H1 is the strongest signal of what a page is about, for search engines and for the assistants that summarise it.',
                    'Give the page one visible H1 with its topic. For custom pages, switch the breadcrumb on (it prints the H1) or start the content with Heading 1.',
                    $path,
                );
            } elseif (count($h1s) > 1) {
                yield $this->finding(
                    'h1-multiple', Severity::Warning,
                    'Page has ' . count($h1s) . ' main headings (H1)',
                    'H1s: ' . implode(' | ', array_map(fn ($h) => self::quote($h, 70), $h1s)),
                    'Several H1s blur what the page is about. One clear H1 tells machines the topic; the rest should be H2/H3.',
                    'Keep the page title as the only H1 and change the others to Heading 2 in the editor (or in the Blade view for built pages).',
                    $path,
                );
            } elseif (trim($h1s[0]) === '') {
                yield $this->finding(
                    'h1-empty', Severity::Warning,
                    'The main heading (H1) is empty',
                    'The page has one <h1> but it has no text.',
                    'An empty H1 gives search engines and assistants no topic for the page.',
                    'Fill the heading: for pages, set the page title; for built pages, check the H1 in the Blade view.',
                    $path,
                );
            }
        }
    }
}
