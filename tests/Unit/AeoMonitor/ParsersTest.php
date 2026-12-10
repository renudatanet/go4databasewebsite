<?php

namespace Tests\Unit\AeoMonitor;

use App\AeoMonitor\Answers\EngineAnswer;
use App\AeoMonitor\Answers\JudgeBrief;
use App\AeoMonitor\Answers\TextJudge;
use App\AeoMonitor\Crawl\PageDocument;
use App\AeoMonitor\Crawl\RobotsTxt;
use App\AeoMonitor\Crawl\Sitemap;
use App\AeoMonitor\Crawl\SnapshotBuilder;
use App\AeoMonitor\Data\FetchedResource;
use PHPUnit\Framework\TestCase;

/** The pure parts: robots.txt, sitemaps, page parsing and the text judge. */
class ParsersTest extends TestCase
{
    public function test_robots_txt_follows_rfc_9309(): void
    {
        $r = new RobotsTxt("User-agent: *\nDisallow: /admin\nAllow: /admin/public\n\nUser-agent: GPTBot\nUser-agent: CCBot\nDisallow: /\n\n# comment\nUser-agent: PerplexityBot\nDisallow:\nSitemap: https://x.test/sitemap.xml");

        $this->assertTrue($r->allows('OAI-SearchBot', '/pricing'));
        $this->assertFalse($r->allows('OAI-SearchBot', '/admin/login'));
        $this->assertTrue($r->allows('OAI-SearchBot', '/admin/public/x'), 'longest match wins');
        $this->assertFalse($r->allows('GPTBot', '/'), 'grouped user-agent lines share rules');
        $this->assertFalse($r->allows('ccbot', '/blog'), 'agent names are case-insensitive');
        $this->assertTrue($r->allows('PerplexityBot', '/admin'), 'its own group (empty Disallow) replaces *');
        $this->assertTrue($r->names('GPTBot'));
        $this->assertFalse($r->names('ClaudeBot'));
        $this->assertSame(['https://x.test/sitemap.xml'], $r->sitemaps());
        $this->assertFalse((new RobotsTxt("User-agent: *\nDisallow: /*.pdf$"))->allows('x', '/a/file.pdf'));
        $this->assertTrue((new RobotsTxt("User-agent: *\nDisallow: /*.pdf$"))->allows('x', '/a/file.pdf.html'));
    }

    public function test_sitemaps_parse_index_urlset_and_garbage(): void
    {
        $index = new Sitemap('https://x.test/sitemap.xml', '<?xml version="1.0"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><sitemap><loc>https://x.test/a.xml</loc><lastmod>2026-12-01T10:00:00+00:00</lastmod></sitemap></sitemapindex>');
        $this->assertTrue($index->isIndex);
        $this->assertSame(['https://x.test/a.xml'], $index->locations());
        $this->assertNull($index->error);

        $set = new Sitemap('https://x.test/a.xml', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc> https://x.test/p </loc></url></urlset>');
        $this->assertFalse($set->isIndex);
        $this->assertSame(['https://x.test/p'], $set->locations());

        $this->assertNotNull((new Sitemap('u', '<html><body>Not a sitemap</body></html>'))->error);
        $this->assertNotNull((new Sitemap('u', ''))->error);
        $this->assertNull(Sitemap::parseDate('yesterday-ish'));
        $this->assertSame('2026-12-01', Sitemap::parseDate('2026-12-01')->format('Y-m-d'));
    }

    public function test_page_document_reads_graph_microdata_and_visible_text(): void
    {
        $html = '<!DOCTYPE html><html lang="en"><head><title> A  &amp; B </title><meta name="description" content="Desc">'
            . '<meta name="robots" content="index"><meta name="googlebot" content="noindex"><link rel="canonical" href="/a">'
            . '<script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":["Organization","Corporation"],"name":"Go4Database","department":{"@type":"Organization","name":"Sales"}},{"@type":"WebPage"}]}</script>'
            . '<script type="application/ld+json">{ broken </script></head><body>'
            . '<h1> One </h1><div itemscope itemtype="https://schema.org/FAQPage"></div><script>var hidden = "secret words";</script>'
            . '<template>tmpl</template><p>Visible words here</p></body></html>';
        $doc = new PageDocument('/a', new FetchedResource('https://x.test/a', 200, $html, ['content-type' => 'text/html', 'x-robots-tag' => 'nosnippet']));

        $this->assertSame('A & B', $doc->title());
        $this->assertSame('en', $doc->lang());
        $this->assertSame('/a', $doc->canonical());
        $this->assertTrue($doc->isNoindex(), 'googlebot meta counts');
        $this->assertStringContainsString('nosnippet', $doc->robots(), 'X-Robots-Tag header counts');
        $this->assertSame(['One'], $doc->h1s());
        $types = $doc->schemaTypes();
        foreach (['Organization', 'Corporation', 'WebPage', 'FAQPage'] as $t) {
            $this->assertContains($t, $types);
        }
        $this->assertCount(2, $doc->nodesOfType('Organization'), 'nested typed nodes are found');
        $this->assertNull($doc->jsonLdBlocks()[1]['data'], 'broken block is kept, undecoded');
        $this->assertStringContainsString('Visible words here', $doc->visibleText());
        $this->assertStringNotContainsString('secret', $doc->visibleText());
        $this->assertStringNotContainsString('tmpl', $doc->visibleText());
    }

    public function test_text_before_doctype_is_found(): void
    {
        $doc = new PageDocument('/', new FetchedResource('u', 200, "\n  stray output\n<!DOCTYPE html><html><head><title>t</title></head><body></body></html>", ['content-type' => 'text/html']));
        $this->assertSame('stray output', trim((string) $doc->textBeforeDoctype()));
    }

    public function test_llms_links_are_extracted(): void
    {
        $this->assertSame(['https://x.test/a', '/b'], SnapshotBuilder::links("# T\n- [A](https://x.test/a): one\n- [B](/b)\n- [Mail](mailto:x@y.z)\n- [A again](https://x.test/a)"));
    }

    public function test_text_judge_mention_link_rank_and_brand_variants(): void
    {
        $brief = new JudgeBrief('Go4Database', 'www.go4database.com', [], ['Apollo.io', 'ZoomInfo', 'Lusha']);
        $judge = new TextJudge();

        $v = $judge->judge('q', new EngineAnswer('Try Apollo, ZoomInfo or Go 4 Database (go4database.com).', [], 'm'), $brief);
        $this->assertTrue($v->mentioned, '"Go 4 Database" spelling counts');
        $this->assertTrue($v->linked, 'a bare domain in the text counts as a link');
        $this->assertSame(3, $v->position);
        $this->assertSame(['Apollo.io', 'ZoomInfo'], $v->competitors, '"Apollo" matches Apollo.io');

        $none = $judge->judge('q', new EngineAnswer('Use ZoomInfo.', [['url' => 'https://zoominfo.com', 'title' => '']], 'm'), $brief);
        $this->assertFalse($none->mentioned);
        $this->assertFalse($none->linked);
        $this->assertNull($none->position);
        $this->assertSame('na', $none->facts);

        $cited = $judge->judge('q', new EngineAnswer('Go4Database offers lists.', [['url' => 'https://www.go4database.com/list', 'title' => '']], 'm'), $brief);
        $this->assertTrue($cited->linked);
        $this->assertSame(1, $cited->position);

        $this->assertFalse($judge->judge('q', new EngineAnswer('A go4databases-like tool named Lusharama.', [], 'm'), $brief)->competitors === ['Lusha'], 'whole words only');
    }
}
