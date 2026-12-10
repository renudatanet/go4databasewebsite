<?php

namespace App\AeoMonitor\Runs;

use App\AeoMonitor\Data\Severity;
use App\AeoMonitor\Models\Issue;
use App\AeoMonitor\Models\Run;
use App\AeoMonitor\Support\MonitorSettings;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails the alert address (if one is set) when a run opens new critical
 * issues. A mail failure is logged and never fails the run.
 */
final class Alerter
{
    public function __construct(private MonitorSettings $settings)
    {
    }

    public function afterRun(Run $run): void
    {
        $to = $this->settings->alertEmail();
        if ($to === null || $run->new_issues === 0) {
            return;
        }
        // New or reopened in this run: their streak starts again at 1.
        $critical = Issue::where('status', 'open')->whereNull('muted_at')->where('severity', Severity::Critical->value)
            ->where('last_run_id', $run->id)->where('streak', 1)->get();
        if ($critical->isEmpty()) {
            return;
        }
        $lines = $critical->map(fn (Issue $i) => '- ' . $i->title . ($i->page ? ' (' . $i->page . ')' : ''))->implode("\n");
        $body = "The AEO / GEO Monitor found new critical problems on {$this->settings->baseUrl()}:\n\n{$lines}\n\n"
            . "What each one means and how to fix it: " . route('admin.aeo.issues') . "\n";
        try {
            Mail::raw($body, fn ($m) => $m->to($to)->subject('AEO Monitor: ' . $critical->count() . ' new critical problem' . ($critical->count() === 1 ? '' : 's')));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
