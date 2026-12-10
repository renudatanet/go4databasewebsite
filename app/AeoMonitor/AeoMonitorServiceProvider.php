<?php

namespace App\AeoMonitor;

use App\AeoMonitor\Answers\AnswerTracker;
use App\AeoMonitor\Answers\EngineFactory;
use App\AeoMonitor\Checks\CanonicalCheck;
use App\AeoMonitor\Checks\ClaimsCheck;
use App\AeoMonitor\Checks\CompanyFactsCheck;
use App\AeoMonitor\Checks\DocumentCheck;
use App\AeoMonitor\Checks\HeadingCheck;
use App\AeoMonitor\Checks\IndexabilityCheck;
use App\AeoMonitor\Checks\LlmsTxtCheck;
use App\AeoMonitor\Checks\MetaTextCheck;
use App\AeoMonitor\Checks\OrganizationCheck;
use App\AeoMonitor\Checks\PricingCheck;
use App\AeoMonitor\Checks\ReachabilityCheck;
use App\AeoMonitor\Checks\ReviewMarkupCheck;
use App\AeoMonitor\Checks\RobotsCheck;
use App\AeoMonitor\Checks\SitemapCheck;
use App\AeoMonitor\Checks\SocialTagsCheck;
use App\AeoMonitor\Checks\StructuredDataCheck;
use App\AeoMonitor\Checks\ThinContentCheck;
use App\AeoMonitor\Console\CollectSignals;
use App\AeoMonitor\Console\RunAnswerTracking;
use App\AeoMonitor\Console\RunChecks;
use App\AeoMonitor\Contracts\OptionStore;
use App\AeoMonitor\Contracts\PageFetcher;
use App\AeoMonitor\Crawl\HttpPageFetcher;
use App\AeoMonitor\Fixes\PageSources;
use App\AeoMonitor\Runs\ChangeLog;
use App\AeoMonitor\Runs\MonitorRunner;
use App\AeoMonitor\Runs\Score;
use App\AeoMonitor\Signals\CrawlerLogReader;
use App\AeoMonitor\Signals\SignalCollector;
use App\AeoMonitor\Signals\SignalReport;
use App\AeoMonitor\Support\MonitorSettings;
use App\AeoMonitor\Support\StaticOptionStore;
use App\Helpers\LanguageHelper;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * The AEO / GEO Monitor's composition root: bindings, the list of checks,
 * routes, views, migrations, commands and schedule. Nothing outside
 * app/AeoMonitor needs to know how the module is put together.
 */
