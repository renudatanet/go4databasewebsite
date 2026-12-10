<?php

namespace App\AeoMonitor\Runs;

use App\AeoMonitor\Contracts\Check;
use App\AeoMonitor\Crawl\SnapshotBuilder;
use App\AeoMonitor\Data\Finding;
use App\AeoMonitor\Data\Severity;
use App\AeoMonitor\Models\Answer;
use App\AeoMonitor\Models\AnswerRun;
use App\AeoMonitor\Models\Change;
use App\AeoMonitor\Models\Issue;
use App\AeoMonitor\Models\Run;
use App\AeoMonitor\Models\Signal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Throwable;

/**
 * One check run, start to end: fetch the site once, run every check on it
 * (a check that throws is reported and skipped, never stops the run),
 * record issues and changes, score it, and tell the alerter what is new.
 * Only one run at a time; a second caller gets null.
 */
final class MonitorRunner
{
    /** @param list<Check> $checks */
    public function __construct(
        private SnapshotBuilder $snapshots,
        private array $checks,
        private IssueBook $issues,
        private ChangeLog $changes,
        private Score $score,
        private Alerter $alerter,
        private Cache $cache,
        private int $confirmAfter,
        private int $retentionDays,
    ) {
    }

    public function run(string $trigger): ?Run
    {
        // Held longer than the slowest possible run (site down, every fetch timing out).
        $lock = $this->cache->lock('aeo-monitor-run', 3 * 3600);
        if (!$lock->get()) {
            return null;
        }
        $now = CarbonImmutable::now();
        $run = Run::create(['trigger' => $trigger, 'status' => 'running', 'started_at' => $now]);

        try {
            $site = $this->snapshots->build();
            $findings = [];
            $completed = [];
            foreach ($this->checks as $check) {
                try {
                    foreach ($check->run($site) as $finding) {
                        $findings[] = $finding;
                    }
                    $completed[] = $check->key();
                } catch (Throwable $e) {
                    report($e);
                    $findings[] = new Finding(
                        'monitor', 'check-failed-' . $check->key(), Severity::Info,
                        'The "' . $check->name() . '" check could not run',
                        mb_strimwidth($e->getMessage(), 0, 300, '…'),
                        'Until it runs again, problems of this kind are not being watched.',
                        'Usually this clears on the next run. If it keeps happening, look in storage/logs/laravel.log for "AeoMonitor".',
                    );
                }
            }
            $completed[] = 'monitor';

            $readPages = array_keys($site->htmlPages());
            $counts = $this->issues->record($run, $findings, $completed, $readPages, $now, array_keys($site->pages), $site->isComplete());
            $changed = $this->changes->record($run, $site, $now);
            $open = $this->openCounts();

            $run->update([
                'status' => 'done',
                'finished_at' => CarbonImmutable::now(),
                'score' => $this->score->of($open),
                'critical' => $open['critical'],
                'warning' => $open['warning'],
                'info' => $open['info'],
                'new_issues' => $counts['new'],
                'resolved_issues' => $counts['resolved'],
                'changes' => $changed,
                'pages_checked' => count($site->pages),
            ]);
            $this->alerter->afterRun($run);
            $this->prune($now);
        } catch (Throwable $e) {
            report($e);
            $run->update(['status' => 'failed', 'finished_at' => CarbonImmutable::now(), 'error' => mb_strimwidth($e->getMessage(), 0, 1000, '…')]);
        } finally {
            $lock->release();
        }

        return $run->fresh();
    }

    /** @return array{critical: int, warning: int, info: int} counting issues only */
    public function openCounts(): array
    {
        $rows = Issue::counting($this->confirmAfter)->selectRaw('severity, count(*) as n')->groupBy('severity')->pluck('n', 'severity');

        return ['critical' => (int) ($rows['critical'] ?? 0), 'warning' => (int) ($rows['warning'] ?? 0), 'info' => (int) ($rows['info'] ?? 0)];
    }

    /** The module's daily housekeeping: history older than the retention period goes, for every table. */
    private function prune(CarbonImmutable $now): void
    {
        $before = $now->subDays($this->retentionDays);
        Run::where('started_at', '<', $before)->delete();
        Change::where('created_at', '<', $before)->delete();
        Issue::where('status', 'resolved')->where('resolved_at', '<', $before)->delete();
        $oldRounds = AnswerRun::where('started_at', '<', $before)->pluck('id');
        if ($oldRounds->isNotEmpty()) {
            Answer::whereIn('run_id', $oldRounds)->delete();
            AnswerRun::whereIn('id', $oldRounds)->delete();
        }
        Signal::where('day', '<', $before->toDateString())->delete();
    }
}
