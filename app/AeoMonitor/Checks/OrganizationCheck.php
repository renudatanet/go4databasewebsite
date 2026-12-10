<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\PageDocument;
use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/**
 * One company, described one way: every Organization in the markup is
 * Go4Database, the homepage defines it with a logo and profiles, and no page
 * gives different facts for it.
 */
final class OrganizationCheck extends BaseCheck
{
    private const ORG_TYPES = ['Organization', 'Corporation', 'LocalBusiness', 'ProfessionalService'];

    public function key(): string
    {
        return 'organization';
    }

    public function name(): string
    {
        return 'Company identity';
    }

    public function run(SiteSnapshot $site): iterable
    {
        $brand = mb_strtolower($site->brand);
        $strangers = [];
        $full = [];
        foreach ($site->htmlPages() as $path => $page) {
            foreach ($page->nodesOfType(...self::ORG_TYPES) as $node) {
                $name = trim((string) ($node['name'] ?? ''));
                if ($name === '') {
                    continue; // a reference by @id only
                }
                if (!str_contains(mb_strtolower($name), $brand)) {
                    $strangers[$name][] = $path;
                    continue;
                }
                $full[] = ['path' => $path, 'node' => $node];
            }
        }

        foreach ($strangers as $name => $paths) {
            $paths = array_values(array_unique($paths));
            yield $this->finding(
                'other-name-' . substr(hash('crc32b', mb_strtolower($name)), 0, 8), Severity::Warning,
                'Markup describes a company called ' . self::quote($name, 60),
                'On: ' . implode(', ', $paths),
                'AI tools take this as a real second company. On 9 Dec pages declared companies named "About", "Reseller" and "Privacy Policy Change"; each one muddles who ' . $site->brand . ' is.',
                'Find the page\'s "Schema" field in the admin (Pages > edit, or Page Settings) and remove that Organization block, or change its name to ' . $site->brand . '. The site already adds the right company to every page.',
                null,
            );
        }

        $home = array_values(array_filter($full, fn ($o) => $o['path'] === '/'));
        if ($site->page('/')?->isHtml() && $home === []) {
            yield $this->finding(
                'home-missing', Severity::Warning,
                'Homepage does not describe the company',
                'No Organization named ' . $site->brand . ' in the homepage markup.',
                'The homepage is where Google and assistants look first for who the company is: name, logo, profiles, contact.',
                'The homepage\'s schema comes from General Settings > SEO (site schema). Make sure it holds an Organization for ' . $site->brand . ', or clear it so App\\Seo adds the standard one.',
                '/', 'admin.general.seo.settings',
            );
        }

        $defined = array_values(array_filter($full, fn ($o) => count($o['node']) > 3));
        $logo = array_filter($defined, fn ($o) => !empty($o['node']['logo']));
        if ($defined !== [] && $logo === []) {
            yield $this->finding(
                'no-logo', Severity::Warning,
                'Company markup has no logo',
                'None of the ' . count($defined) . ' company descriptions has a "logo".',
                'Google uses the logo in search and knowledge panels, and it helps assistants recognise the brand. It must be at least 112 × 112 px.',
                'Add "logo" to the Organization (App\\Seo\\Organization::LOGO, or the site schema in General Settings > SEO).',
                null, 'admin.general.seo.settings',
            );
        }
        $profiles = 0;
        foreach ($defined as $o) {
            $profiles = max($profiles, count(array_filter((array) ($o['node']['sameAs'] ?? []), fn ($u) => is_string($u) && preg_match('#^https?://#', $u) && !str_contains(strtolower($u), $site->host()))));
        }
        if ($defined !== [] && $profiles < 2) {
            yield $this->finding(
                'few-profiles', Severity::Info,
                'Company markup links ' . $profiles . ' social profile' . ($profiles === 1 ? '' : 's'),
                '"sameAs" lists ' . $profiles . ' profile(s) on other sites.',
                '"sameAs" tells assistants that your LinkedIn, Crunchbase, G2 and social pages are the same company, which is how they connect what others say about you to you.',
                'List every official profile in sameAs (App\\Seo\\Organization::SAME_AS, or the site schema).',
                null, 'admin.general.seo.settings',
            );
        }

        foreach (['telephone' => 'phone number', 'email' => 'email'] as $field => $label) {
            if (isset($site->facts[$field])) {
                continue; // confirmed: the Company facts check names exactly which pages differ
            }
            $values = [];
            foreach ($defined as $o) {
                foreach (PageDocument::contactValues($o['node'], $field) as $value) {
                    $values[self::normal($value)][$value][] = $o['path'];
                }
            }
            if (count($values) > 1) {
                yield $this->finding(
                    'conflict-' . $field, Severity::Warning,
                    'Pages give different company ' . $label . 's',
                    implode('; ', array_map(fn ($group) => implode(' / ', array_keys($group)) . ' on ' . implode(', ', array_unique(array_merge(...array_values($group)))), $values)),
                    'Conflicting facts make assistants unsure which is right; they may quote the wrong one or none.',
                    'Decide the correct ' . $label . ', enter it in AEO Monitor > Settings > Company facts, and change the pages that differ.',
                    null, 'admin.aeo.settings',
                );
            }
        }
    }

    private static function normal(string $value): string
    {
        return preg_replace('/[^a-z0-9@.]/', '', strtolower($value)) ?? $value;
    }
}
