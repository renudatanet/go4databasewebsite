<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\PageDocument;
use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/**
 * Structured data (JSON-LD and microdata) on each page: it parses, each page
 * has some, and each key page has the types that describe it.
 */
final class StructuredDataCheck extends BaseCheck
{
    /** @param array<string, list<list<string>>> $expected path (or "blog-post") => rows of acceptable types */
    public function __construct(private array $expected)
    {
    }

    public function key(): string
    {
        return 'structured-data';
    }

    public function name(): string
    {
        return 'Structured data';
    }

    public function run(SiteSnapshot $site): iterable
    {
        foreach ($site->htmlPages() as $path => $page) {
            $invalid = array_values(array_filter($page->jsonLdBlocks(), fn ($b) => $b['data'] === null));
            foreach ($invalid as $i => $block) {
                yield $this->finding(
                    'invalid-' . ($i + 1), Severity::Critical, // by position: a block with a date or nonce in it must stay one issue
                    'Structured data block is broken (not valid JSON)',
                    'Block starts: ' . self::quote($block['raw'], 140),
                    'A broken block is ignored completely by Google and AI tools, so whatever it says about the page or the company is lost.',
                    'Paste the page address into validator.schema.org to see the error. If the block comes from an admin "Schema" field, fix it there; if from a Blade view, fix the view (build it as a PHP array with json_encode so it is always valid).',
                    $path,
                );
            }

            $types = $page->schemaTypes();
            if ($types === []) {
                yield $this->finding(
                    'none', Severity::Warning,
                    'Page has no structured data',
                    'No JSON-LD or microdata found.',
                    'Structured data is how machines read who you are and what a page is (a price list, an article, an FAQ) without guessing. Pages with it are easier to quote correctly.',
                    'App\\Seo\\PageSchema adds a graph to pages that have none, by route name; add this page\'s route to its PAGES map, or fill the page\'s "Schema" field in the admin.',
                    $path,
                );
                continue;
            }

            foreach ($this->expectedFor($path, $page) as $row) {
                if (array_intersect($row, $types) !== []) {
                    continue;
                }
                $isFaq = $row === ['FAQPage'];
                yield $this->finding(
                    'expected-' . strtolower(implode('-', $row)), $isFaq ? Severity::Info : Severity::Warning,
                    'Page has no ' . implode(' / ', $row) . ' markup',
                    'Found: ' . implode(', ', $types) . '.',
                    $isFaq
                        ? 'Google stopped showing FAQ rich results in May 2026, but FAQ markup still hands AI assistants ready-made questions and answers to quote.'
                        : 'This type is what tells machines what this page is (' . implode(' / ', $row) . '). Without it, assistants have to guess from the text.',
                    'Add it in App\\Seo\\PageSchema (or og-meta for blog posts), built from the data the page already shows.',
                    $path,
                );
            }

            $faqJson = $page->nodesOfType('FAQPage') !== [];
            if ($faqJson && in_array('FAQPage', $page->microdataTypes(), true)) {
                yield $this->finding(
                    'faq-twice', Severity::Warning,
                    'FAQ is marked up twice (JSON-LD and microdata)',
                    'Both a JSON-LD FAQPage and an itemtype FAQPage are on the page.',
                    'Duplicate FAQ markup can be read as spammy and the two copies may disagree.',
                    'Keep one: on /faq the microdata on .fq-main is the intended one, so remove the JSON-LD block.',
                    $path,
                );
            }

            foreach ($page->nodesOfType('Article', 'BlogPosting', 'NewsArticle') as $article) {
                $missing = array_values(array_filter(['headline', 'datePublished', 'dateModified', 'author', 'image'], fn ($k) => empty($article[$k])));
                if ($missing !== []) {
                    yield $this->finding(
                        'article-fields', Severity::Info,
                        'Article markup is missing ' . implode(', ', $missing),
                        'The article node has no ' . implode(', ', $missing) . '.',
                        'Dates and the author show freshness and expertise, which AI tools weigh when choosing whom to cite.',
                        'Add them in partials/og-meta.blade.php, where the post JSON-LD is built.',
                        $path,
                    );
                }
                break;
            }
        }
    }

    /** @return list<list<string>> */
    private function expectedFor(string $path, PageDocument $page): array
    {
        if (isset($this->expected[$path])) {
            return $this->expected[$path];
        }
        // A category listing at /blog/{slug} says CollectionPage; only posts are held to the article rules.
        $isPost = SiteSnapshot::isBlogPost($path) && !in_array('CollectionPage', $page->schemaTypes(), true);

        return $isPost ? ($this->expected['blog-post'] ?? []) : [];
    }
}
