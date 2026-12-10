<?php

namespace App\AeoMonitor\Signals;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Clicks and impressions per day from Search Console (read-only). */
final class SearchConsoleClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    public function __construct(private GoogleServiceAccount $account, private string $site)
    {
    }

    /** @return array<string, array{clicks: int, impressions: int}> day => numbers */
    public function daily(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $response = Http::withToken($this->account->token(self::SCOPE))->timeout(30)
            ->post('https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($this->site) . '/searchAnalytics/query', [
                'startDate' => $from->toDateString(),
                'endDate' => $to->toDateString(),
                'dimensions' => ['date'],
                'rowLimit' => 1000,
            ]);
        if (!$response->successful()) {
            throw new RuntimeException('Search Console: ' . ($response->json('error.message') ?? 'HTTP ' . $response->status()));
        }
        $out = [];
        foreach ((array) $response->json('rows', []) as $row) {
            $day = $row['keys'][0] ?? null;
            if (is_string($day) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
                $out[$day] = ['clicks' => (int) round($row['clicks'] ?? 0), 'impressions' => (int) round($row['impressions'] ?? 0)];
            }
        }

        return $out;
    }
}
