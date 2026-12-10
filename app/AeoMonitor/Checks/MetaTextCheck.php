<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\PageDocument;
use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/**
 * The page's title and meta description: present, real (not placeholder
 * text), a useful length, and not the same as another page's. Both are what
 * Google and AI assistants show for the page. These two are the issues the
 * one-click fix can correct, since they live in the database.
 */
final class MetaTextCheck extends BaseCheck
{
    private const LIMITS = [
        'title' => ['min' => 15, 'max' => 65, 'label' => 'title'],
        'description' => ['min' => 50, 'max' => 170, 'label' => 'meta description'],
    ];

    /** @param list<string> $placeholderPatterns */
    public function __construct(private array $placeholderPatterns)
    {
    }

    public function key(): string
    {
        return 'meta-text';
    }

    public function name(): string
    {
        return 'Titles and descriptions';
    }

    public function run(SiteSnapshot $site): iterable
    {
        $seen = ['title' => [], 'description' => []];
        foreach ($site->htmlPages() as $path => $page) {
            foreach (['title', 'description'] as $field) {
                $value = $this->value($page, $field);
                yield from $this->judge($site, $path, $field, $value);
                if ($value !== null && $value !== '') {
                    $seen[$field][mb_strtolower($value)][] = $path;
                }
            }
            if ($page->titleCount() > 1) {
                yield $this->finding(
                    'title-multiple', Severity::Warning,
                    'Page has ' . $page->titleCount() . ' <title> tags',
                    'Search engines read only one; which one is not guaranteed.',
                    'Two titles means the page may show the wrong one in Google and in AI answers.',
                    'Find which template prints the second <title> (usually a page view adding its own on top of partials/og-meta) and remove it.',
                    $path,
                );
            }
        }

        foreach ($seen as $field => $values) {
            foreach ($values as $paths) {
                if (count($paths) < 2) {
                    continue;
                }
                foreach ($paths as $path) {
                    $others = array_values(array_diff($paths, [$path]));
                    yield $this->finding(
                        $field . '-duplicate', $field === 'title' ? Severity::Warning : Severity::Info,
                        'Same ' . self::LIMITS[$field]['label'] . ' as ' . implode(', ', $others),
                        'Shared ' . self::LIMITS[$field]['label'] . ': ' . self::quote($this->value($site->pages[$path], $field)),
                        'When two pages have the same ' . self::LIMITS[$field]['label'] . ', search engines and assistants cannot tell them apart and often show only one.',
                        'Write a ' . self::LIMITS[$field]['label'] . ' for this page that says what is different about it.',
                        $path, fixContext: ['field' => $field], fix: 'meta-text',
                    );
                }
            }
        }
    }

    private function value(PageDocument $page, string $field): ?string
    {
        return $field === 'title' ? $page->title() : $page->meta('description');
    }

    private function judge(SiteSnapshot $site, string $path, string $field, ?string $value): iterable
    {
        $label = self::LIMITS[$field]['label'];
        $fixContext = ['field' => $field];
        if ($value === null || $value === '') {
            yield $this->finding(
                $field . '-missing', $field === 'title' ? Severity::Critical : Severity::Warning,
                'Page has no ' . $label,
                'No ' . ($field === 'title' ? '<title>' : '<meta name="description">') . ' in the page.',
                $field === 'title'
                    ? 'The title is the name of the page in Google, in AI answers and in browser tabs. Without one, a machine-made name is shown.'
                    : 'The description is the summary Google, LinkedIn and AI tools show under the page. Without one they pick any sentence from the page.',
                'Write a ' . $label . ' for this page. Use the one-click fix below, or the page\'s SEO settings in the admin.',
                $path, fix: 'meta-text', fixContext: $fixContext,
            );

            return;
        }
        foreach ($this->placeholderPatterns as $pattern) {
            if (@preg_match($pattern, $value)) {
                yield $this->finding(
                    $field . '-placeholder', Severity::Warning,
                    'The ' . $label . ' is placeholder text',
                    'Current ' . $label . ': ' . self::quote($value),
                    'A placeholder (like "About Us Description" or "Title") tells readers and AI tools nothing, and looks unfinished in search results.',
                    'Replace it with a real ' . $label . ' that says what the page offers.',
                    $path, fix: 'meta-text', fixContext: $fixContext,
                );

                return;
            }
        }
        $length = mb_strlen($value);
        $limits = self::LIMITS[$field];
        if ($length < $limits['min'] || $length > $limits['max']) {
            yield $this->finding(
                $field . '-length', Severity::Info,
                'The ' . $label . ' is ' . ($length < $limits['min'] ? 'very short' : 'long') . ' (' . $length . ' characters)',
                'Current ' . $label . ': ' . self::quote($value) . '. Aim for ' . $limits['min'] . '–' . $limits['max'] . ' characters.',
                $length < $limits['min']
                    ? 'A very short ' . $label . ' wastes the space where search results and assistants explain the page.'
                    : 'Google cuts off long ' . $label . 's, so the end of it is not shown.',
                'Rewrite it to ' . $limits['min'] . '–' . $limits['max'] . ' characters, with the most important words first.',
                $path, fix: 'meta-text', fixContext: $fixContext,
            );
        }
    }
}
