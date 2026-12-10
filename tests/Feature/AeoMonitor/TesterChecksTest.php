<?php

namespace Tests\Feature\AeoMonitor;

use App\AeoMonitor\Checks\CompanyFactsCheck;
use App\AeoMonitor\Checks\PricingCheck;
use App\AeoMonitor\Checks\RobotsCheck;
use App\AeoMonitor\Crawl\SnapshotBuilder;
use App\AeoMonitor\Models\Issue;
use App\AeoMonitor\Runs\MonitorRunner;
use Tests\AeoMonitor\SiteFixture as S;

/**
 * Tester: checks against markup shaped like live's. Each test that fails
 * documents a confirmed bug (see the assertion message).
 */
class TesterChecksTest extends AeoTestCase
{
    private function findings(string $checkClass, array $args = []): array
    {
        $site = $this->app->make(SnapshotBuilder::class)->build();
        $check = $args === [] ? $this->app->make($checkClass) : new $checkClass(...$args);

        return iterator_to_array($check->run($site), false);
    }

    /** Live (App\Seo\Organization, og-meta) puts the phone in contactPoint, never on the Organization itself. */
    public function test_company_phone_in_contact_point_is_compared_with_the_confirmed_phone(): void
    {
        $org = ['@context' => 'https://schema.org', '@type' => 'Organization', '@id' => S::BASE . '/#organization', 'name' => 'Go4Database',
            'url' => S::BASE, 'logo' => S::BASE . '/logo.png', 'email' => S::EMAIL,
            'contactPoint' => ['@type' => 'ContactPoint', 'telephone' => '+1 555 000 9999', 'contactType' => 'customer service']];
        $this->site->set(S::BASE . '/about', S::page('/about', ['head' => '<script type="application/ld+json">' . json_encode($org) . '</script>']));
        $this->options->set('aeo_fact_telephone', '+1 786 785 2141');

        $subjects = array_map(fn ($f) => $f->subject, $this->findings(CompanyFactsCheck::class));

        $this->assertNotEmpty(
            array_filter($subjects, fn ($s) => str_starts_with($s, 'mismatch-telephone')),
            'BUG: a wrong phone in contactPoint (the only place live prints it) is never flagged; got ' . json_encode($subjects)
        );
    }

    public function test_unconfirmed_summary_sees_the_contact_point_phone(): void
    {
        $this->options->set('aeo_fact_email', '');
        $org = ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => 'Go4Database', 'url' => S::BASE, 'logo' => S::BASE . '/l.png',
            'contactPoint' => ['@type' => 'ContactPoint', 'telephone' => '+1 786 785 2141']];
        $this->site->set(S::BASE . '/about', S::page('/about', ['schema' => json_encode($org)]));

        $found = collect($this->findings(CompanyFactsCheck::class))->firstWhere('subject', 'not-confirmed');

        $this->assertStringContainsString('786', $found->details, 'BUG: summary claims the markup gives no phone: ' . $found->details);
    }

    /** PageSchema prints price as (string)(0 + annual_price): "49.50" becomes "49.5"; the card prints annual_price raw. */
    public function test_price_with_trailing_zero_decimal_is_found_on_the_page(): void
    {
        $graph = ['@context' => 'https://schema.org', '@graph' => [
            ['@type' => 'Organization', 'name' => 'Go4Database', 'url' => S::BASE],
            ['@type' => 'Product', 'name' => 'Pro', 'offers' => ['@type' => 'Offer', 'name' => 'Pro', 'price' => '49.5', 'priceCurrency' => 'USD']],
        ]];
        $this->site->set(S::BASE . '/pricing', S::page('/pricing', [
            'schema' => json_encode($graph),
            'body' => 'Pro <span class="price-amount">49.50</span> per month. ' . str_repeat('Plans for every team. ', 20),
        ]));

        $titles = array_map(fn ($f) => $f->title, $this->findings(PricingCheck::class));

        $this->assertSame([], $titles, 'BUG: 49.50 shown on the card, 49.5 in the Offer, reported as missing');
    }

    /** RFC 9309 2.3.1.3: a 4xx robots.txt means "no rules, crawl everything". */
    public function test_robots_txt_403_is_not_reported_as_stopping_crawlers(): void
    {
        $this->site->set(S::BASE . '/robots.txt', 'Forbidden', 403, ['content-type' => 'text/html']);

        $found = $this->findings(RobotsCheck::class, [config('aeo-monitor.ai_bots')]);

        // A 4xx means "no rules" (RFC 9309): worth a note, never the outage warning.
        $this->assertCount(1, $found);
        $this->assertSame('info', $found[0]->severity->value);
        $this->assertStringNotContainsString('stop crawling', $found[0]->why);
    }

    /** blog_sitemap.xml lists categories too (/blog/{category}); the newest entry may be one. */
    public function test_a_blog_category_sampled_from_the_blog_sitemap_is_not_expected_to_be_an_article(): void
    {
        $this->site->set(S::BASE . '/sitemap.xml', '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            . '<sitemap><loc>' . S::BASE . '/pages_sitemap.xml</loc></sitemap><sitemap><loc>' . S::BASE . '/blog_sitemap.xml</loc></sitemap></sitemapindex>', 200, ['content-type' => 'application/xml']);
        $this->site->set(S::BASE . '/blog_sitemap.xml', '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            . '<url><loc>' . S::BASE . '/blog/some-post</loc><lastmod>2026-12-01T00:00:00+00:00</lastmod></url>'
            . '<url><loc>' . S::BASE . '/blog/Healthcare</loc><lastmod>2026-12-09T00:00:00+00:00</lastmod></url></urlset>', 200, ['content-type' => 'application/xml']);
        $collection = ['@context' => 'https://schema.org', '@graph' => [
            ['@type' => 'Organization', 'name' => 'Go4Database', 'url' => S::BASE, 'logo' => S::BASE . '/l.png', 'email' => S::EMAIL, 'sameAs' => ['https://x.com/a', 'https://linkedin.com/a']],
            ['@type' => 'CollectionPage', 'name' => 'Healthcare'], ['@type' => 'BreadcrumbList', 'itemListElement' => []]]];
        $this->site->set(S::BASE . '/blog/Healthcare', S::page('/blog/Healthcare', ['schema' => json_encode($collection)]));

        $this->app->make(MonitorRunner::class)->run('test');

        $this->assertNull(
            Issue::where('page', '/blog/Healthcare')->where('subject', 'like', 'expected-blogposting%')->exists() ? 'flagged' : null,
            'BUG: the category page was sampled as "the newest post" and told it lacks BlogPosting markup'
        );
    }
}
