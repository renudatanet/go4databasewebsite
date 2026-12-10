<?php

namespace Tests\Feature\AeoMonitor;

use App\AeoMonitor\Models\Signal;
use App\AeoMonitor\Signals\CrawlerLogReader;
use App\AeoMonitor\Signals\SignalCollector;
use App\AeoMonitor\Signals\SignalReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** AI crawler hits from the log, AI-referred visits from GA4, clicks from Search Console. */
class SignalsTest extends AeoTestCase
{
    private string $log;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->log = sys_get_temp_dir() . '/aeo-test-' . uniqid() . '.log';
    }

    protected function tearDown(): void
    {
        @unlink($this->log);
        parent::tearDown();
    }

    private function line(string $day, string $agent, string $path = '/'): string
    {
        return '203.0.113.9 - - [' . $day . ':06:12:01 +0000] "GET ' . $path . ' HTTP/2" 200 5120 "-" "' . $agent . "\"\n";
    }

    public function test_the_log_is_read_once_per_line_and_counts_each_bot(): void
    {
        file_put_contents($this->log,
            $this->line('09/Dec/2026', 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)')
            . $this->line('09/Dec/2026', 'Mozilla/5.0 (compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot)')
            . $this->line('10/Dec/2026', 'Mozilla/5.0 (Macintosh) Safari/605.1.15 Applebot-Extended/0.1')
            . $this->line('10/Dec/2026', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Chrome/130 Safari/537.36')
            . '203.0.113.9 - - [10/Dec/2026:06:12:01 +0000] "GET / HTTP/2" 200 5120 "-" "ClaudeBot/1.0"'); // still being written: no newline
        $this->options->set('aeo_log_path', $this->log);
        $collector = $this->app->make(SignalCollector::class);

        $status = $collector->collect();
        $this->assertTrue($status['crawler']['ok'], $status['crawler']['message']);
        $this->assertSame(['GPTBot' => 1, 'OAI-SearchBot' => 1], Signal::where('day', '2026-12-09')->pluck('value', 'name')->all());
        $this->assertSame(['Applebot-Extended' => 1], Signal::where('day', '2026-12-10')->pluck('value', 'name')->all(), 'longest token wins; humans not counted');

        file_put_contents($this->log, "\n" . $this->line('10/Dec/2026', 'Mozilla/5.0 (compatible; ClaudeBot/1.0)'), FILE_APPEND);
        $collector->collect();
        $this->assertSame(1, (int) Signal::where('day', '2026-12-09')->where('name', 'GPTBot')->value('value'), 'old lines not counted twice');
        $this->assertSame(2, (int) Signal::where('day', '2026-12-10')->where('name', 'ClaudeBot')->value('value'), 'the finished line, then the new one');
    }

    public function test_a_rotated_log_is_read_from_the_start(): void
    {
        $this->options->set('aeo_log_path', $this->log);
        file_put_contents($this->log, str_repeat($this->line('08/Dec/2026', 'PerplexityBot/1.0'), 5));
        $this->app->make(SignalCollector::class)->collect();
        file_put_contents($this->log, $this->line('09/Dec/2026', 'PerplexityBot/1.0')); // truncated in place

        $this->app->make(SignalCollector::class)->collect();
        $this->assertSame(1, (int) Signal::where('day', '2026-12-09')->value('value'));
    }

    public function test_ga4_and_search_console_numbers_are_stored_by_day(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $this->settings->setSecret('google_credentials', json_encode(['type' => 'service_account', 'client_email' => 'monitor@proj.iam.gserviceaccount.com', 'private_key' => $pem]));
        $this->options->set('aeo_ga4_property', '123456');
        $this->options->set('aeo_gsc_site', 'https://www.example-site.test/');
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'analyticsdata.googleapis.com/*' => Http::response(['rows' => [
                ['dimensionValues' => [['value' => '20261209'], ['value' => 'chatgpt.com']], 'metricValues' => [['value' => '7']]],
                ['dimensionValues' => [['value' => '20261209'], ['value' => 'perplexity.ai']], 'metricValues' => [['value' => '2']]],
            ]]),
            'www.googleapis.com/webmasters/*' => Http::response(['rows' => [['keys' => ['2026-12-08'], 'clicks' => 41, 'impressions' => 1900]]]),
        ]);

        $status = $this->app->make(SignalCollector::class)->collect();

        $this->assertTrue($status['ga4']['ok'], $status['ga4']['message']);
        $this->assertTrue($status['gsc']['ok'], $status['gsc']['message']);
        $this->assertSame(['ChatGPT' => 7, 'Perplexity' => 2], Signal::where('source', 'ga4')->pluck('value', 'name')->all());
        $this->assertSame(41, (int) Signal::where('source', 'gsc')->where('name', 'clicks')->value('value'));
        Http::assertSent(function (Request $r) {
            if (!str_contains($r->url(), 'oauth2')) {
                return false;
            }
            [$header, $claims] = array_map(fn ($p) => json_decode(base64_decode(strtr($p, '-_', '+/')), true), array_slice(explode('.', $r->data()['assertion']), 0, 2));

            return $header['alg'] === 'RS256' && $claims['iss'] === 'monitor@proj.iam.gserviceaccount.com' && str_contains($claims['scope'], 'readonly');
        });
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'sites/https%3A%2F%2Fwww.example-site.test%2F/searchAnalytics'));
    }

    public function test_one_failing_source_does_not_stop_the_others(): void
    {
        $this->options->set('aeo_log_path', $this->log);
        file_put_contents($this->log, $this->line('09/Dec/2026', 'GPTBot/1.2'));
        $this->settings->setSecret('google_credentials', '{"type":"service_account","client_email":"x@y","private_key":"not a key"}');
        $this->options->set('aeo_ga4_property', '123');
        Http::fake();

        $status = $this->app->make(SignalCollector::class)->collect();

        $this->assertFalse($status['ga4']['ok']);
        $this->assertTrue($status['crawler']['ok']);
        $this->assertSame(1, Signal::where('source', 'crawler')->count());
    }

    public function test_report_flags_a_big_weekly_drop(): void
    {
        $today = CarbonImmutable::parse('2026-12-10');
        foreach (range(0, 13) as $d) {
            Signal::create(['day' => $today->subDays($d)->toDateString(), 'source' => 'ga4', 'name' => 'ChatGPT', 'value' => $d < 7 ? 2 : 10]);
        }

        $tiles = collect($this->app->make(SignalReport::class)->build($today)['tiles'])->keyBy('label');

        $this->assertSame(14, $tiles['Visits from AI assistants']['week']);
        $this->assertSame(70, $tiles['Visits from AI assistants']['previous']);
        $this->assertTrue($tiles['Visits from AI assistants']['drop']);
        $this->assertTrue($tiles['AI training bots']['empty']);
    }

    public function test_bot_detection_reads_only_the_user_agent(): void
    {
        $reader = $this->app->make(CrawlerLogReader::class);
        $this->assertNull($reader->botIn('1.2.3.4 - - [09/Dec/2026:00:00:00 +0000] "GET /?q=GPTBot HTTP/1.1" 200 1 "https://x.test/GPTBot" "Mozilla/5.0 Chrome"'));
        $this->assertSame('ChatGPT-User', $reader->botIn('1.2.3.4 - - [09/Dec/2026:00:00:00 +0000] "GET / HTTP/1.1" 200 1 "-" "Mozilla/5.0 AppleWebKit/537.36; compatible; ChatGPT-User/1.0; +https://openai.com/bot"'));
    }
}
