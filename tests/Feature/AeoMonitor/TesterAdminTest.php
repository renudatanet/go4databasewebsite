<?php

namespace Tests\Feature\AeoMonitor;

use App\Admin;
use App\AeoMonitor\Contracts\PageFetcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\AeoMonitor\SiteFixture;
use Tests\TestCase;

/**
 * Tester: admin screens given malformed query strings (an array where a
 * string is expected) must not answer 500.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class TesterAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        $GLOBALS['__g4_static_options'] = [];
        $this->artisan('migrate:fresh', ['--path' => [
            'database/migrations/2019_11_06_180949_create_admins_table.php',
            'database/migrations/2019_12_07_082524_create_static_options_table.php',
            'database/migrations/2019_12_13_221931_create_languages_table.php',
            'database/migrations/2020_03_29_075123_create_admin_roles_table.php',
            'database/migrations/2020_04_14_082508_create_media_uploads_table.php',
            'app/AeoMonitor/Database/Migrations',
        ], '--force' => true]);
        DB::table('languages')->insert(['name' => 'English (USA)', 'slug' => 'en_US', 'default' => 1, 'status' => 'publish']);
        update_static_option('aeo_base_url', SiteFixture::BASE);
        $this->app->instance(PageFetcher::class, SiteFixture::fetcher());
        Http::preventStrayRequests();
    }

    private function admin(): Admin
    {
        $role = DB::table('admin_roles')->insertGetId(['name' => 'T', 'permission' => json_encode(['aeo_monitor'])]);

        return Admin::forceCreate(['name' => 'T', 'username' => 't', 'email' => 't@example.com', 'role' => (string) $role, 'password' => bcrypt('x')]);
    }

    public function test_array_query_parameters_do_not_crash_the_screens(): void
    {
        $admin = $this->admin();
        $codes = [];
        $this->assertSame(200, $this->actingAs($admin, 'admin')->get('/admin-home/aeo-monitor/issues?status=open')->getStatusCode(), 'baseline');
        foreach (['/admin-home/aeo-monitor/issues?status[]=open', '/admin-home/aeo-monitor/issues?q[]=x', '/admin-home/aeo-monitor/changes?path[]=x'] as $url) {
            $codes[$url] = $this->actingAs($admin, 'admin')->get($url)->getStatusCode();
        }

        $this->assertSame([], array_filter($codes, fn ($c) => $c >= 500), 'BUG (low): array query values 500 the screen: ' . json_encode($codes));
    }
}
