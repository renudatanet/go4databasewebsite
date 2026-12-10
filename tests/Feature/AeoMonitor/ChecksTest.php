<?php

namespace Tests\Feature\AeoMonitor;

use App\AeoMonitor\Models\Issue;
use App\AeoMonitor\Runs\MonitorRunner;
use Closure;
use Tests\AeoMonitor\FakeFetcher;
use Tests\AeoMonitor\SiteFixture as S;

/**
 * One fault at a time on an otherwise healthy site: exactly the right check
 * must catch it, with the right severity, and nothing else may fire.
 */
class ChecksTest extends AeoTestCase
{
    /** @return array<string, array{0: Closure, 1: string, 2: string, 3: string, 4?: list<string>}> fault, check, subject prefix, severity, other checks that rightly fire too */
    public function faults(): array
    {
        $page = fn (string $path, array $o) => fn (FakeFetcher $f) => $f->set(S::BASE . $path, S::page($path, $o));

        return [
            'noindex' => [$page('/about', ['robots' => 'noindex']), 'indexability', 'noindex', 'critical'],
            'no title' => [$page('/about', ['title' => '']), 'meta-text', 'title-missing', 'critical', ['social']], // the share title is empty too
            'placeholder description' => [$page('/about', ['description' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor.']), 'meta-text', 'description-placeholder', 'warning'],
            'duplicate title' => [$page('/about', ['title' => 'Go4Database Home: verified B2B contact data']), 'meta-text', 'title-duplicate', 'warning'],
            'canonical to another site' => [$page('/about', ['canonical' => 'https://other.example/about']), 'canonical', 'other-host', 'critical'],
            'canonical to another page' => [$page('/about', ['canonical' => S::BASE . '/']), 'canonical', 'other-page', 'warning'],
            'two h1' => [$page('/about', ['h1' => 'About</h1><h1>Again']), 'headings', 'h1-multiple', 'warning'],
            'broken json-ld' => [$page('/about', ['schema' => '{"@context": "https://schema.org", "@type": "Organization",}']), 'structured-data', 'invalid-', 'critical'],
            'fake rating' => [$page('/about', ['head' => '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"X","aggregateRating":{"@type":"AggregateRating","ratingValue":"4.9","reviewCount":"120"}}</script>']), 'reviews', 'aggregate-rating', 'warning'],
            'unproven claim' => [$page('/about', ['body' => str_repeat('We are ISO 27001 certified and verify every contact before delivery to sales teams. ', 30)]), 'claims', 'claim-', 'warning'],
            'thin page' => [$page('/about', ['body' => 'Short about text.']), 'content', 'thin', 'warning'],
            'other company in schema' => [$page('/about', ['head' => '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Organization","name":"Acme Widgets Ltd","url":"https://acme.example"}</script>']), 'organization', 'other-name-', 'warning'],
            'wrong email' => [$page('/about', ['head' => '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Organization","@id":"https://www.example-site.test/#organization","name":"Go4Database","email":"old@example-site.test"}</script>']), 'company-facts', 'mismatch-email', 'warning'],
            'price not on page' => [$page('/pricing', ['body' => str_repeat('Plans for every team size, billed monthly or yearly. ', 20)]), 'pricing', 'price-', 'warning'],
            'server error' => [fn (FakeFetcher $f) => $f->set(S::BASE . '/about', 'Oops', 500), 'reachability', 'not-ok', 'critical', ['llms-txt']], // llms.txt links the page
            'search bot blocked' => [fn (FakeFetcher $f) => $f->set(S::BASE . '/robots.txt', S::robots("User-agent: OAI-SearchBot\nDisallow: /"), 200, ['content-type' => 'text/plain']), 'robots', 'blocked-oai-searchbot', 'critical'],
            'training bot blocked' => [fn (FakeFetcher $f) => $f->set(S::BASE . '/robots.txt', S::robots("User-agent: GPTBot\nDisallow: /"), 200, ['content-type' => 'text/plain']), 'robots', 'blocked-gptbot', 'info'],
            'no llms.txt' => [fn (FakeFetcher $f) => $f->set(S::BASE . '/llms.txt', 'Not found', 404), 'llms-txt', 'missing', 'info'],
            'llms.txt broken link' => [fn (FakeFetcher $f) => $f->set(S::BASE . '/llms.txt', S::llms() . "- [Gone](" . S::BASE . "/gone): old page\n", 200, ['content-type' => 'text/plain']), 'llms-txt', 'broken-links', 'warning'],
            'llms.txt link redirects' => [fn (FakeFetcher $f) => $f->redirected(S::BASE . '/about', S::page('/about'), [S::BASE . '/about-us']), 'llms-txt', 'redirected-links', 'info'],
            'page missing from sitemap' => [fn (FakeFetcher $f) => $f->set(S::BASE . '/pages_sitemap.xml', S::pagesSitemap(['/', '/about']), 200, ['content-type' => 'application/xml']), 'sitemaps', 'not-listed', 'info'],
            'sitemap index broken' => [fn (FakeFetcher $f) => $f->set(S::BASE . '/sitemap.xml', '<html>oops</html>', 200), 'sitemaps', 'index-broken', 'critical'],
        ];
    }

    /** @dataProvider faults */
    public function test_each_fault_is_caught_by_its_check_only(Closure $fault, string $check, string $subject, string $severity, array $also = []): void
    {
        $fault($this->site);
        $run = $this->app->make(MonitorRunner::class)->run('test');
        $this->assertSame('done', $run->status, (string) $run->error);

        $found = Issue::get()->map(fn (Issue $i) => "{$i->check_key}/{$i->subject}/{$i->severity}")->all();
        $match = Issue::where('check_key', $check)->where('subject', 'like', $subject . '%')->first();
        $this->assertNotNull($match, "expected {$check}/{$subject}*, got: " . json_encode($found));
        $this->assertSame($severity, $match->severity);
        $expected = array_merge([$check], $also);
        $fired = Issue::distinct()->pluck('check_key')->all();
        sort($expected);
        sort($fired);
        $this->assertSame($expected, $fired, 'other checks fired too: ' . json_encode($found));
        $this->assertNotSame('', trim($match->why));
        $this->assertNotSame('', trim($match->how));
    }

    public function test_other_sites_refusing_robots_is_not_a_broken_link(): void
    {
        $this->site->set(S::BASE . '/llms.txt', S::llms() . "- [LinkedIn](https://www.linkedin.com/company/x/)\n- [Old](https://partner.example/gone)\n", 200, ['content-type' => 'text/plain']);
        $this->site->set('https://www.linkedin.com/company/x/', 'Request denied', 999);
        $this->site->set('https://partner.example/gone', 'Not found', 404);

        $this->app->make(MonitorRunner::class)->run('test');

        $issue = Issue::where('subject', 'broken-links')->sole();
        $this->assertSame('1 link in llms.txt does not work', $issue->title);
        $this->assertStringContainsString('partner.example/gone', $issue->details);
        $this->assertStringNotContainsString('linkedin', $issue->details);
    }
}
