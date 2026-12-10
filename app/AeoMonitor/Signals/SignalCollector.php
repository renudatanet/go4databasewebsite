<?php

namespace App\AeoMonitor\Signals;

use App\AeoMonitor\Models\Signal;
use App\AeoMonitor\Support\MonitorSettings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Collects the day-by-day signals into aeo_signals. Each source is optional
 * and independent: one that is not set up is skipped, one that fails records
 * its error in the status shown on the Signals screen, the others still run.
 */
final class SignalCollector
{
    private const STATUS_KEY = 'signals_status';
    /** GA4 and Search Console revise recent days, so the last days are fetched again each time. */
    private const LOOKBACK_DAYS = 10;

    /** @param array<string, string> $referrers */
    public function __construct(
        private MonitorSettings $settings,
        private CrawlerLogReader $logReader,
        private Cache $cache,
        private array $referrers,
    ) {
    }

    /** @return array<string, array{ok: bool, message: string, at: string}> */
    public function collect(): array
    {
        $lock = $this->cache->lock('aeo-signals-run', 900);
        if (!$lock->get()) {
            return $this->status();
        }
        try {
            return $this->collectAll();
        } finally {
            $lock->release();
        }
    }

    /** @return array<string, array{ok: bool, message: string, at: string}> */
    private function collectAll(): array
    {
        $now = CarbonImmutable::now();
        $status = $this->status();
        foreach (['crawler' => fn () => $this->crawler(), 'ga4' => fn () => $this->ga4($now), 'gsc' => fn () => $this->gsc($now)] as $source => $collect) {
            try {
                $message = $collect();
                if ($message === null) {
                    unset($status[$source]);
                    continue;
                }
                $status[$source] = ['ok' => true, 'message' => $message, 'at' => $now->toDateTimeString()];
            } catch (Throwable $e) {
                $status[$source] = ['ok' => false, 'message' => mb_strimwidth($e->getMessage(), 0, 300, '…'), 'at' => $now->toDateTimeString()];
            }
        }
        $this->settings->set(self::STATUS_KEY, json_encode($status));

        return $status;
    }

    /** @return array<string, array{ok: bool, message: string, at: string}> */
    public function status(): array
    {
        return json_decode((string) $this->settings->get(self::STATUS_KEY, '{}'), true) ?: [];
    }

    private function crawler(): ?string
    {
        $path = $this->settings->accessLogPath();
        if ($path === null) {
            return null;
        }
        if ((glob($path) ?: []) === []) {
            throw new \RuntimeException("No readable log file matches {$path}.");
        }
        ['counts' => $counts, 'positions' => $positions] = $this->logReader->read($path);
        $hits = 0;
        DB::transaction(function () use ($counts, &$hits) {
            foreach ($counts as $day => $bots) {
                foreach ($bots as $bot => $n) {
                    $hits += $n;
                    $signal = Signal::firstOrNew(['day' => $day, 'source' => 'crawler', 'name' => $bot]);
                    $signal->value = (int) $signal->value + $n; // the log is read incrementally
                    $signal->save();
                }
            }
        });
        $this->logReader->remember($positions); // only once the counts are saved

        return "{$hits} new crawler hits read.";
    }

    private function ga4(CarbonImmutable $now): ?string
    {
        $property = $this->settings->ga4Property();
        $credentials = $this->settings->secret('google_credentials');
        if ($property === null || $credentials === null) {
            return null;
        }
        $client = new Ga4Client(new GoogleServiceAccount($credentials, $this->cache), $property, $this->referrers);
        $from = $now->subDays(self::LOOKBACK_DAYS)->startOfDay();
        $rows = $client->aiSessions($from, $now);
        $this->replace('ga4', $from, $now, $rows);

        return array_sum(array_map('array_sum', $rows)) . ' AI-referred sessions in the last ' . self::LOOKBACK_DAYS . ' days.';
    }

    private function gsc(CarbonImmutable $now): ?string
    {
        $site = $this->settings->searchConsoleSite();
        $credentials = $this->settings->secret('google_credentials');
        if ($site === null || $credentials === null) {
            return null;
        }
        $client = new SearchConsoleClient(new GoogleServiceAccount($credentials, $this->cache), $site);
        $from = $now->subDays(self::LOOKBACK_DAYS + 3)->startOfDay(); // Search Console lags ~2-3 days
        $daily = $client->daily($from, $now);
        $this->replace('gsc', $from, $now, $daily);

        return array_sum(array_column($daily, 'clicks')) . ' search clicks in the last ' . (self::LOOKBACK_DAYS + 3) . ' days.';
    }

    /** @param array<string, array<string, int>> $rows day => name => value; replaces those days of that source. */
    private function replace(string $source, CarbonImmutable $from, CarbonImmutable $to, array $rows): void
    {
        DB::transaction(function () use ($source, $from, $to, $rows) {
            Signal::where('source', $source)->whereBetween('day', [$from->toDateString(), $to->toDateString()])->delete();
            $now = CarbonImmutable::now();
            $insert = [];
            foreach ($rows as $day => $values) {
                foreach ($values as $name => $value) {
                    $insert[] = ['day' => $day, 'source' => $source, 'name' => mb_substr((string) $name, 0, 80), 'value' => max(0, (int) $value), 'created_at' => $now, 'updated_at' => $now];
                }
            }
            foreach (array_chunk($insert, 500) as $chunk) {
                Signal::insert($chunk);
            }
        });
    }
}
