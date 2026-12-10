<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\PageDocument;
use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/**
 * The company facts in the markup match the ones the owner confirmed in
 * Settings, and no old or wrong fact the owner listed appears anywhere.
 */
final class CompanyFactsCheck extends BaseCheck
{
    private const ADDRESS_FIELDS = [
        'street_address' => 'streetAddress', 'locality' => 'addressLocality', 'region' => 'addressRegion',
        'postal_code' => 'postalCode', 'country' => 'addressCountry',
    ];

    public function key(): string
    {
        return 'company-facts';
    }

    public function name(): string
    {
        return 'Company facts';
    }

    public function run(SiteSnapshot $site): iterable
    {
        $found = $this->foundFacts($site);

        if ($site->facts === []) {
            $summary = [];
            foreach ($found as $field => $values) {
                $summary[] = $field . ': ' . implode(' / ', array_keys($values));
            }
            yield $this->finding(
                'not-confirmed', Severity::Info,
                'Company facts are not confirmed yet',
                $summary === [] ? 'The markup gives no phone or address.' : 'The site currently says: ' . implode('; ', $summary) . '.',
                'Assistants repeat the phone, address and other facts they find. Until the true ones are set here, the monitor cannot tell you when a page gets them wrong.',
                'Open AEO Monitor > Settings > Company facts and enter the confirmed phone, email and address. Put any old address or phone in "Old or wrong facts" so it is flagged wherever it appears.',
                null, 'admin.aeo.settings',
            );
        } else {
            foreach ($site->facts as $field => $truth) {
                foreach ($found[$field] ?? [] as $value => $paths) {
                    if (self::same($field, $truth, $value)) {
                        continue;
                    }
                    yield $this->finding(
                        'mismatch-' . $field . '-' . substr(hash('crc32b', self::normal($value)), 0, 8), Severity::Warning,
                        'Wrong company ' . str_replace('_', ' ', $field) . ' in the markup',
                        'Markup says ' . self::quote($value) . ' on ' . implode(', ', array_unique($paths)) . '; confirmed: ' . self::quote($truth) . '.',
                        'AI assistants repeat this to people asking how to reach or judge the company.',
                        'Change it to the confirmed value where that page\'s schema comes from (General Settings > SEO for the homepage, the page\'s "Schema" field, or App\\Seo\\Organization).',
                        null, 'admin.general.seo.settings',
                    );
                }
            }
        }

        foreach ($site->forbiddenTexts as $text) {
            $paths = [];
            foreach ($site->htmlPages() as $path => $page) {
                if (stripos($page->html(), $text) !== false) {
                    $paths[] = $path;
                }
            }
            if ($paths !== []) {
                yield $this->finding(
                    'forbidden-' . substr(hash('crc32b', mb_strtolower($text)), 0, 8), Severity::Warning,
                    'Old or wrong fact still on the site: ' . self::quote($text, 60),
                    'Found on: ' . implode(', ', $paths),
                    'You listed this as no longer true. While it is on the site, assistants can keep quoting it.',
                    'Remove or correct it on those pages (in the page content, its schema field, or the homepage content). View the page source and search for the text to find it.',
                    null,
                );
            }
        }
    }

    /** @return array<string, array<string, list<string>>> field => value => paths */
    private function foundFacts(SiteSnapshot $site): array
    {
        $found = [];
        foreach ($site->htmlPages() as $path => $page) {
            foreach ($page->nodesOfType('Organization', 'Corporation', 'LocalBusiness', 'ProfessionalService') as $node) {
                if (!isset($node['name']) || !str_contains(mb_strtolower((string) $node['name']), mb_strtolower($site->brand))) {
                    continue;
                }
                foreach (['telephone', 'email'] as $field) {
                    foreach (PageDocument::contactValues($node, $field) as $value) {
                        $found[$field][$value][] = $path;
                    }
                }
                $address = $node['address'] ?? null;
                if (is_array($address) && array_is_list($address)) {
                    $address = $address[0] ?? null; // several addresses: the first is the main one
                }
                if (!is_array($address)) {
                    continue;
                }
                foreach (self::ADDRESS_FIELDS as $field => $key) {
                    $value = $address[$key] ?? null;
                    if (is_array($value)) {
                        $value = $value['name'] ?? null; // addressCountry may be a Country node
                    }
                    if (is_string($value) && trim($value) !== '') {
                        $found[$field][trim($value)][] = $path;
                    }
                }
            }
        }

        return $found;
    }

    private static function same(string $field, string $truth, string $value): bool
    {
        if ($field === 'telephone') {
            return ltrim(preg_replace('/\D/', '', $truth), '0') === ltrim(preg_replace('/\D/', '', $value), '0');
        }

        return self::normal($truth) === self::normal($value);
    }

    private static function normal(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($value)) ?? $value;
    }
}
