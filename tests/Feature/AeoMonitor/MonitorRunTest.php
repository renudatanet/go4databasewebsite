<?php

namespace Tests\Feature\AeoMonitor;

use App\AeoMonitor\Models\Change;
use App\AeoMonitor\Models\Issue;
use App\AeoMonitor\Models\Run;
use App\AeoMonitor\Runs\MonitorRunner;
use Tests\AeoMonitor\SiteFixture;

/** A check run end to end: issues appear, are confirmed, resolve, come back; changes are logged. */
class MonitorRunTest extends AeoTestCase
{
    private function run_(): Run
    {
        return $this->app->make(MonitorRunner::class)->run('test');
    }

    public function test_a_healthy_site_has_no_problems_and_scores_100(): void
    {
        $run = $this->run_();

        $this->assertSame('done', $run->status, (string) $run->error);
        $this->assertSame([], Issue::pluck('title', 'subject')->all(), 'a healthy site must raise nothing');
        $this->assertSame(100, (int) $run->score);
        $this->assertSame(3, (int) $run->pages_checked);
    }

    public function test_a_critical_problem_counts_at_once_and_resolves_when_fixed(): void
    {
        $this->site->set(SiteFixture::BASE . '/pricing', SiteFixture::page('/pricing', ['robots' => 'noindex, follow']));
        $run = $this->run_();

        $issue = Issue::where('check_key', 'indexability')->sole();
        $this->assertSame('critical', $issue->severity);
        $this->assertSame('/pricing', $issue->page);
        $this->assertNotSame('', $issue->why);
        $this->assertNotSame('', $issue->how);
        $this->assertSame(1, (int) $run->critical);
        $this->assertLessThan(100, (int) $run->score);

        $this->site->set(SiteFixture::BASE . '/pricing', SiteFixture::page('/pricing'));
        $second = $this->run_();
        $this->assertSame('resolved', $issue->fresh()->status);
        $this->assertSame(1, (int) $second->resolved_issues);
        $this->assertSame(100, (int) $second->score);

        $this->site->set(SiteFixture::BASE . '/pricing', SiteFixture::page('/pricing', ['robots' => 'noindex']));
        $this->run_();
        $this->assertSame('open', $issue->fresh()->status);
        $this->assertSame(1, (int) $issue->fresh()->reopened);
    }

    public function test_a_warning_counts_only_after_two_runs_in_a_row(): void
    {
        $this->site->set(SiteFixture::BASE . '/about', SiteFixture::page('/about', ['h1' => null]));
        $first = $this->run_();
        $issue = Issue::where('check_key', 'headings')->sole();
        $this->assertSame(1, (int) $issue->streak);
        $this->assertSame(0, (int) $first->warning + (int) $first->critical, 'not counted after one run');

        $second = $this->run_();
        $this->assertSame(2, (int) $issue->fresh()->streak);
        $this->assertSame(1, (int) $second->warning + (int) $second->critical);
    }

    public function test_a_page_that_fails_to_load_does_not_resolve_its_other_problems(): void
    {
        $this->site->set(SiteFixture::BASE . '/about', SiteFixture::page('/about', ['h1' => null]));
        $this->run_();
        $this->site->fail(SiteFixture::BASE . '/about');
        $this->run_();

        $this->assertSame('open', Issue::where('check_key', 'headings')->sole()->status);
        $this->assertTrue(Issue::where('check_key', 'reachability')->where('page', '/about')->exists());
    }

    public function test_changes_between_runs_are_logged_per_field(): void
    {
        $this->run_();
        $this->assertSame(0, Change::count(), 'the first run only records how pages look');

        $this->site->set(SiteFixture::BASE . '/about', SiteFixture::page('/about', ['title' => 'About Go4Database: our data, our team, our story']));
        $run = $this->run_();

        $change = Change::sole();
        $this->assertSame('/about', $change->path);
        $this->assertSame('title', $change->field);
        $this->assertStringContainsString('our story', (string) $change->new_value);
        $this->assertSame(1, (int) $run->changes);
    }

    public function test_muted_problems_leave_the_score(): void
    {
        $this->site->set(SiteFixture::BASE . '/pricing', SiteFixture::page('/pricing', ['robots' => 'noindex']));
        $this->run_();
        Issue::where('check_key', 'indexability')->update(['muted_at' => now(), 'muted_reason' => 'test']);

        $this->assertSame(100, (int) $this->run_()->score);
    }

    public function test_only_one_run_at_a_time(): void
    {
        $lock = cache()->lock('aeo-monitor-run', 60);
        $lock->get();
        try {
            $this->assertNull($this->app->make(MonitorRunner::class)->run('test'));
        } finally {
            $lock->release();
        }
    }
}
