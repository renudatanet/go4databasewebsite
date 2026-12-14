<?php

namespace Tests\Feature\Seo;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** 2026_12_14: dead links in posts and FAQ answers, and putting them back. */
class DeadLinksMigrationTest extends TestCase
{
    private const POST = '<p>"Quotes" &amp; <a href="https://www.go4database.com/b2b/sales-and-marketing-directors-list" rel="noopener">directors</a>'
        . ' <a href=\'/blog/salesforce-vs-zoho-crm-2\'>Zoho</a> <a href="https://www.go4database.com/database" target="_blank">dirs</a>'
        . ' <a href="https://www.go4database.com/database-affiliate">keep</a> <a href="https://other.com/database">keep</a>'
        . ' <a class="x" href="https://www.go4database.com/blog/go4database-vs-mailchimp" target="_blank"><span>Versus</span></a> <a href="/about">a</a>'
        . ' <a href="https://www.go4database.com/pricing?utm_source=BlogPage&amp;utm_medium=Internal&amp;utm_campaign=app_login">plans</a></p>';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        Schema::create('blogs', function (Blueprint $table) {
            $table->id();
            $table->longText('content')->nullable();
            $table->timestamps();
        });
        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->longText('description')->nullable();
            $table->timestamps();
        });
        DB::table('blogs')->insert([['content' => self::POST], ['content' => '<p>/database</p>'], ['content' => null]]);
        DB::table('faqs')->insert(['description' => '<a href="https://www.go4database.com/price-plan" target="_blank"><b>pricing page</b></a>']);
    }

    private function migration()
    {
        return require database_path('migrations/2026_12_14_100000_fix_dead_internal_links.php');
    }

    private function run_up(): string
    {
        ob_start();
        $this->migration()->up();

        return ob_get_clean();
    }

    public function test_only_the_dead_addresses_change(): void
    {
        $this->assertStringContainsString('link-fix: 6 link(s) in 2 text(s)', $this->run_up());

        $this->assertSame('<p>"Quotes" &amp; <a href="https://www.go4database.com/list/business/sales-marketing-director" rel="noopener">directors</a>'
            . ' <a href=\'/blog/salesforce-vs-zoho-crm\'>Zoho</a> <a href="https://www.go4database.com/list" target="_blank">dirs</a>'
            . ' <a href="https://www.go4database.com/database-affiliate">keep</a> <a href="https://other.com/database">keep</a>'
            . ' <span>Versus</span> <a href="/about">a</a>'
            . ' <a href="https://www.go4database.com/pricing">plans</a></p>', DB::table('blogs')->where('id', 1)->value('content'));
        $this->assertSame('<p>/database</p>', DB::table('blogs')->where('id', 2)->value('content'));
        $this->assertSame('<a href="https://www.go4database.com/pricing" target="_blank"><b>pricing page</b></a>', DB::table('faqs')->value('description'));
        $this->assertStringContainsString('link-fix: 0 link(s)', $this->run_up());
    }

    public function test_rollback_restores_what_nobody_edited_since(): void
    {
        $this->run_up();
        DB::table('faqs')->update(['description' => 'edited by an admin']);
        $this->migration()->down();

        $this->assertSame(self::POST, DB::table('blogs')->where('id', 1)->value('content'));
        $this->assertSame('edited by an admin', DB::table('faqs')->value('description'));
    }
}
