<?php

namespace Tests\Feature\AeoMonitor;

use App\AeoMonitor\Crawl\HttpPageFetcher;
use App\AeoMonitor\Models\Issue;
use App\AeoMonitor\Runs\MonitorRunner;
use Illuminate\Support\Facades\Http;
use Tests\AeoMonitor\SiteFixture as S;

/** Tester: issue lifecycle and fetch measurements. */
class TesterLifecycleTest extends AeoTestCase
{
    private function run_()
    {
        return $this->app->make(MonitorRunner::class)->run('test');
    }

    private function blogSitemap(string $newest): void
    {
        $this->site->set(S::BASE . '/sitemap.xml', '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            . '<sitemap><loc>' . S::BASE . '/pages_sitemap.xml</loc></sitemap><sitemap><loc>' . S::BASE . '/blog_sitemap.xml</loc></sitemap></sitemapindex>', 200, ['content-type' => 'application/xml']);
        $this->site->set(S::BASE . '/blog_sitemap.xml', '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            . '<url><loc>' . S::BASE . $newest . '</loc><lastmod>2026-12-09T00:00:00+00:00</lastmod></url></urlset>', 200, ['content-type' => 'application/xml']);
    }

    /**
     * The newest post changes whenever a post is published. Issues of the
     * previous sample are on a page that is never read again, so IssueBook
     * leaves them open (and counting in the score) forever. The same happens
     * to every issue of a page the admin removes from Settings > Pages.
     */
    public function test_issues_of_a_page_no_longer_checked_do_not_stay_open_forever(): void
    {
        $this->blogSitemap('/blog/old-post');
        $this->site->set(S::BASE . '/blog/old-post', S::page('/blog/old-post', ['robots' => 'noindex']));
        $this->run_();
        $this->assertSame('open', Issue::where('page', '/blog/old-post')->where('check_key', 'indexability')->sole()->status);

        $this->blogSitemap('/blog/new-post');
        $this->site->set(S::BASE . '/blog/new-post', S::page('/blog/new-post'));
        $this->run_();
        $run = $this->run_();

        $stale = Issue::where('page', '/blog/old-post')->where('status', 'open')->pluck('subject')->all();
        $this->assertSame([], $stale, 'BUG: issues of /blog/old-post stay open after it stopped being checked; run critical=' . $run->critical);
    }

    public function test_removing_a_page_from_settings_closes_its_issues(): void
    {
        $this->site->set(S::BASE . '/about', S::page('/about', ['robots' => 'noindex']));
        $this->run_();
        $this->options->set('aeo_pages', "/\n/pricing");
        $this->site->set(S::BASE . '/pages_sitemap.xml', S::pagesSitemap(['/', '/pricing']), 200, ['content-type' => 'application/xml']);
        $this->site->set(S::BASE . '/llms.txt', "# Go4Database\n\n> x\n", 200, ['content-type' => 'text/plain']);
        $run = $this->run_();

        $this->assertSame(0, (int) $run->critical, 'BUG: noindex issue of /about (no longer monitored) still counts as critical');
    }

    // Per-page timing: HttpPageFetcher takes each response's own curl total_time
    // (handlerStats). Http::fake() reports no stats, so it is checked on a real run
    // (live, 2026-12-10: the batch-wide 9.6 s "slow" alarms went away).

    /** DocumentCheck quotes substr($html, 0, 120): a cut UTF-8 character makes the issue text invalid, which MySQL utf8mb4 (strict) refuses. */
    public function test_issue_texts_are_valid_utf8(): void
    {
        $html = str_repeat('a', 119) . 'é' . S::page('/about');
        $html = preg_replace('/<!DOCTYPE html>/i', '', $html);
        $this->site->set(S::BASE . '/about', $html);
        $run = $this->run_();
        $this->assertSame('done', $run->status);

        foreach (Issue::all() as $issue) {
            $this->assertTrue(mb_check_encoding($issue->details, 'UTF-8'), 'BUG: invalid UTF-8 in ' . $issue->check_key . '/' . $issue->subject . ' details (MySQL would reject the insert and fail the whole run)');
        }
    }

    /** Site-wide findings (page = null) built from one page are resolved when that page merely fails to load once. */
    public function test_a_site_wide_finding_is_not_resolved_by_one_failed_fetch_of_the_page_it_comes_from(): void
    {
        $this->site->set(S::BASE . '/about', S::page('/about', ['head' => '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Organization","name":"Acme Widgets Ltd"}</script>']));
        $this->run_();
        $this->run_();
        $issue = Issue::where('check_key', 'organization')->where('subject', 'like', 'other-name-%')->sole();
        $this->assertSame(2, (int) $issue->streak);

        $this->site->fail(S::BASE . '/about');
        $this->run_();

        $this->assertSame('open', $issue->fresh()->status, 'BUG: one timeout on /about resolved a site-wide issue found only on /about; it reopens next run with streak 1 (flaps, re-alerts if critical)');
    }
}
