<?php

namespace App\AeoMonitor\Answers;

use App\AeoMonitor\Models\Answer;
use App\AeoMonitor\Models\AnswerRun;
use App\AeoMonitor\Models\Question;
use App\AeoMonitor\Support\MonitorSettings;
use Illuminate\Support\Collection;

/**
 * What the answers screen shows: the latest round as a question × assistant
 * grid, what got worse since the round before, and the mention rate per
 * assistant over the last rounds.
 */
final class AnswerReport
{
    /** @return array{run: ?AnswerRun, previous: ?AnswerRun, grid: array<int, array<string, Answer>>, questions: Collection, engines: list<string>, alerts: list<array{level: string, text: string}>, trend: list<array{run: AnswerRun, rates: array<string, ?float>}>} */
    public function build(): array
    {
        $runs = AnswerRun::whereIn('status', ['done', 'stopped'])->latest('started_at')->limit(12)->get();
        $run = $runs->first();
        $previous = $runs->skip(1)->first();
        $questions = Question::orderBy('sort')->orderBy('id')->get()->keyBy('id');

        $grid = $run ? $this->grid($run) : [];
        $before = $previous ? $this->grid($previous) : [];
        $present = array_unique(array_merge(...array_map('array_keys', array_values($grid ?: [[]]))));
        // In the order Settings lists them, then any engine no longer offered.
        $engines = array_values(array_merge(array_intersect(array_keys(MonitorSettings::ENGINES), $present), array_diff($present, array_keys(MonitorSettings::ENGINES))));

        return [
            'run' => $run,
            'previous' => $previous,
            'grid' => $grid,
            'questions' => $questions,
            'engines' => $engines,
            'alerts' => $this->alerts($grid, $before, $questions),
            'trend' => $runs->reverse()->values()->map(fn (AnswerRun $r) => ['run' => $r, 'rates' => $this->rates($r)])->all(),
        ];
    }

    /** @return array<int, array<string, Answer>> question id => engine => answer */
    private function grid(AnswerRun $run): array
    {
        $grid = [];
        foreach (Answer::where('run_id', $run->id)->get() as $answer) {
            $grid[$answer->question_id][$answer->engine] = $answer;
        }

        return $grid;
    }

    /** @return array<string, ?float> engine => share of answers mentioning us */
    private function rates(AnswerRun $run): array
    {
        $rates = [];
        $rows = Answer::where('run_id', $run->id)->whereNull('error')->selectRaw('engine, count(*) as n, sum(case when mentioned then 1 else 0 end) as m')->groupBy('engine')->get();
        foreach ($rows as $row) {
            $rates[$row->engine] = $row->n > 0 ? round($row->m / $row->n, 3) : null;
        }

        return $rates;
    }

    /**
     * @param array<int, array<string, Answer>> $now
     * @param array<int, array<string, Answer>> $before
     * @return list<array{level: string, text: string}>
     */
    private function alerts(array $now, array $before, Collection $questions): array
    {
        $alerts = [];
        foreach ($now as $questionId => $answers) {
            $q = '"' . mb_strimwidth((string) ($questions[$questionId]->question ?? '?'), 0, 70, '…') . '"';
            foreach ($answers as $engine => $answer) {
                $name = MonitorSettings::ENGINES[$engine] ?? $engine;
                $old = $before[$questionId][$engine] ?? null;
                if ($answer->error) {
                    continue;
                }
                if ($old && !$old->error && $old->mentioned && !$answer->mentioned) {
                    $alerts[] = ['level' => 'warning', 'text' => "{$name} no longer mentions us for {$q}."];
                }
                if (in_array($answer->facts, ['no', 'partly'], true)) {
                    $alerts[] = ['level' => 'warning', 'text' => "{$name} gets facts about us " . ($answer->facts === 'no' ? 'wrong' : 'partly wrong') . " for {$q}" . ($answer->wrong_facts ? ': ' . mb_strimwidth($answer->wrong_facts, 0, 160, '…') : '.')];
                }
                if ($old && !$old->error && $old->position === 1 && $answer->position !== null && $answer->position > 1) {
                    $first = $answer->competitors[0] ?? 'a competitor';
                    $alerts[] = ['level' => 'info', 'text' => "{$name} now names {$first} before us for {$q}."];
                }
                if ((!$old || !$old->mentioned) && $answer->mentioned && $old) {
                    $alerts[] = ['level' => 'good', 'text' => "{$name} now mentions us for {$q}."];
                }
            }
        }

        $rank = ['warning' => 0, 'info' => 1, 'good' => 2];
        usort($alerts, fn ($a, $b) => $rank[$a['level']] <=> $rank[$b['level']]);

        return $alerts;
    }
}
