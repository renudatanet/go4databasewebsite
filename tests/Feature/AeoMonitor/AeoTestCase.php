<?php

namespace Tests\Feature\AeoMonitor;

use App\AeoMonitor\Contracts\OptionStore;
use App\AeoMonitor\Contracts\PageFetcher;
use App\AeoMonitor\Support\ArrayOptionStore;
use App\AeoMonitor\Support\MonitorSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Tests\AeoMonitor\FakeFetcher;
use Tests\AeoMonitor\SiteFixture;
use Tests\TestCase;

/**
 * In-memory SQLite with the monitor's tables, settings in memory and a fake
 * site instead of HTTP. No test talks to the network.
 */
abstract class AeoTestCase extends TestCase
{
    protected ArrayOptionStore $options;
    protected MonitorSettings $settings;
    protected FakeFetcher $site;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'app.url' => 'http://localhost']);
        $this->artisan('migrate:fresh', ['--path' => $this->migrations(), '--force' => true]);

        $this->options = new ArrayOptionStore();
        $this->options->set('aeo_base_url', SiteFixture::BASE);
        $this->options->set('aeo_pages', implode("\n", SiteFixture::PAGES));
        $this->options->set('aeo_fact_email', SiteFixture::EMAIL);
        $this->app->instance(OptionStore::class, $this->options);
        $this->settings = new MonitorSettings($this->options);
        $this->app->instance(MonitorSettings::class, $this->settings);

        $this->site = SiteFixture::fetcher();
        $this->app->instance(PageFetcher::class, $this->site);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return list<string> */
    protected function migrations(): array
    {
        return ['app/AeoMonitor/Database/Migrations'];
    }

    protected function travelToTime(string $time): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($time));
        Carbon::setTestNow(Carbon::parse($time));
    }
}
