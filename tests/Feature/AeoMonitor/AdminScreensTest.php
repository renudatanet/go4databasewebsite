<?php

namespace Tests\Feature\AeoMonitor;

use App\Admin;
use App\AeoMonitor\Contracts\PageFetcher;
use App\AeoMonitor\Models\Answer;
use App\AeoMonitor\Models\AnswerRun;
use App\AeoMonitor\Models\Issue;
use App\AeoMonitor\Models\Question;
use App\AeoMonitor\Models\Run;
use App\AeoMonitor\Support\MonitorSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\AeoMonitor\SiteFixture;
use Tests\TestCase;

/**
 * Admin > AEO Monitor with the real settings table. Each test runs in its own
 * process: routes/web.php loads the admin routes with require_once.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class AdminScreensTest extends TestCase
{
    private const MIGRATIONS = [
        'database/migrations/2019_11_06_180949_create_admins_table.php',
        'database/migrations/2019_12_07_082524_create_static_options_table.php',
        'database/migrations/2019_12_13_221931_create_languages_table.php',
        'database/migrations/2020_03_29_075123_create_admin_roles_table.php',
        'database/migrations/2020_04_14_082508_create_media_uploads_table.php',
        'app/AeoMonitor/Database/Migrations',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        $GLOBALS['__g4_static_options'] = [];
        $this->artisan('migrate:fresh', ['--path' => self::MIGRATIONS, '--force' => true]);
        DB::table('languages')->insert(['name' => 'English (USA)', 'slug' => 'en_US', 'default' => 1, 'status' => 'publish']);
        update_static_option('aeo_base_url', SiteFixture::BASE);
        update_static_option('aeo_pages', implode("\n", SiteFixture::PAGES));
        $this->app->instance(PageFetcher::class, SiteFixture::fetcher());
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        $GLOBALS['__g4_static_options'] = [];
        parent::tearDown();
    }

    private function admin(array $permissions = ['aeo_monitor']): Admin
    {
        static $n = 0;
        $n++;
        $role = DB::table('admin_roles')->insertGetId(['name' => 'Tester ' . $n, 'permission' => json_encode($permissions)]);

        return Admin::forceCreate(['name' => 'Tester', 'username' => 'tester' . $n, 'email' => "tester$n@example.com", 'role' => (string) $role, 'password' => bcrypt('x')]);
    }

    public function test_every_screen_needs_the_aeo_monitor_permission(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'admin.aeo.'));
        $this->assertGreaterThan(15, $routes->count());
        foreach ($routes as $route) {
            $this->assertContains('auth:admin', $route->middleware(), $route->getName());
            $this->assertContains('adminPermissionCheck:AEO Monitor', $route->middleware(), $route->getName());
            $this->assertStringStartsWith('admin-home/aeo-monitor', $route->uri(), 'no public address: ' . $route->getName());
        }

        $this->get(route('admin.aeo.overview'))->assertRedirect();
        $this->actingAs($this->admin(['services']), 'admin')->get(route('admin.aeo.overview'))->assertRedirect(route('admin.home'));
        $this->actingAs($this->admin(['services']), 'admin')->post(route('admin.aeo.settings.update'), ['answers_enabled' => 1])->assertRedirect(route('admin.home'));
        $this->assertNull(get_static_option('aeo_answers_enabled'));
    }

    public function test_all_screens_render_empty_and_with_data(): void
    {
        $admin = $this->admin();
        $screens = ['overview', 'issues', 'changes', 'fixes', 'answers', 'questions', 'signals', 'settings'];
        foreach ($screens as $screen) {
            $this->actingAs($admin, 'admin')->get(route('admin.aeo.' . $screen))->assertOk();
        }

        // A real run, a problem and an answer, then every screen again.
        $this->artisan('aeo:check')->assertExitCode(0);
        $this->assertSame('done', Run::latest('id')->value('status'));
        $issue = Issue::create(['fingerprint' => str_repeat('a', 64), 'check_key' => 'meta-text', 'subject' => 'title-placeholder', 'severity' => 'critical',
            'page' => '/about', 'title' => 'Placeholder <title>', 'details' => 'The title is "Title".', 'why' => 'Because <script>alert(1)</script>', 'how' => 'Write one.',
            'first_seen_at' => now(), 'last_seen_at' => now()]);
        $run = AnswerRun::create(['trigger' => 'test', 'status' => 'done', 'started_at' => now(), 'answers' => 1, 'mentioned' => 1]);
        $answer = Answer::create(['run_id' => $run->id, 'question_id' => Question::first()->id, 'engine' => 'openai', 'model' => 'm',
            'answer' => 'Go4Database <img src=x onerror=alert(1)> is good.', 'citations' => [['url' => 'javascript:alert(1)', 'title' => 'bad']], 'mentioned' => true, 'facts' => 'na']);

        foreach ($screens as $screen) {
            $html = $this->actingAs($admin, 'admin')->get(route('admin.aeo.' . $screen, $screen === 'issues' ? ['status' => 'open'] : []))->assertOk()->getContent();
            $this->assertStringNotContainsString('<script>alert(1)</script>', $html, $screen);
        }
        $issues = $this->actingAs($admin, 'admin')->get(route('admin.aeo.issues'))->getContent();
        $this->assertStringContainsString('Placeholder &lt;title&gt;', $issues);
        $this->assertStringContainsString('Why it matters', $issues);

        $detail = $this->actingAs($admin, 'admin')->get(route('admin.aeo.answers.show', $answer))->assertOk()->getContent();
        $this->assertStringNotContainsString('<img src=x', $detail);
        $this->assertStringContainsString('<mark class="g4a-hit">Go4Database</mark>', $detail);
        $this->assertStringNotContainsString('href="javascript:alert', $detail, 'a cited link must be http(s)');

        $csv = $this->actingAs($admin, 'admin')->get(route('admin.aeo.answers.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Mentioned', $csv);
    }

    public function test_mute_needs_a_reason_and_unmute_restores(): void
    {
        $admin = $this->admin();
        $issue = Issue::create(['fingerprint' => str_repeat('b', 64), 'check_key' => 'content', 'subject' => 'thin', 'severity' => 'warning',
            'page' => '/about', 'title' => 'Thin', 'details' => 'd', 'why' => 'w', 'how' => 'h', 'streak' => 3]);

        $this->actingAs($admin, 'admin')->post(route('admin.aeo.issues.mute', $issue), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'admin')->post(route('admin.aeo.issues.mute', $issue), ['reason' => 'About page is short on purpose'])->assertRedirect();
        $this->assertSame('About page is short on purpose', $issue->fresh()->muted_reason);
        $this->assertSame((int) $admin->id, (int) $issue->fresh()->muted_by);

        $this->actingAs($admin, 'admin')->post(route('admin.aeo.issues.unmute', $issue))->assertRedirect();
        $this->assertNull($issue->fresh()->muted_at);
    }

    public function test_api_keys_are_stored_encrypted_and_never_shown_back(): void
    {
        $admin = $this->admin();
        $form = ['answers_frequency_days' => 7, 'answers_budget' => 15, 'answer_engines' => ['openai'], 'answers_enabled' => 1,
            'openai_key' => 'sk-proj-VERYSECRET', 'fact_email' => 'hello@example-site.test', 'pages' => "/\n/about\n/about\n"];

        $this->actingAs($admin, 'admin')->post(route('admin.aeo.settings.update'), $form)->assertRedirect()->assertSessionHasNoErrors();

        $stored = (string) get_static_option('aeo_secret_openai_key');
        $this->assertNotSame('', $stored);
        $this->assertStringNotContainsString('VERYSECRET', $stored);
        $settings = $this->app->make(MonitorSettings::class);
        $this->assertSame('sk-proj-VERYSECRET', $settings->secret('openai_key'));
        $this->assertSame(['openai'], $settings->activeEngines());
        $this->assertSame(['/', '/about'], $settings->pages());

        $html = $this->actingAs($admin, 'admin')->get(route('admin.aeo.settings'))->getContent();
        $this->assertStringNotContainsString('VERYSECRET', $html);
        $this->assertStringContainsString('key saved', $html);

        // A blank box keeps it; "remove key" clears it.
        $this->actingAs($admin, 'admin')->post(route('admin.aeo.settings.update'), ['openai_key' => ''] + $form)->assertRedirect();
        $this->assertSame('sk-proj-VERYSECRET', $settings->secret('openai_key'));
        $this->actingAs($admin, 'admin')->post(route('admin.aeo.settings.update'), ['openai_key' => '', 'clear' => ['openai_key']] + $form)->assertRedirect();
        $this->assertNull($settings->secret('openai_key'));
    }

    public function test_settings_reject_bad_values(): void
    {
        $this->actingAs($this->admin(), 'admin')->post(route('admin.aeo.settings.update'), [
            'answers_frequency_days' => 0, 'answers_budget' => -5, 'base_url' => 'javascript:alert(1)',
            'google_credentials' => '{"not":"a key"}', 'gsc_site' => 'www.example.com', 'answer_engines' => ['evil'],
            'openai_key' => 'sk-proj-NOTINSESSION', 'log_path' => '/etc/passwd', 'brand' => 'Kept',
        ])->assertSessionHasErrors(['answers_frequency_days', 'answers_budget', 'base_url', 'google_credentials', 'gsc_site', 'answer_engines.0', 'log_path'])
            ->assertSessionHasInput('brand', 'Kept')
            ->assertSessionMissing('_old_input.openai_key');
        $this->assertStringNotContainsString('NOTINSESSION', serialize(session()->all()));
        $this->actingAs($this->admin(), 'admin')->post(route('admin.aeo.settings.update'), ['answers_frequency_days' => 7, 'answers_budget' => 5, 'base_url' => 'http://169.254.169.254/'])
            ->assertSessionHasErrors('base_url');
    }

    public function test_ask_now_without_keys_sends_nothing(): void
    {
        Http::fake();
        $this->actingAs($this->admin(), 'admin')->post(route('admin.aeo.answers.run'))->assertRedirect()->assertSessionHas('type', 'warning');
        Http::assertNothingSent();
        $this->assertSame(0, AnswerRun::count());
    }

    public function test_questions_can_be_added_edited_and_switched_off(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->post(route('admin.aeo.questions.store'), ['question' => 'Best dentist email list?', 'topic' => 'Lists', 'active' => 1])->assertRedirect();
        $q = Question::where('question', 'Best dentist email list?')->sole();

        $this->actingAs($admin, 'admin')->put(route('admin.aeo.questions.update', $q), ['question' => 'Best <b>dentist</b> email list provider?', 'active' => 0])->assertRedirect();
        $this->assertSame('Best dentist email list provider?', $q->fresh()->question);
        $this->assertFalse($q->fresh()->active);

        $this->actingAs($admin, 'admin')->delete(route('admin.aeo.questions.destroy', $q))->assertRedirect();
        $this->assertNull(Question::find($q->id));
    }

    public function test_check_now_runs_after_the_page_is_sent(): void
    {
        $this->actingAs($this->admin(), 'admin')->post(route('admin.aeo.run'))->assertRedirect()->assertSessionHas('type', 'success');
        $this->assertSame('done', Run::latest('id')->value('status'), 'ran in the terminating callback');
        $this->assertSame('manual', Run::latest('id')->value('trigger'));
    }
}
