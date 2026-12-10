<?php

namespace App\AeoMonitor\Console;

use App\AeoMonitor\Runs\MonitorRunner;
use Illuminate\Console\Command;

/** Runs every AEO/GEO check once. Scheduled daily; deploy scripts call it with --trigger=deploy. */
final class RunChecks extends Command
{
    protected $signature = 'aeo:check {--trigger=schedule : schedule, manual or deploy}';
    protected $description = 'Check the live site for AEO / GEO problems and record what changed';

    public function handle(MonitorRunner $runner): int
    {
        $trigger = in_array($this->option('trigger'), ['schedule', 'manual', 'deploy'], true) ? $this->option('trigger') : 'manual';
        $run = $runner->run($trigger);
        if ($run === null) {
            $this->warn('A check is already running; try again in a few minutes.');

            return self::SUCCESS;
        }
        if ($run->status !== 'done') {
            $this->error('The check run failed: ' . $run->error);

            return self::FAILURE;
        }
        $this->info(sprintf(
            'Score %d/100. Open: %d critical, %d warning, %d info. New: %d, resolved: %d, changes: %d. Pages checked: %d.',
            $run->score, $run->critical, $run->warning, $run->info, $run->new_issues, $run->resolved_issues, $run->changes, $run->pages_checked
        ));

        return self::SUCCESS;
    }
}
