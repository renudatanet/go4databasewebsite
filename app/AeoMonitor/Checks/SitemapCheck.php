<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\Sitemap;
use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;
use DateTimeImmutable;

/** sitemap.xml and every sitemap it lists load, are valid, have entries and honest dates. */
final class SitemapCheck extends BaseCheck
{
    public function key(): string
    {
        return 'sitemaps';
    }

    public function name(): string
    {
        return 'Sitemaps';
    }

    public function run(SiteSnapshot $site): iterable
    {
        $index = $site->sitemapIndex();
        if ($index === null || $index->error !== null) {
            yield $this->finding(
                'index-broken', Severity::Critical,
                'sitemap.xml ' . ($index === null ? 'does not load (' . $site->sitemapIndex->describe() . ')' : 'is ' . $index->error),
                'Address: ' . $site->url('/sitemap.xml'),
                'The sitemap is how Google, Bing (and through Bing, ChatGPT and Copilot) learn about new and changed pages. Without it new pages are found late.',
                'Open /sitemap.xml in a browser. It is built by SitemapController; check storage/logs/laravel.log for the error.',
            );

            return;
        }

        $tomorrow = new DateTimeImmutable('+1 day');
        $all = [];
        foreach ($site->sitemaps as $url => $result) {
            $name = basename((string) parse_url($url, PHP_URL_PATH));
            $map = $result['sitemap'];
            if ($map === null || $map->error !== null) {
                yield $this->finding(
                    'child-' . $name, Severity::Critical,
                    $name . ' ' . ($map === null ? 'does not load (' . $result['response']->describe() . ')' : 'is ' . $map->error),
                    'Listed in sitemap.xml: ' . $url,
                    'A broken sitemap in the index makes crawlers distrust the whole set, and the pages it lists are not found through it.',
                    'Open the address in a browser and check storage/logs/laravel.log. If the sitemap should no longer exist, remove it from the index (SitemapController).',
                );
                continue;
            }
            if ($map->entries === []) {
                yield $this->finding(
                    'empty-' . $name, Severity::Warning,
                    $name . ' lists no pages',
                    'An empty sitemap is invalid.',
                    'Search engines report empty sitemaps as errors.',
                    'Leave empty sitemaps out of the index (the list sitemaps already do this per industry).',
                );
            }
            $future = array_filter($map->entries, fn ($e) => ($d = Sitemap::parseDate($e['lastmod'])) && $d > $tomorrow);
            if ($future !== []) {
                yield $this->finding(
                    'future-' . $name, Severity::Warning,
                    $name . ' has dates in the future',
                    count($future) . ' entries, e.g. ' . reset($future)['lastmod'],
                    'Google ignores lastmod dates it cannot trust, and then cannot tell which pages changed.',
                    'Dates must come from the record\'s real updated_at, never from now() or a made-up date.',
                );
            }
            $undated = count(array_filter($map->entries, fn ($e) => $e['lastmod'] === null));
            if ($map->entries !== [] && $undated === count($map->entries)) {
                yield $this->finding(
                    'undated-' . $name, Severity::Info,
                    $name . ' gives no dates',
                    'None of its ' . count($map->entries) . ' entries has a lastmod.',
                    'Dates tell crawlers which pages changed, so updates are picked up sooner.',
                    'Print each entry\'s real updated_at as <lastmod>.',
                );
            }
            foreach ($map->locations() as $loc) {
                $all[rtrim(strtolower((string) parse_url($loc, PHP_URL_PATH)), '/') ?: '/'] = true;
            }
        }

        if ($all === []) {
            return;
        }
        foreach (array_keys($site->htmlPages()) as $path) {
            $key = rtrim(strtolower($path), '/') ?: '/';
            if (!isset($all[$key])) {
                yield $this->finding(
                    'not-listed', Severity::Info,
                    'Page is not in any sitemap',
                    $path . ' is not listed in the sitemaps.',
                    'Pages in the sitemap are found and refreshed sooner.',
                    'Add the page to the matching sitemap (pages_sitemap.xml for built pages).',
                    $path,
                );
            }
        }
    }
}
