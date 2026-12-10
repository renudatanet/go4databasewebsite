<?php

namespace Tests\Feature\AeoMonitor;

use App\AeoMonitor\Fixes\FixException;
use App\AeoMonitor\Fixes\FixService;
use App\AeoMonitor\Fixes\Targets\StaticOptionTarget;
use App\AeoMonitor\Models\Fix;
use App\AeoMonitor\Models\Issue;
use App\SitePages\PageRegistry;
use App\SitePages\PageSeo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** One-click fixes: database texts only, shown first, kept, undoable, never over someone else's edit. */
class FixServiceTest extends AeoTestCase
{
    private int $pageId;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['__g4_static_options'] = [];
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug');
            $table->text('meta_tags')->nullable();
            $table->text('meta_description')->nullable();
            $table->timestamps();
        });
        $this->pageId = DB::table('pages')->insertGetId(['title' => 'Data Policy', 'slug' => 'data-policy', 'meta_tags' => 'Title', 'meta_description' => 'Old description']);
    }

    protected function tearDown(): void
    {
        $GLOBALS['__g4_static_options'] = [];
        parent::tearDown();
    }

    private function issue(string $page = '/data-policy', string $field = 'title', ?string $fixKey = 'meta-text'): Issue
    {
        return Issue::firstOrCreate(['fingerprint' => hash('sha256', $page . $field . $fixKey)], [
            'check_key' => 'meta-text', 'subject' => $field . '-placeholder',
            'severity' => 'warning', 'page' => $page, 'title' => 'Placeholder ' . $field, 'details' => 'x', 'why' => 'y', 'how' => 'z',
            'fix_key' => $fixKey, 'fix_context' => ['field' => $field],
        ]);
    }

    private function fixes(): FixService
    {
        return $this->app->make(FixService::class);
    }

    public function test_apply_writes_the_record_and_keeps_the_old_text(): void
    {
        $fix = $this->fixes()->apply($this->issue(), '  Data Policy | <b>Go4Database</b> ', 'Title', 7);

        $this->assertSame('Data Policy | Go4Database', DB::table('pages')->where('id', $this->pageId)->value('meta_tags'), 'trimmed, tags stripped');
        $this->assertSame('Title', $fix->old_value);
        $this->assertSame(7, (int) $fix->applied_by);
        $this->assertSame('Old description', DB::table('pages')->where('id', $this->pageId)->value('meta_description'), 'only the one field');
    }

    public function test_undo_restores_exactly(): void
    {
        $fix = $this->fixes()->apply($this->issue('/data-policy', 'description'), 'A clear description of how Go4Database handles personal data.', 'Old description', 1);
        $this->fixes()->undo($fix, 2);

        $this->assertSame('Old description', DB::table('pages')->where('id', $this->pageId)->value('meta_description'));
        $this->assertNotNull($fix->fresh()->undone_at);
        $this->expectException(FixException::class);
        $this->fixes()->undo($fix->fresh(), 2);
    }

    public function test_refuses_when_the_text_changed_since_it_was_shown(): void
    {
        DB::table('pages')->where('id', $this->pageId)->update(['meta_tags' => 'Someone else edited this']);

        try {
            $this->fixes()->apply($this->issue(), 'New title for the page', 'Title', 1);
            $this->fail('should refuse');
        } catch (FixException $e) {
            $this->assertStringContainsString('changed by someone else', $e->getMessage());
        }
        $this->assertSame('Someone else edited this', DB::table('pages')->where('id', $this->pageId)->value('meta_tags'));
        $this->assertSame(0, Fix::count());
    }

    public function test_undo_refuses_to_overwrite_a_newer_edit(): void
    {
        $fix = $this->fixes()->apply($this->issue(), 'Data Policy | Go4Database', 'Title', 1);
        DB::table('pages')->where('id', $this->pageId)->update(['meta_tags' => 'Edited later by hand']);

        $this->expectException(FixException::class);
        try {
            $this->fixes()->undo($fix, 1);
        } finally {
            $this->assertSame('Edited later by hand', DB::table('pages')->where('id', $this->pageId)->value('meta_tags'));
        }
    }

    public function test_refuses_empty_too_long_and_unchanged_text(): void
    {
        foreach (['   ', str_repeat('a', 121), 'Title'] as $bad) {
            try {
                $this->fixes()->apply($this->issue(), $bad, 'Title', 1);
                $this->fail('should refuse: ' . $bad);
            } catch (FixException) {
                $this->assertSame('Title', DB::table('pages')->where('id', $this->pageId)->value('meta_tags'));
            }
        }
    }

    public function test_no_fix_for_code_issues_or_unknown_pages(): void
    {
        $this->assertNull($this->fixes()->targetFor($this->issue('/data-policy', 'title', null)), 'no fix key, no fix');
        $this->assertNull($this->fixes()->targetFor($this->issue('/not/a/page', 'title')));
        $this->assertNull($this->fixes()->targetFor($this->issue('/', 'title')), 'the homepage title lives in code + SEO settings');
        $this->expectException(FixException::class);
        $this->fixes()->apply($this->issue('/nowhere', 'title'), 'Anything', '', 1);
    }

    public function test_built_pages_fix_the_same_option_page_manage_edits(): void
    {
        $seo = $this->app->make(PageSeo::class);
        foreach ($this->app->make(PageRegistry::class)->all() as $page) {
            if (!$page->hasSeo() || !in_array('meta_description', $seo->fields($page), true)) {
                continue;
            }
            try {
                $path = '/' . trim((string) parse_url(route($page->route), PHP_URL_PATH), '/');
            } catch (\Throwable) {
                continue;
            }
            if ($path === '//') {
                continue;
            }
            $target = $this->fixes()->targetFor($this->issue($path, 'description'));
            $this->assertInstanceOf(StaticOptionTarget::class, $target, $path);
            $this->assertSame($seo->key($page, 'en_US', 'meta_description'), $target->key(), $path);

            return;
        }
        $this->markTestSkipped('no built page with an SEO description in the registry');
    }
}
