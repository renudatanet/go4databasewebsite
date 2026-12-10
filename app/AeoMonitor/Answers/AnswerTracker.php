<?php

namespace App\AeoMonitor\Answers;

use App\AeoMonitor\Contracts\AnswerEngine;
use App\AeoMonitor\Contracts\AnswerJudge;
use App\AeoMonitor\Models\Answer;
use App\AeoMonitor\Models\AnswerRun;
use App\AeoMonitor\Models\Question;
use App\AeoMonitor\Support\MonitorSettings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Throwable;

/**
 * Asks every active question to every active assistant, judges each answer
 * and stores it. Never spends past the monthly budget: the cost of each call
 * is estimated (high) before it is made, and the run stops when the next
 * call would not fit. Only the questions are sent to the assistants.
 */
final class AnswerTracker
{
    /** @param array<string, float> $costs estimated USD per call, per engine and "judge" */
    public function __construct(
        private EngineFactory $factory,
        private MonitorSettings $settings,
        private Cache $cache,
        private array $costs,
    ) {
    }

    public function isDue(CarbonImmutable $now): bool
    {
        if (!$this->settings->answersEnabled() || $this->settings->activeEngines() === []) {
            return false;
        }
        $last = AnswerRun::whereIn('status', ['done', 'stopped'])->latest('started_at')->value('started_at');

        return $last === null || CarbonImmutable::parse($last)->addDays($this->settings->answersFrequencyDays())->subHour() <= $now;
    }

    /** Estimated cost of one full round with the current questions and assistants. */
    public function estimate(): float
    {
        $questions = Question::where('active', true)->count();
        $perQuestion = 0.0;
        foreach ($this->settings->activeEngines() as $engine) {
            $perQuestion += $this->costs[$engine] ?? 0.05;
            if ($this->factory->usesClaudeJudge()) {
                $perQuestion += $this->costs['judge'] ?? 0.03;
            }
        }

        return round($questions * $perQuestion, 4);
    }

    public function spentThisMonth(CarbonImmutable $now): float
    {
        return (float) AnswerRun::where('started_at', '>=', $now->startOfMonth())->sum('cost_usd');
    }

    public function remainingBudget(CarbonImmutable $now): float
    {
        return max(0.0, $this->settings->monthlyBudget() - $this->spentThisMonth($now));
    }

    /** @throws AnswerRunRefused */
    public function run(string $trigger): AnswerRun
    {
        if (!$this->settings->answersEnabled()) {
            throw new AnswerRunRefused('AI answers are switched off. Switch them on in AEO Monitor > Settings > AI answers.');
        }
        $engines = $this->factory->engines();
        if ($engines === []) {
            throw new AnswerRunRefused('No assistant is switched on with an API key. Add a key in AEO Monitor > Settings > AI answers.');
        }
        $questions = Question::where('active', true)->orderBy('sort')->orderBy('id')->get();
        if ($questions->isEmpty()) {
            throw new AnswerRunRefused('There are no active questions.');
        }
        $now = CarbonImmutable::now();
        $remaining = $this->remainingBudget($now);
        $cheapest = min(array_map(fn ($e) => $this->costs[$e->key()] ?? 0.05, $engines));
        if ($remaining < $cheapest) {
            throw new AnswerRunRefused(sprintf('This month\'s budget ($%.2f) is used up. Raise it in Settings or wait until next month.', $this->settings->monthlyBudget()));
        }
        $lock = $this->cache->lock('aeo-answers-run', 3600);
        if (!$lock->get()) {
            throw new AnswerRunRefused('An answers run is already going.');
        }

        @set_time_limit(0);
        $run = AnswerRun::create(['trigger' => $trigger, 'status' => 'running', 'started_at' => $now]);
        $judge = $this->factory->judge();
        $brief = new JudgeBrief(
            $this->settings->brand(),
            strtolower((string) parse_url($this->settings->baseUrl(), PHP_URL_HOST)),
            $this->settings->facts(),
            $this->settings->competitors(),
        );
        $spent = 0.0;
        $stopped = false;

        try {
            foreach ($questions as $question) {
                foreach ($engines as $engine) {
                    $cost = ($this->costs[$engine->key()] ?? 0.05) + ($judge instanceof ClaudeJudge ? ($this->costs['judge'] ?? 0.03) : 0.0);
                    if ($spent + $cost > $remaining) {
                        $stopped = true;
                        break 2;
                    }
                    $spent += $cost;
                    $this->askOne($run, $question, $engine, $judge, $brief, $cost);
                    // Saved after every call: a run killed halfway still counts against this month's budget.
                    $run->update(['cost_usd' => round($spent, 4)]);
                }
            }
            $answers = Answer::where('run_id', $run->id)->whereNull('error');
            $run->update([
                'status' => $stopped ? 'stopped' : 'done',
                'finished_at' => CarbonImmutable::now(),
                'answers' => (clone $answers)->count(),
                'mentioned' => (clone $answers)->where('mentioned', true)->count(),
                'linked' => (clone $answers)->where('linked', true)->count(),
                'cost_usd' => round($spent, 4),
                'error' => $stopped ? 'Stopped at the monthly budget.' : null,
            ]);
        } catch (Throwable $e) {
            report($e);
            $run->update(['status' => 'failed', 'finished_at' => CarbonImmutable::now(), 'cost_usd' => round($spent, 4), 'error' => mb_strimwidth($e->getMessage(), 0, 500, '…')]);
        } finally {
            $lock->release();
        }

        return $run->fresh();
    }

    private function askOne(AnswerRun $run, Question $question, AnswerEngine $engine, AnswerJudge $judge, JudgeBrief $brief, float $cost): void
    {
        try {
            $answer = $engine->ask($question->question);
            $verdict = $judge->judge($question->question, $answer, $brief);
            Answer::create([
                'run_id' => $run->id, 'question_id' => $question->id, 'engine' => $engine->key(), 'model' => mb_substr($answer->model, 0, 80),
                'answer' => mb_substr($answer->text, 0, 60000), 'citations' => array_slice($answer->citations, 0, 40),
                'mentioned' => $verdict->mentioned, 'linked' => $verdict->linked, 'facts' => $verdict->facts,
                'position' => $verdict->position, 'competitors' => $verdict->competitors, 'wrong_facts' => $verdict->wrongFacts ?: null,
                'judged_by' => $verdict->judgedBy, 'score' => $verdict->score(), 'cost_usd' => $cost,
            ]);
        } catch (Throwable $e) {
            if (!$e instanceof EngineException) {
                report($e);
            }
            Answer::create([
                'run_id' => $run->id, 'question_id' => $question->id, 'engine' => $engine->key(), 'model' => $engine->model(),
                'error' => mb_strimwidth($e->getMessage(), 0, 500, '…'), 'cost_usd' => $cost,
            ]);
        }
    }
}
