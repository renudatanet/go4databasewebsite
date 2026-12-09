<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * AEO/GEO audit, 9 Dec 2026: placeholder and broken texts that live's
 * database serves to search engines and AI assistants.
 *
 * Every fix names the exact text it replaces and is skipped when the value
 * is anything else, so a value an admin has since changed is never touched.
 * Each value changed is saved to storage/app/seo-fixes/ first; down() puts
 * back those still holding what this wrote. All of them stay editable in
 * the admin screens they always lived in.
 */
return new class extends Migration
{
    private const BACKUP = 'seo-fixes/2026_12_09_backup.json';

    public function up()
    {
        $changed = [];

        foreach ($this->options() as [$key, $old, $new]) {
            $row = DB::table('static_options')->where('option_name', $key)->first();
            $value = $row ? (string) $row->option_value : null;
            $next = $this->apply($value, $old, $new);
            if ($row && $next !== null && $next !== $value) {
                DB::table('static_options')->where('id', $row->id)->update(['option_value' => $next]);
                \Illuminate\Support\Facades\Cache::forget($key);
                $changed[] = ['table' => 'static_options', 'id' => $row->id, 'field' => 'option_value', 'name' => $key, 'old' => $value, 'new' => $next];
            }
        }

        foreach ($this->rows() as [$table, $slug, $field, $old, $new]) {
            foreach (DB::table($table)->where('slug', $slug)->get(['id', $field]) as $row) {
                $value = (string) $row->{$field};
                $next = $this->apply($value, $old, $new);
                if ($next !== null && $next !== $value) {
                    DB::table($table)->where('id', $row->id)->update([$field => $next]);
                    $changed[] = ['table' => $table, 'id' => $row->id, 'field' => $field, 'name' => $slug, 'old' => $value, 'new' => $next];
                }
            }
        }

        if ($changed) {
            $saved = Storage::exists(self::BACKUP) ? json_decode(Storage::get(self::BACKUP), true) : [];
            Storage::put(self::BACKUP, json_encode(array_merge($saved ?: [], $changed), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        foreach ($changed as $change) {
            Log::info('seo-fix: ' . $change['table'] . ' ' . $change['name'] . ' ' . $change['field']);
            echo 'seo-fix: ' . $change['table'] . ' ' . $change['name'] . ' ' . $change['field'] . PHP_EOL;
        }
        echo 'seo-fix: ' . count($changed) . ' value(s) changed' . PHP_EOL;
    }

    public function down()
    {
        if (!Storage::exists(self::BACKUP)) {
            return;
        }
        foreach (array_reverse(json_decode(Storage::get(self::BACKUP), true) ?: []) as $change) {
            DB::table($change['table'])
                ->where('id', $change['id'])
                ->where($change['field'], $change['new'])
                ->update([$change['field'] => $change['old']]);
            if ($change['table'] === 'static_options') {
                \Illuminate\Support\Facades\Cache::forget($change['name']);
            }
        }
    }

    /**
     * The value with the fix applied, or null to leave it.
     *
     * $old is either the whole value (string, compared trimmed), '' for
     * "empty", ['contains' => text] to replace that text once, or
     * ['regex' => pattern] whose single match is replaced.
     */
    private function apply(?string $value, $old, string $new): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_string($old)) {
            return trim($value) === $old ? $new : null;
        }
        if (isset($old['contains'])) {
            return substr_count($value, $old['contains']) === 1 ? str_replace($old['contains'], $new, $value) : null;
        }
        if (isset($old['regex'])) {
            return preg_match_all($old['regex'], $value) === 1 ? preg_replace($old['regex'], $new, $value) : null;
        }

        return null;
    }

    /** [static option key, current text, new text] */
    private function options(): array
    {
        $crmTitle = 'CRM Software Examples: Verify Emails Before Sending';
        $faqTitle = 'FAQs | Answers to Common Questions & Support';

        return [
            ['about_page_en_US_meta_tags', 'About Us', 'About Go4Database | B2B Contact Data Platform'],
            ['about_page_en_US_meta_description', 'About Us Description', 'Learn about Go4Database, the B2B contact data platform behind verified business email lists, the AI lead finder, Email Finder and Email Verifier, and how we help sales and marketing teams reach the right people.'],
            // An Organization named "About", pasted into About's schema field; the
            // page now gets the site's one Organization and a correct breadcrumb.
            ['about_page_en_US_schema_code', ['regex' => '#^\s*<script type="application/ld\+json">\s*\{\s*"@context":\s*"https://schema\.org",\s*"@type":\s*"Organization",\s*"name":\s*"About",.*</script>\s*$#s'], ''],

            ['author_page_en_US_meta_tags', 'Author | Answers to Common Questions & Support', 'Our Authors | Go4Database Blog'],
            ['author_page_en_US_meta_description', ['regex' => '#^Find clear answers to our most frequently asked questions about services, pricing, policies, and support\..*$#s'], 'Meet the people who research and write the Go4Database blog: guides on B2B data, lead generation, email outreach and sales.'],

            ['ev_en_US_meta_title', $crmTitle, 'Email Verifier: Check if an Email Address Is Real | Go4Database'],
            ['ev_en_US_meta_description', ['regex' => '#^Explore CRM software examples and verify business emails before sending\..*$#s'], 'Check whether an email address is real before you send. The Go4Database Email Verifier tests the syntax, the domain and the mailbox, so you cut bounces and protect your sender reputation.'],
            ['ef_en_US_meta_title', $crmTitle, 'Email Finder: Find Anyone\'s Work Email | Go4Database'],
            ['ef_en_US_meta_description', ['regex' => '#^Explore CRM software examples and verify business emails before sending\..*$#s'], 'Find a professional\'s work email address from their name and company. The Go4Database Email Finder checks each address, so you can reach decision makers directly.'],

            // "© {2026}" was typed literally; {year} is the placeholder the footer fills in.
            ['site_en_US_footer_copyright', ['contains' => '{2026}'], '{year}'],
            ['site_en_US_footer_copyright', ['contains' => 'All right reserved'], 'All rights reserved'],

            // The homepage's Organization listed only the site itself as sameAs;
            // these are the profiles every other page's schema already names.
            ['site_meta_en_US_schema_code', ['regex' => '#"sameAs":\s*\[\s*"https://www\.go4database\.com/"\s*\]#'], '"sameAs": ["https://www.facebook.com/Go4Database", "https://twitter.com/go4database", "https://www.instagram.com/go4database/", "https://www.youtube.com/@Go4Database", "https://www.linkedin.com/company/go4database/", "https://in.pinterest.com/go4database/"]'],
        ];
    }

    /** [table, slug, column, current text, new text] */
    private function rows(): array
    {
        $pastedOrganization = function (string $name) {
            return ['regex' => '#^\s*<script type="application/ld\+json">\s*\{\s*"@context":\s*"https://schema\.org",\s*"@type":\s*"Organization",\s*"name":\s*"' . preg_quote($name, '#') . '",.*</script>\s*$#s'];
        };

        return [
            ['pages', 'privacy-policy', 'meta_tags', 'Privacy Policy Title', 'Privacy Policy | Go4Database'],
            ['pages', 'privacy-policy', 'meta_description', 'Privacy Description Test', 'How Go4Database collects, uses, shares and protects personal data, and how to access, correct or delete yours.'],
            ['pages', 'privacy-policy', 'schema_code', $pastedOrganization('Privacy Policy Change'), ''],
            ['pages', 'reseller', 'schema_code', $pastedOrganization('Reseller'), ''],

            ['pages', 'our-testimonial', 'meta_tags', 'Our Testimonial', 'Customer Testimonials | Go4Database'],
            ['pages', 'our-testimonial', 'meta_description', 'testimonial', 'What customers say about Go4Database\'s verified B2B contact data, lead finder and email tools, in their own words.'],

            ['pages', 'gdpr-ccpa', 'meta_tags', '', 'GDPR & CCPA | Go4Database'],
            ['pages', 'gdpr-ccpa', 'meta_description', '', 'How Go4Database handles personal data under the GDPR and the CCPA, and how to ask for your data to be accessed, corrected or deleted.'],
            ['pages', 'gdpr-ccpa', 'content', ['contains' => 'info@go4database to delete'], 'info@go4database.com to delete'],

            ['pages', 'cookies-policy', 'meta_tags', '', 'Cookies Policy | Go4Database'],
            ['pages', 'cookies-policy', 'meta_description', '', 'Which cookies the Go4Database website uses, what each one does, and how to manage or turn them off in your browser.'],

            // The page's own title, shown as its heading; "SO2" for SOC 2.
            ['pages', 'iso', 'title', 'ISO & SO2', 'ISO & SOC 2'],

            // Posts: a find-and-replace left "the Two Platforms.com" in two headings,
            // and two definitions an assistant would quote as written.
            ['blogs', 'apollo-io-vs-go4database', 'content', ['contains' => '2. the Two Platforms.com Pricing,'], '2. Apollo.io vs Go4Database: Pricing,'],
            ['blogs', 'apollo-io-vs-go4database', 'content', ['contains' => '5. the Two Platforms.com: Which'], '5. Apollo.io vs Go4Database: Which'],
            ['blogs', 'apollo-io-vs-go4database', 'content', ['regex' => '#URL Slug:\s*apollo-io-vs-go4database\s*#'], ''],
            ['blogs', 'what-is-a-data-broker', 'content', ['contains' => 'What is a data broker is an organization'], 'A data broker is an organization'],
            ['blogs', 'zoominfo-pricing', 'content', ['contains' => 'ZoomInfo is a popular email marketing platform'], 'ZoomInfo is a popular B2B sales intelligence platform'],
        ];
    }
};
