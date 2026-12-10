<?php

namespace App\AeoMonitor\Crawl;

use DateTimeImmutable;
use SimpleXMLElement;
use Throwable;

/** One sitemap file: an index of sitemaps or a list of pages, with their dates. */
final class Sitemap
{
    /** @var list<array{loc: string, lastmod: ?string}> */
    public readonly array $entries;
    public readonly bool $isIndex;
    public readonly ?string $error;

    public function __construct(public readonly string $url, string $xml)
    {
        $entries = [];
        $isIndex = false;
        $error = null;
        try {
            $previous = libxml_use_internal_errors(true);
            $doc = new SimpleXMLElement($xml, LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $root = strtolower($doc->getName());
            $isIndex = $root === 'sitemapindex';
            if (!in_array($root, ['sitemapindex', 'urlset'], true)) {
                $error = 'not a sitemap (root element <' . $doc->getName() . '>)';
            }
            foreach ($doc->children() as $child) {
                $loc = trim((string) $child->loc);
                if ($loc !== '') {
                    $last = trim((string) $child->lastmod);
                    $entries[] = ['loc' => $loc, 'lastmod' => $last === '' ? null : $last];
                }
            }
        } catch (Throwable $e) {
            $error = 'not valid XML';
        }
        $this->entries = $entries;
        $this->isIndex = $isIndex;
        $this->error = $error;
    }

    /** @return list<string> */
    public function locations(): array
    {
        return array_column($this->entries, 'loc');
    }

    public static function parseDate(?string $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return new DateTimeImmutable($value);
        } catch (Throwable) {
            return null;
        }
    }
}
