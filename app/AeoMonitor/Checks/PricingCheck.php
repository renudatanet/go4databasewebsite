<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/** The prices in the pricing page's markup are the prices shown on the page. */
final class PricingCheck extends BaseCheck
{
    public function key(): string
    {
        return 'pricing';
    }

    public function name(): string
    {
        return 'Prices match';
    }

    public function run(SiteSnapshot $site): iterable
    {
        $page = $site->page('/pricing');
        if ($page === null || !$page->isHtml()) {
            return;
        }
        $text = str_replace(',', '', $page->visibleText());
        preg_match_all('/(?<![\d.])\d+(?:\.\d+)?/', $text, $m);
        $numbers = array_map(fn ($n) => round((float) $n, 2), $m[0]);
        foreach ($page->nodesOfType('Offer') as $offer) {
            $price = $offer['price'] ?? ($offer['priceSpecification']['price'] ?? null);
            if (!is_numeric($price) || (float) $price <= 0) {
                continue;
            }
            $shown = rtrim(rtrim(number_format((float) $price, 2, '.', ''), '0'), '.');
            if (in_array(round((float) $price, 2), $numbers, true)) {
                continue; // 49.5 in the markup and 49.50 on the card are the same price
            }
            $name = trim((string) ($offer['name'] ?? 'a plan'));
            yield $this->finding(
                'price-' . substr(hash('crc32b', $name . $shown), 0, 8), Severity::Warning,
                'Price in markup is not on the page: ' . $name . ' at ' . $shown,
                'The markup offers ' . self::quote($name, 60) . ' for ' . $shown . ' ' . ($offer['priceCurrency'] ?? '') . ', but that number is not in the page text.',
                'Assistants answer "how much does it cost" from this markup. A price that differs from the page gives people the wrong price.',
                'The Offers come from the price plans (Price Plan in the admin, annual_price). Check the plan\'s price there matches what the page shows.',
                '/pricing',
            );
        }
    }
}
