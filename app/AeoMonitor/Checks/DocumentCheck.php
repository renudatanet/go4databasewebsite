<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/** The page starts with its doctype and says which language it is in. */
final class DocumentCheck extends BaseCheck
{
    public function key(): string
    {
        return 'document';
    }

    public function name(): string
    {
        return 'Page structure';
    }

    public function run(SiteSnapshot $site): iterable
    {
        foreach ($site->htmlPages() as $path => $page) {
            $before = $page->textBeforeDoctype();
            if (!$page->hasDoctype()) {
                yield $this->finding(
                    'no-doctype', Severity::Warning,
                    'Page has no <!DOCTYPE html>',
                    'The page starts with: ' . self::quote(substr($page->html(), 0, 120)),
                    'Without a doctype browsers fall back to an old "quirks" mode, and parsers may read the start of the page wrongly.',
                    'Make sure the page uses the site\'s normal layout (frontend-master / frontend-page-master), which prints <!DOCTYPE html> first.',
                    $path,
                );
            } elseif ($before !== null && $before !== '') {
                yield $this->finding(
                    'text-before-doctype', Severity::Warning,
                    'Text is printed before the page starts',
                    'Before <!DOCTYPE html>: ' . self::quote($before),
                    'Anything before the doctype becomes the first thing crawlers read, and it switches browsers to "quirks" mode. This happened on 9 Dec with a broken Blade comment ("{--" instead of "{{--").',
                    'Look at the top of this page\'s Blade view for a broken comment ("{--"), a stray <style> or text outside a @section, and remove or fix it.',
                    $path,
                );
            }
            if ($page->lang() === '') {
                yield $this->finding(
                    'no-lang', Severity::Info,
                    'Page does not say which language it is in',
                    '<html> has no lang attribute.',
                    'The language tells search engines and assistants which readers the page is for.',
                    'The site layout prints <html lang="…"> from the language settings; check that this page uses that layout.',
                    $path,
                );
            }
        }
    }
}
