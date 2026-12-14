<?php

namespace Tests\Feature\Seo;

use App\Seo\Headings;
use App\Seo\HeadTags;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * App\Seo: what the header adds to og-meta's output, and the custom pages'
 * single <h1>.
 */
class HeadTagsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        $GLOBALS['__g4_static_options'] = [];
        Schema::create('static_options', function (Blueprint $table) {
            $table->id();
            $table->string('option_name');
            $table->longText('option_value')->nullable();
            $table->timestamps();
        });
    }

    private function complete(string $head, ?string $route = null, array $data = []): string
    {
        return HeadTags::complete($head, $route, $data, 'https://example.test/contact', 'en_US');
    }

    public function test_it_adds_the_missing_social_tags_from_the_title_and_description(): void
    {
        $out = $this->complete("<title>\n   Contact Us\n   -   Go4Database </title>\n<meta name=\"description\" content=\"Talk to &quot;us&quot;\">");

        $this->assertStringContainsString('<title>Contact Us - Go4Database</title>', $out);
        $this->assertStringContainsString('<meta property="og:title" content="Contact Us - Go4Database">', $out);
        $this->assertStringContainsString('<meta property="og:description" content="Talk to &quot;us&quot;">', $out);
        $this->assertStringContainsString('<meta property="og:url" content="https://example.test/contact">', $out);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $out);
    }

    public function test_pages_get_the_built_in_share_image_while_general_settings_has_none(): void
    {
        $out = $this->complete('<title>Contact</title>');

        $this->assertStringContainsString('<meta property="og:image" content="' . asset(HeadTags::BUILT_IN_IMAGE) . '">', $out);
        $this->assertFileExists(public_path(HeadTags::BUILT_IN_IMAGE));
        $size = getimagesize(public_path(HeadTags::BUILT_IN_IMAGE));
        $this->assertSame([1200, 630], [$size[0], $size[1]]);
    }

    public function test_it_never_repeats_a_tag_the_page_already_prints(): void
    {
        $head = '<title>Post</title><meta property="og:title" content="Own"><meta property="og:description" content="Own text"><meta property="og:image" content="https://example.test/a.png"><meta name="twitter:card" content="summary_large_image">';
        $out = $this->complete($head);

        $this->assertSame(1, substr_count($out, 'og:title'));
        $this->assertSame(1, substr_count($out, 'og:description'));
        $this->assertSame(1, substr_count($out, 'twitter:card'));
    }

    public function test_a_page_without_structured_data_gets_its_graph(): void
    {
        $out = $this->complete('<title>Contact</title><meta name="description" content="Reach us">', 'frontend.contact');
        $graph = $this->graph($out);

        $this->assertSame(['Organization', 'WebSite', 'ContactPage', 'BreadcrumbList'], array_column($graph, '@type'));
        $this->assertSame('Contact', $graph[3]['itemListElement'][1]['name']);
        $this->assertStringEndsWith('/#organization', $graph[0]['@id']);
    }

    public function test_structured_data_an_admin_pasted_is_left_alone(): void
    {
        $head = '<title>Contact</title><script type="application/ld+json">{"@type":"Organization"}</script>';

        $this->assertSame(1, substr_count($this->complete($head, 'frontend.contact'), 'application/ld+json'));
    }

    public function test_pages_it_does_not_describe_get_no_graph(): void
    {
        $this->assertStringNotContainsString('ld+json', $this->complete('<title>Post</title>', 'frontend.blog.single'));
    }

    public function test_pricing_lists_one_offer_per_priced_plan(): void
    {
        $plans = collect([9 => collect([
            (object) ['title' => 'Nano', 'annual_price' => '35', 'monthly_original_price' => '110', 'annual_bill_text' => 'Pay - $420'],
            (object) ['title' => 'Mega', 'annual_price' => null, 'monthly_original_price' => '-1', 'annual_bill_text' => 'Custom plan'],
        ])]);
        $graph = $this->graph($this->complete('<title>Pricing</title>', 'frontend.price.plan', ['all_price_plan' => $plans]));
        $software = collect($graph)->firstWhere('@type', 'SoftwareApplication');

        $this->assertCount(1, $software['offers']);
        $this->assertSame(['Nano', '35', 'USD'], [$software['offers'][0]['name'], $software['offers'][0]['price'], $software['offers'][0]['priceCurrency']]);
    }

    public function test_an_author_page_describes_the_person(): void
    {
        $author = (object) ['name' => 'Payal Patwal', 'position' => 'Content Lead', 'content' => '<p>Writes  about data.</p>', 'image' => null, 'linkedin' => 'https://www.linkedin.com/in/x', 'twitter' => 'not a link', 'facebook' => null, 'instagram' => null];
        $graph = $this->graph($this->complete('<title>Payal</title>', 'frontend.author.single', ['blogauthor' => $author]));
        $person = collect($graph)->firstWhere('@type', 'Person');

        $this->assertSame('Content Lead', $person['jobTitle']);
        $this->assertSame('Writes about data.', $person['description']);
        $this->assertSame(['https://www.linkedin.com/in/x'], $person['sameAs']);
        $this->assertSame(['Home', 'Authors', 'Payal Patwal'], array_column(collect($graph)->firstWhere('@type', 'BreadcrumbList')['itemListElement'], 'name'));
    }

    public function test_the_homepage_gets_its_faq_beside_the_admin_schema(): void
    {
        $out = HeadTags::complete('<title>Home</title><script type="application/ld+json">{"@type":"Organization"}</script>', 'homepage', [], 'https://example.test', 'en_US');
        $blocks = $this->blocks($out);

        $this->assertCount(2, $blocks);
        $faq = $blocks[1]['@graph'][0];
        $this->assertSame('FAQPage', $faq['@type']);
        $this->assertNotEmpty($faq['mainEntity'][0]['name']);
        $this->assertNotEmpty($faq['mainEntity'][0]['acceptedAnswer']['text']);
    }

    public function test_a_homepage_without_admin_schema_still_gets_its_faq(): void
    {
        $blocks = $this->blocks(HeadTags::complete('<title>Home</title>', 'homepage', [], 'https://example.test', 'en_US'));

        $this->assertCount(1, $blocks);
        $this->assertSame('FAQPage', $blocks[0]['@graph'][0]['@type']);
    }

    public function test_body_h1s_become_h2s_that_keep_their_size(): void
    {
        $this->assertSame('<h2 class="h1">A</h2><h2 class="h1 big" id="x">B</h2><p>c</p>', Headings::demoteH1('<h1>A</h1><H1 class="big" id="x">B</H1><p>c</p>'));
        $this->assertSame('<p>none</p>', Headings::demoteH1('<p>none</p>'));
        $this->assertSame('', Headings::demoteH1(null));
    }

    private function blocks(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return array_map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $m[1]);
    }

    private function graph(string $html): array
    {
        $blocks = $this->blocks($html);
        $this->assertCount(1, $blocks);

        return $blocks[0]['@graph'];
    }
}
