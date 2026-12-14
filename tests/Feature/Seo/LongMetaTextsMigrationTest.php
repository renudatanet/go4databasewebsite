<?php

namespace Tests\Feature\Seo;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The 2026_12_10 data fix: shortens the four long meta texts only while they
 * hold the expected value, and rolls back cleanly.
 */
class LongMetaTextsMigrationTest extends TestCase
{
    private const FILE = 'database/migrations/2026_12_10_100000_shorten_long_meta_texts.php';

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
    }

    private function migration()
    {
        return require base_path(self::FILE);
    }

    private function option(string $key): ?string
    {
        return DB::table('static_options')->where('option_name', $key)->value('option_value');
    }

    public function test_new_texts_fit_the_limits(): void
    {
        foreach ($this->migration()::TEXTS as [$key, , $new]) {
            $max = str_ends_with($key, '_meta_title') ? 65 : 160;
            $this->assertLessThanOrEqual($max, mb_strlen($new), $key);
            $this->assertGreaterThanOrEqual(15, mb_strlen($new), $key);
        }
    }

    public function test_it_shortens_expected_texts_leaves_edited_ones_and_rolls_back(): void
    {
        [$about, $ev] = [$this->migration()::TEXTS[0], $this->migration()::TEXTS[1]];
        DB::table('static_options')->insert([
            ['option_name' => $about[0], 'option_value' => $about[1]],
            ['option_name' => $ev[0], 'option_value' => 'An admin wrote this one'],
            ['option_name' => 'working_page_en_US_meta_title', 'option_value' => ''],
        ]);

        ob_start();
        $this->migration()->up();
        ob_end_clean();

        $this->assertSame($about[2], $this->option($about[0]));
        $this->assertSame('An admin wrote this one', $this->option($ev[0]));
        $this->assertSame('Working at Go4Database | Careers and Culture', $this->option('working_page_en_US_meta_title'));
        $this->assertSame('Go4Database Affiliate Program', $this->option('af_en_US_meta_title'));

        // Running again changes nothing more.
        ob_start();
        $this->migration()->up();
        $second = ob_get_clean();
        $this->assertStringContainsString('0 value(s) changed', $second);

        $this->migration()->down();
        $this->assertSame($about[1], $this->option($about[0]));
        $this->assertSame('', $this->option('working_page_en_US_meta_title'));
        $this->assertNull($this->option('af_en_US_meta_title'));
        $this->assertSame('An admin wrote this one', $this->option($ev[0]));
    }
}
