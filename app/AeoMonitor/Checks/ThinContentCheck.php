<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/** Key pages have enough text to explain something worth quoting. */
final class ThinContentCheck extends BaseCheck
{
    /** @param array<string, int> $minimums path => minimum words, plus "default" */
    public function __construct(private array $minimums)
    {
    }

    public function key(): string
    {
        return 'content';
    }

    public function name(): string
    {
        return 'Enough to quote';
    }

    public function run(SiteSnapshot $site): iterable
    {
        foreach ($site->htmlPages() as $path => $page) {
            $min = $this->minimums[$path] ?? (int) ($this->minimums['default'] ?? 0);
            $words = $page->wordCount();
            if ($min <= 0 || $words >= $min) {
                continue;
            }
            $own = isset($this->minimums[$path]);
            yield $this->finding(
                'thin', $own ? Severity::Warning : Severity::Info,
                'Page has little text (' . $words . ' words)',
                'Visible text, menus and footer included: ' . $words . ' words; aim for at least ' . $min . '.',
                $path === '/about'
                    ? 'Assistants describe a company mostly from its About page: who you are, what you offer, who you serve, since when, where. A thin About page leaves them to guess from other sites.'
                    : 'Assistants quote pages that explain things in plain sentences. A page with almost no text gives them nothing to cite.',
                'Add clear, factual paragraphs answering the questions a buyer asks about this topic. Short direct answers near the top are the easiest to quote.',
                $path,
            );
        }
    }
}
