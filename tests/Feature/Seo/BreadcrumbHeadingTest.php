<?php

namespace Tests\Feature\Seo;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The breadcrumb's title is the page's H1, except on a custom page whose
 * breadcrumb is switched off (hidden) and whose own content has an H1.
 */
class BreadcrumbHeadingTest extends TestCase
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

    private function crumb(string $route, ?object $page = null): string
    {
        $r = (new Route('GET', 'x', []))->name($route);
        request()->setRouteResolver(fn () => $r);
        $data = ['user_select_lang_slug' => 'en_US'];
        if ($page) {
            $data['page_post'] = $page;
        }
        $html = view('frontend.partials.breadcrumb', $data)->render();

        return preg_replace('/\s+/', ' ', $html);
    }

    public function test_a_hidden_breadcrumb_title_is_not_an_h1_when_the_content_has_one(): void
    {
        $html = $this->crumb('frontend.dynamic.page', (object) ['breadcrumb_status' => null, 'page_builder_status' => null, 'content' => '<h1>Privacy Policy</h1><p>Text</p>']);

        $this->assertStringContainsString('d-none', $html);
        $this->assertStringContainsString('<p class="page-title">', $html);
        $this->assertStringNotContainsString('<h1', $html);
    }

    public function test_a_hidden_breadcrumb_keeps_its_h1_when_the_content_has_none(): void
    {
        $html = $this->crumb('frontend.dynamic.page', (object) ['breadcrumb_status' => null, 'page_builder_status' => null, 'content' => '<h2>Section</h2>']);

        $this->assertStringContainsString('<h1 class="page-title">', $html);
    }

    public function test_a_shown_breadcrumb_title_stays_the_h1(): void
    {
        $shown = $this->crumb('frontend.dynamic.page', (object) ['breadcrumb_status' => 'on', 'page_builder_status' => null, 'content' => '<h1>Body</h1>']);
        $other = $this->crumb('frontend.about');

        $this->assertStringNotContainsString('d-none', $shown);
        $this->assertStringContainsString('<h1 class="page-title">', $shown);
        $this->assertStringContainsString('<h1 class="page-title">', $other);
    }
}
