<?php

namespace Tests\Feature\AeoMonitor;

use App\AeoMonitor\Fixes\FixException;
use App\AeoMonitor\Fixes\FixService;
use App\AeoMonitor\Models\Issue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tester: fix and undo edge cases. */
class TesterFixesTest extends AeoTestCase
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
            $table->text('content')->nullable();
            $table->timestamps();
        });
        $this->pageId = DB::table('pages')->insertGetId(['title' => 'Data Policy', 'slug' => 'data-policy', 'meta_tags' => null, 'meta_description' => null, 'content' => 'body']);
    }

    protected function tearDown(): void
    {
        $GLOBALS['__g4_static_options'] = [];
        parent::tearDown();
    }

    private function issue(string $field, array $context = []): Issue
    {
        return Issue::create([
            'fingerprint' => hash('sha256', $field . json_encode($context)), 'check_key' => 'meta-text', 'subject' => $field . '-missing',
            'severity' => 'warning', 'page' => '/data-policy', 'title' => 't', 'details' => 'x', 'why' => 'y', 'how' => 'z',
            'fix_key' => 'meta-text', 'fix_context' => ['field' => $field] + $context,
        ]);
    }

    public function test_undo_of_a_fix_on_an_empty_field_restores_null(): void
    {
        $fixes = $this->app->make(FixService::class);
        $fix = $fixes->apply($this->issue('title'), 'Data Policy | Go4Database', '', 1);
        $fixes->undo($fix, 1);

        $this->assertNull(DB::table('pages')->where('id', $this->pageId)->value('meta_tags'), 'BUG (low): undo wrote "" where the field was NULL (not an exact restore)');
    }

    public function test_a_forged_field_in_fix_context_cannot_reach_another_column(): void
    {
        foreach (['content', 'slug', 'title '] as $field) {
            $this->assertNull($this->app->make(FixService::class)->targetFor($this->issue($field)), $field);
        }
        $this->expectException(FixException::class);
        $this->app->make(FixService::class)->apply($this->issue('content', ['x' => 1]), 'evil', 'body', 1);
    }

    public function test_the_shown_value_must_match_including_inner_whitespace(): void
    {
        DB::table('pages')->where('id', $this->pageId)->update(['meta_tags' => 'Old  title']);
        $this->expectException(FixException::class);
        $this->app->make(FixService::class)->apply($this->issue('title'), 'New title for the page', 'Old title', 1);
    }
}
