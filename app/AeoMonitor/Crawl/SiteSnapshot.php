<?php

namespace App\AeoMonitor\Crawl;

use App\AeoMonitor\Data\FetchedResource;

/**
 * Everything one run fetched, read once and shared by every check: the
 * monitored pages, robots.txt, llms.txt with the status of each link, and
 * the sitemaps. Checks only read it, so they are fast and testable.
 */
final class SiteSnapshot
{
    /**
     * @param array<string, PageDocument> $pages path => page
     * @param array<string, FetchedResource> $llmsLinks link => status
     * @param array<string, array{response: FetchedResource, sitemap: ?Sitemap}> $sitemaps child sitemap url => result
     * @param array<string, string> $facts confirmed company facts
     * @param list<string> $verifiedClaims
     * @param list<string> $forbiddenTexts
     * @param list<string> $sampled paths added from the sitemaps (newest post, a list page)
     */
    public function __construct(
        public readonly string $baseUrl,
        public readonly string $brand,
        public readonly array $pages,
        public readonly FetchedResource $robots,
        public readonly FetchedResource $llms,
        public readonly array $llmsLinks,
        public readonly FetchedResource $sitemapIndex,
        public readonly array $sitemaps,
        public readonly array $facts = [],
        public readonly array $verifiedClaims = [],
        public readonly array $forbiddenTexts = [],
        public readonly array $sampled = [],
    ) {
    }

    public function robotsTxt(): ?RobotsTxt
    {
        return $this->robots->ok() ? new RobotsTxt($this->robots->body) : null;
    }

    public function sitemapIndex(): ?Sitemap
    {
        return $this->sitemapIndex->ok() ? new Sitemap($this->baseUrl . '/sitemap.xml', $this->sitemapIndex->body) : null;
    }

    /** @return array<string, PageDocument> only pages that came back as HTML */
    public function htmlPages(): array
    {
        return array_filter($this->pages, fn (PageDocument $p) => $p->isHtml());
    }

    /** Everything loaded: every page as HTML, robots.txt answered (a 4xx is an answer), every sitemap. */
    public function isComplete(): bool
    {
        if (count($this->htmlPages()) !== count($this->pages) || $this->robots->status === 0 || $this->robots->status >= 500 || !$this->sitemapIndex->ok()) {
            return false;
        }
        foreach ($this->sitemaps as $entry) {
            if (!$entry['response']->ok()) {
                return false;
            }
        }

        return true;
    }

    public function page(string $path): ?PageDocument
    {
        return $this->pages[$path] ?? null;
    }

    public function host(): string
    {
        return strtolower((string) parse_url($this->baseUrl, PHP_URL_HOST));
    }

    /** The site's address for a path, for messages. */
    public function url(string $path): string
    {
        return $this->baseUrl . $path;
    }

    /** Whether a path is a blog post (`/blog/{slug}`, not the listing or search). */
    public static function isBlogPost(string $path): bool
    {
        return (bool) preg_match('#^/blog/(?!search$|page/)[^/]+$#', $path);
    }
}
