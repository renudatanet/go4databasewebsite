<?php

namespace App\AeoMonitor\Signals;

use App\AeoMonitor\Models\Signal;
use Carbon\CarbonImmutable;

/**
 * The Signals screen: four tiles (this week, last week, 8-week sparkline)
 * and a per-name table. A week more than the configured ratio below the
 * week before is flagged.
 */
final class SignalReport
{
    /**
     * @param list<string> $searchBots
     * @param list<string> $trainingBots
     */
    public function __construct(private array $searchBots, private array $trainingBots, private float $dropRatio)
    {
    }

    /** @return array{tiles: list<array{label: string, help: string, week: int, previous: int, weeks: list<int>, drop: bool, empty: bool}>, rows: array<string, list<array{name: string, week: int, previous: int}>>} */
    public function build(CarbonImmutable $today): array
    {
        $end = $today->startOfDay();
        $start = $end->subDays(8 * 7 - 1);
        $signals = Signal::whereBetween('day', [$start->toDateString(), $end->toDateString()])->get();

        $tiles = [
            $this->tile('AI search & answer bots', 'Visits from bots that fetch pages to answer people (OAI-SearchBot, ChatGPT-User, PerplexityBot, Claude-SearchBot, Googlebot…).', $signals->where('source', 'crawler')->whereIn('name', $this->searchBots), $end),
            $this->tile('AI training bots', 'Visits from bots that collect pages to train models (GPTBot, ClaudeBot, CCBot…).', $signals->where('source', 'crawler')->whereIn('name', $this->trainingBots), $end),
            $this->tile('Visits from AI assistants', 'GA4 sessions referred by ChatGPT, Perplexity, Gemini, Claude, Copilot…', $signals->where('source', 'ga4'), $end),
            $this->tile('Google search clicks', 'Search Console clicks (includes AI Overviews / AI Mode). Lags 2-3 days.', $signals->where('source', 'gsc')->where('name', 'clicks'), $end),
        ];

        $rows = [];
        foreach (['crawler' => 'Crawlers', 'ga4' => 'AI assistants (GA4)', 'gsc' => 'Search Console'] as $source => $title) {
            $bySource = $signals->where('source', $source);
            foreach ($bySource->pluck('name')->unique()->sort() as $name) {
                $named = $bySource->where('name', $name);
                $rows[$title][] = ['name' => $name, 'week' => $this->sum($named, $end->subDays(6), $end), 'previous' => $this->sum($named, $end->subDays(13), $end->subDays(7))];
            }
            if (isset($rows[$title])) {
                usort($rows[$title], fn ($a, $b) => $b['week'] <=> $a['week']);
            }
        }

        return ['tiles' => $tiles, 'rows' => $rows];
    }

    /** @param iterable<Signal> $signals */
    private function tile(string $label, string $help, $signals, CarbonImmutable $end): array
    {
        $weeks = [];
        for ($w = 7; $w >= 0; $w--) {
            $weeks[] = $this->sum($signals, $end->subDays($w * 7 + 6), $end->subDays($w * 7));
        }
        $week = $weeks[7];
        $previous = $weeks[6];

        return [
            'label' => $label, 'help' => $help, 'week' => $week, 'previous' => $previous, 'weeks' => $weeks,
            'drop' => $previous >= 20 && $week < $previous * (1 - $this->dropRatio),
            'empty' => collect($signals)->isEmpty(),
        ];
    }

    /** @param iterable<Signal> $signals */
    private function sum($signals, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $total = 0;
        foreach ($signals as $signal) {
            $day = CarbonImmutable::parse($signal->day)->startOfDay();
            if ($day->betweenIncluded($from, $to)) {
                $total += $signal->value;
            }
        }

        return $total;
    }
}
