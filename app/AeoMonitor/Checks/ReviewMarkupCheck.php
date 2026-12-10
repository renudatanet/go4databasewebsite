<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/** Ratings and reviews in the markup must come from real, visible reviews. */
final class ReviewMarkupCheck extends BaseCheck
{
    public function key(): string
    {
        return 'reviews';
    }

    public function name(): string
    {
        return 'Ratings in markup';
    }

    public function run(SiteSnapshot $site): iterable
    {
        foreach ($site->htmlPages() as $path => $page) {
            $ratings = [];
            foreach ($page->nodes() as $node) {
                if (isset($node['aggregateRating']) || in_array('AggregateRating', (array) $node['@type'], true)) {
                    $r = $node['aggregateRating'] ?? $node;
                    $ratings[] = trim(($r['ratingValue'] ?? '?') . ' from ' . ($r['reviewCount'] ?? $r['ratingCount'] ?? '?') . ' reviews');
                }
            }
            if ($ratings === []) {
                continue;
            }
            yield $this->finding(
                'aggregate-rating', Severity::Warning,
                'Star rating in the markup (' . implode('; ', array_unique($ratings)) . ')',
                'An aggregateRating is declared in the page\'s structured data.',
                'Google penalises ratings that are not real, visible reviews of this page\'s product, and assistants repeat them as fact. On 9 Dec a made-up 4.7 / 39 reviews was removed from every b2c page.',
                'Keep it only if the numbers come from real reviews shown on the page (or a review platform you link). Otherwise remove it from the page\'s schema.',
                $path,
            );
        }
    }
}
