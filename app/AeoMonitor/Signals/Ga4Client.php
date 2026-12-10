<?php

namespace App\AeoMonitor\Signals;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Sessions referred by AI assistants per day, from the GA4 Data API (read-only). */
final class Ga4Client
{
    public const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

    /** @param array<string, string> $referrers host => assistant name */
    public function __construct(private GoogleServiceAccount $account, private string $property, private array $referrers)
    {
    }

    /** @return array<string, array<string, int>> day => assistant => sessions */
    public function aiSessions(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $hosts = array_map(fn ($h) => preg_quote($h, ''), array_keys($this->referrers));
        $body = [
            'dateRanges' => [['startDate' => $from->toDateString(), 'endDate' => $to->toDateString()]],
            'dimensions' => [['name' => 'date'], ['name' => 'sessionSource']],
            'metrics' => [['name' => 'sessions']],
            'dimensionFilter' => ['filter' => ['fieldName' => 'sessionSource', 'stringFilter' => ['matchType' => 'FULL_REGEXP', 'value' => '(' . implode('|', $hosts) . ')']]],
            'limit' => 10000,
        ];
        $response = Http::withToken($this->account->token(self::SCOPE))->timeout(30)
            ->post("https://analyticsdata.googleapis.com/v1beta/properties/{$this->property}:runReport", $body);
        if (!$response->successful()) {
            throw new RuntimeException('GA4: ' . ($response->json('error.message') ?? 'HTTP ' . $response->status()));
        }

        $out = [];
        foreach ((array) $response->json('rows', []) as $row) {
            $date = $row['dimensionValues'][0]['value'] ?? '';
            $source = strtolower($row['dimensionValues'][1]['value'] ?? '');
            $name = $this->referrers[$source] ?? null;
            if ($name === null || !preg_match('/^\d{8}$/', $date)) {
                continue;
            }
            $day = substr($date, 0, 4) . '-' . substr($date, 4, 2) . '-' . substr($date, 6, 2);
            $out[$day][$name] = ($out[$day][$name] ?? 0) + (int) ($row['metricValues'][0]['value'] ?? 0);
        }

        return $out;
    }
}