final class AeoMonitorServiceProvider extends ServiceProvider
{
    /** Every check, in the order they appear in the admin. Add a new check here. */
    public const CHECKS = [
        ReachabilityCheck::class, IndexabilityCheck::class, RobotsCheck::class, DocumentCheck::class,
        MetaTextCheck::class, HeadingCheck::class, CanonicalCheck::class, StructuredDataCheck::class,
        OrganizationCheck::class, CompanyFactsCheck::class, ReviewMarkupCheck::class, ClaimsCheck::class,
        PricingCheck::class, ThinContentCheck::class, SocialTagsCheck::class, SitemapCheck::class, LlmsTxtCheck::class,
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/config.php', 'aeo-monitor');

        $this->app->singleton(OptionStore::class, StaticOptionStore::class);
        $this->app->singleton(MonitorSettings::class);

        $this->app->bind(PageFetcher::class, fn (Application $app) => new HttpPageFetcher(
            $app['config']['aeo-monitor.http.user_agent'],
            $app['config']['aeo-monitor.http.timeout'],
            $app['config']['aeo-monitor.http.concurrency'],
            $app['config']['aeo-monitor.http.max_body_bytes'],
        ));

        $config = fn (string $key) => $this->app['config']['aeo-monitor.' . $key];
        $this->app->bind(MetaTextCheck::class, fn () => new MetaTextCheck($config('placeholder_patterns')));
        $this->app->bind(StructuredDataCheck::class, fn () => new StructuredDataCheck($config('expected_schema')));
        $this->app->bind(ClaimsCheck::class, fn () => new ClaimsCheck($config('claim_patterns')));
        $this->app->bind(ThinContentCheck::class, fn () => new ThinContentCheck($config('thin_content')));
        $this->app->bind(RobotsCheck::class, fn () => new RobotsCheck($config('ai_bots')));
        $this->app->bind(ChangeLog::class, fn () => new ChangeLog($config('change_fields')));
        $this->app->bind(Score::class, fn () => new Score($config('score_weights')));

        $this->app->singleton(PageSources::class, fn (Application $app) => new PageSources(
            $app->make(\App\SitePages\PageRegistry::class),
            $app->make(\App\SitePages\PageSeo::class),
            self::defaultLanguage(),
        ));

        $this->app->bind(MonitorRunner::class, fn (Application $app) => new MonitorRunner(
            $app->make(\App\AeoMonitor\Crawl\SnapshotBuilder::class),
            array_map(fn (string $class) => $app->make($class), self::CHECKS),
            $app->make(\App\AeoMonitor\Runs\IssueBook::class),
            $app->make(ChangeLog::class),
            $app->make(Score::class),
            $app->make(\App\AeoMonitor\Runs\Alerter::class),
            $app['cache.store'],
            $config('confirm_after_runs'),
            $config('retention_days'),
        ));

        $this->registerAnswers();
        $this->registerSignals();
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/Database/Migrations');
        $this->loadViewsFrom(__DIR__ . '/resources/views', 'aeo-monitor');
        $this->loadRoutesFrom(__DIR__ . '/routes.php');

        if ($this->app->runningInConsole()) {
            $this->commands([RunChecks::class, RunAnswerTracking::class, CollectSignals::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            // withoutOverlapping(180): a crashed run frees its slot after 3 hours, not the default 24.
            $schedule->command('aeo:check')->dailyAt('06:10')->withoutOverlapping(180)->runInBackground();
            $schedule->command('aeo:signals')->dailyAt('05:40')->withoutOverlapping(180)->runInBackground();
            // Runs daily but only asks the assistants when a round is due (Settings > frequency).
            $schedule->command('aeo:answers')->dailyAt('07:05')->withoutOverlapping(180)->runInBackground();
        });
    }

    private function registerAnswers(): void
    {
        $this->app->bind(EngineFactory::class, fn (Application $app) => new EngineFactory(
            $app->make(MonitorSettings::class),
            (int) $app['config']['aeo-monitor.answers.timeout'],
        ));
        $this->app->bind(AnswerTracker::class, fn (Application $app) => new AnswerTracker(
            $app->make(EngineFactory::class),
            $app->make(MonitorSettings::class),
            $app['cache.store'],
            $app['config']['aeo-monitor.answers.estimated_cost_usd'],
        ));
    }

    private function registerSignals(): void
    {
        $config = fn (string $key) => $this->app['config']['aeo-monitor.' . $key];
        $this->app->bind(CrawlerLogReader::class, fn (Application $app) => new CrawlerLogReader(
            $app->make(MonitorSettings::class),
            array_merge($config('ai_bots.search'), $config('ai_bots.training')),
            (int) $config('signals.max_log_bytes'),
        ));
        $this->app->bind(SignalCollector::class, fn (Application $app) => new SignalCollector(
            $app->make(MonitorSettings::class),
            $app->make(CrawlerLogReader::class),
            $app['cache.store'],
            $config('signals.ai_referrers'),
        ));
        $this->app->bind(SignalReport::class, fn () => new SignalReport(
            $config('ai_bots.search'),
            $config('ai_bots.training'),
            (float) $config('signals.drop_warning_ratio'),
        ));
    }

    /** The site's default language slug (e.g. en_US); en_US when the table is not there (tests, fresh installs). */
    private static function defaultLanguage(): string
    {
        try {
            return (string) (LanguageHelper::default_slug() ?: 'en_US');
        } catch (Throwable) {
            return 'en_US';
        }
    }
}
