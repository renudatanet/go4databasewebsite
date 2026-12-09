<?php

namespace Tests\Feature\Seo;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The 2026_12_09 data fix: it changes only the exact texts it names, keeps
 * a copy of each, and puts them back on rollback.
 */
class PlaceholderTextsMigrationTest extends TestCase
{
    private const FILE = 'database/migrations/2026_12_09_000000_fix_placeholder_seo_texts.php';

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        Storage::fake('local');
        Schema::create('static_options', function (Blueprint $table) {
            $table->id();
            $table->string('option_name');
            $table->longText('option_value')->nullable();
            $table->timestamps();
        });
        foreach (['pages' => ['title', 'meta_tags', 'meta_description', 'schema_code', 'content'], 'blogs' => ['title', 'content']] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                $table->id();
                $table->string('slug')->nullable();
                foreach ($columns as $column) {
                    $table->longText($column)->nullable();
                }
            });
        }
    }

    private function migration()
    {
        return require base_path(self::FILE);
    }

    private function option(string $key): ?string
    {
        return DB::table('static_options')->where('option_name', $key)->value('option_value');
    }

    public function test_it_fixes_the_placeholders_and_leaves_edited_values_alone(): void
    {
        $orgAbout = "<script type=\"application/ld+json\">\n{\n  \"@context\": \"https://schema.org\",\n  \"@type\": \"Organization\",\n  \"name\": \"About\",\n  \"url\": \"https://www.go4database.com/\"\n}\n</script>";
        DB::table('static_options')->insert([
            ['option_name' => 'about_page_en_US_meta_description', 'option_value' => 'About Us Description'],
            ['option_name' => 'about_page_en_US_schema_code', 'option_value' => $orgAbout],
            ['option_name' => 'ev_en_US_meta_title', 'option_value' => 'CRM Software Examples: Verify Emails Before Sending'],
            ['option_name' => 'ef_en_US_meta_title', 'option_value' => 'My own finder title'],
            ['option_name' => 'site_en_US_footer_copyright', 'option_value' => '{copy}  {2026}  All right reserved by <a href="/">Go4Database</a>'],
            ['option_name' => 'site_meta_en_US_schema_code', 'option_value' => "{\"sameAs\": [\n        \"https://www.go4database.com/\"\n      ]}"],
        ]);
        DB::table('pages')->insert([
            ['slug' => 'privacy-policy', 'title' => 'Privacy Policy', 'meta_tags' => 'Privacy Policy Title', 'meta_description' => 'Privacy Description Test', 'schema_code' => null, 'content' => '<h1>Privacy Policy</h1>'],
            ['slug' => 'gdpr-ccpa', 'title' => 'GDPR - CCPA', 'meta_tags' => null, 'meta_description' => '', 'schema_code' => null, 'content' => '<p>Write an email to info@go4database to delete personal info</p>'],
            ['slug' => 'iso', 'title' => 'ISO & SO2', 'meta_tags' => 'ISO title', 'meta_description' => 'd', 'schema_code' => null, 'content' => ''],
        ]);
        DB::table('blogs')->insert([
            ['slug' => 'apollo-io-vs-go4database', 'title' => 'x', 'content' => '<p><span>URL Slug: apollo-io-vs-go4database You can buy</span></p><h2>2. the Two Platforms.com Pricing, Plans</h2><h2>5. the Two Platforms.com: Which Platform</h2>'],
            ['slug' => 'what-is-a-data-broker', 'title' => 'x', 'content' => '<p>What is a data broker is an organization that collects</p>'],
        ]);

        ob_start();
        $this->migration()->up();
        ob_end_clean();

        $this->assertStringStartsWith('Learn about Go4Database', $this->option('about_page_en_US_meta_description'));
        $this->assertSame('', $this->option('about_page_en_US_schema_code'));
        $this->assertSame('Email Verifier: Check if an Email Address Is Real | Go4Database', $this->option('ev_en_US_meta_title'));
        $this->assertSame('My own finder title', $this->option('ef_en_US_meta_title'));
        $this->assertSame('{copy}  {year}  All rights reserved by <a href="/">Go4Database</a>', $this->option('site_en_US_footer_copyright'));
        $this->assertStringContainsString('https://www.linkedin.com/company/go4database/', $this->option('site_meta_en_US_schema_code'));
        $this->assertNotNull(json_decode($this->option('site_meta_en_US_schema_code')));

        $privacy = DB::table('pages')->where('slug', 'privacy-policy')->first();
        $this->assertSame('Privacy Policy | Go4Database', $privacy->meta_tags);
        $gdpr = DB::table('pages')->where('slug', 'gdpr-ccpa')->first();
        $this->assertSame('GDPR & CCPA | Go4Database', $gdpr->meta_tags);
        $this->assertStringContainsString('info@go4database.com to delete', $gdpr->content);
        $this->assertSame('ISO & SOC 2', DB::table('pages')->where('slug', 'iso')->value('title'));
        $this->assertSame('ISO title', DB::table('pages')->where('slug', 'iso')->value('meta_tags'));

        $this->assertSame('<p><span>You can buy</span></p><h2>2. Apollo.io vs Go4Database: Pricing, Plans</h2><h2>5. Apollo.io vs Go4Database: Which Platform</h2>', DB::table('blogs')->where('slug', 'apollo-io-vs-go4database')->value('content'));
        $this->assertSame('<p>A data broker is an organization that collects</p>', DB::table('blogs')->where('slug', 'what-is-a-data-broker')->value('content'));

        // Running it again changes nothing.
        ob_start();
        $this->migration()->up();
        $this->assertStringContainsString('0 value(s) changed', ob_get_clean());

        $this->migration()->down();
        $this->assertSame('About Us Description', $this->option('about_page_en_US_meta_description'));
        $this->assertSame($orgAbout, $this->option('about_page_en_US_schema_code'));
        $this->assertSame('ISO & SO2', DB::table('pages')->where('slug', 'iso')->value('title'));
        $this->assertSame('', DB::table('pages')->where('slug', 'gdpr-ccpa')->value('meta_description'));
        $this->assertStringContainsString('the Two Platforms.com', DB::table('blogs')->where('slug', 'apollo-io-vs-go4database')->value('content'));
    }

    public function test_rollback_keeps_a_value_an_admin_changed_afterwards(): void
    {
        DB::table('static_options')->insert(['option_name' => 'about_page_en_US_meta_description', 'option_value' => 'About Us Description']);
        ob_start();
        $this->migration()->up();
        ob_end_clean();
        DB::table('static_options')->update(['option_value' => 'Written by the admin later']);

        $this->migration()->down();

        $this->assertSame('Written by the admin later', $this->option('about_page_en_US_meta_description'));
    }
}
