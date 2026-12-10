<?php

namespace App\AeoMonitor\Console;

use App\AeoMonitor\Answers\AnswerRunRefused;
use App\AeoMonitor\Answers\AnswerTracker;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Asks the AI assistants the tracked questions when a round is due (or now, with --force). */
final class RunAnswerTracking extends Command
{
    protected $signature = 'aeo:answers {--force : run now even if a round is not due}';
    protected $description = 'Ask AI assistants the tracked questions and record whether they mention, link and describe us correctly';

    public function handle(AnswerTracker $tracker): int
    {
        if (!$this->option('force') && !$tracker->isDue(CarbonImmutable::now())) {
            $this->line('No answers round is due (or AI answers are switched off).');

            return self::SUCCESS;
        }
        try {
            $run = $tracker->run($this->option('force') ? 'manual' : 'schedule');
        } catch (AnswerRunRefused $e) {
            $this->warn($e->getMessage());

            return self::SUCCESS;
        }
        $this->info(sprintf('Round %s: %d answers, %d mention us, %d link us. Cost about $%.2f.', $run->status, $run->answers, $run->mentioned, $run->linked, $run->cost_usd));

        return $run->status === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}
