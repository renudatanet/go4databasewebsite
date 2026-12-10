<?php

namespace App\AeoMonitor\Crawl;

use App\AeoMonitor\Contracts\PageFetcher;
use App\AeoMonitor\Data\FetchedResource;
use App\AeoMonitor\Support\MonitorSettings;

/**
 * Fetches what one run needs, in three rounds: the pages and the site files,
 * then the child sitemaps (which also give the newest post and a list page
 * to check), then every link in llms.txt.
 */
final class SnapshotBuilder
{
    private const MAX_LLMS_LINKS = 400;
    /** Paths are stored in 255-character columns; longer ones are not checked. */
    private const MAX_PATH = 250;

    public function __construct(private PageFetcher $fetcher, private MonitorSettings $settings)
    {
    }

    public function build(): SiteSnapshot
    {
        $base = $this->settings->baseUrl();
        $paths = array_values(array_filter($this->settings->pages(), fn ($p) => strlen($p) <= self::MAX_PATH));

        $files = ['/robots.txt', '/llms.txt', '/sitemap.xml'];
        $first = $this->fetcher->fetchAll(array_map(fn ($p) => $base . $p, array_merge($files, $paths)));
        $get = fn (string $path) => $first[$base . $path] ?? FetchedResource::failed($base . $path, 'not fetched');

        // Child sitemaps, and two sample pages from them.
        $sitemaps = [];
        $index = $get('/sitemap.xml');
        $parsedIndex = $index->ok() ? new Sitemap($base . '/sitemap.xml', $index->body) : null;
        if ($parsedIndex !== null && $parsedIndex->isIndex) {
            // Only this site's own sitemaps: an index pointing elsewhere is reported, never fetched.
            $host = strtolower((string) parse_url($base, PHP_URL_HOST));
            $children = $this->fetcher->fetchAll(array_values(array_filter($parsedIndex->locations(), fn ($u) => strtolower((string) parse_url($u, PHP_URL_HOST)) === $host)));
            foreach ($children as $url => $response) {
                $sitemaps[$url] = ['response' => $response, 'sitemap' => $response->ok() ? new Sitemap($url, $response->body) : null];
            }
        }
        $sampled = array_values(array_diff($this->samples($sitemaps, $base), $paths));
        $pagesFetched = $first;
        if ($sampled !== []) {
            $pagesFetched += $this->fetcher->fetchAll(array_map(fn ($p) => $base . $p, $sampled));
        }

        $pages = [];
        foreach (array_merge($paths, $sampled) as $path) {
            $pages[$path] = new PageDocument($path, $pagesFetched[$base . $path] ?? FetchedResource::failed($base . $path, 'not fetched'));
        }

        $llms = $get('/llms.txt');
        $links = $llms->ok() ? array_slice(array_map(fn ($l) => str_starts_with($l, '/') && !str_starts_with($l, '//') ? $base . $l : $l, self::links($llms->body)), 0, self::MAX_LLMS_LINKS) : [];

        return new SiteSnapshot(
            baseUrl: $base,
            brand: $this->settings->brand(),
            pages: $pages,
            robots: $get('/robots.txt'),
            llms: $llms,
            llmsLinks: $links === [] ? [] : $this->fetcher->statuses($links),
            sitemapIndex: $index,
            sitemaps: $sitemaps,
            facts: $this->settings->facts(),
            verifiedClaims: $this->settings->verifiedClaims(),
            forbiddenTexts: $this->settings->forbiddenTexts(),
            sampled: $sampled,
        );
    }

    /** @return list<string> every http(s) link in a markdown file, in order, once */
    public static function links(string $markdown): array
    {
        preg_match_all('#\]\(((?:https?://|/)[^)\s]+)\)|<(https?://[^>\s]+)>|(?<![(<\w])(https?://[^\s)<>\]]+)#', $markdown, $m, PREG_SET_ORDER);
        $links = [];
        foreach ($m as $match) {
            $url = rtrim($match[1] ?: ($match[2] ?? '') ?: ($match[3] ?? ''), '.,;:');
            if ($url !== '') {
                $links[$url] = true;
            }
        }

        return array_keys($links);
    }

    /**
     * The newest blog post and the first list page, as paths.
     *
     * @param array<string, array{response: FetchedResource, sitemap: ?Sitemap}> $sitemaps
     * @return list<string>
     */
    private function samples(array $sitemaps, string $base): array
    {
        $samples = [];
        foreach ($sitemaps as $url => $result) {
            $map = $result['sitemap'];
            if ($map === null || $map->entries === []) {
                continue;
            }
            $name = basename((string) parse_url($url, PHP_URL_PATH));
            if ($name === 'blog_sitemap.xml' && !isset($samples['post'])) {
                // The blog sitemap lists /blog, then the posts newest first, then the categories
                // (whose dates can be newer): the first post-shaped address is the newest post.
                foreach ($map->entries as $entry) {
                    if (SiteSnapshot::isBlogPost(MonitorSettings::path($entry['loc']))) {
                        $samples['post'] = $entry['loc'];
                        break;
                    }
                }
            } elseif (str_starts_with($name, 'list_sitemap_') && !isset($samples['list'])) {
                $samples['list'] = $map->entries[0]['loc'];
            }
        }

        $host = strtolower((string) parse_url($base, PHP_URL_HOST));
        $paths = [];
        foreach ($samples as $loc) {
            if (strtolower((string) parse_url($loc, PHP_URL_HOST)) === $host) {
                $path = MonitorSettings::path($loc);
                if (strlen($path) <= self::MAX_PATH) {
                    $paths[] = $path;
                }
            }
        }

        return $paths;
    }
}
