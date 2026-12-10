<?php

namespace App\AeoMonitor\Http\Controllers\Admin;

use App\AeoMonitor\Answers\AnswerReport;
use App\AeoMonitor\Fixes\FixService;
use App\AeoMonitor\Models\Change;
use App\AeoMonitor\Models\Issue;
use App\AeoMonitor\Models\Run;
use App\AeoMonitor\Runs\MonitorRunner;
use App\AeoMonitor\Runs\Score;
use App\AeoMonitor\Signals\SignalReport;
use App\AeoMonitor\Support\AfterResponse;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;

/** The first screen: is anything broken, what changed, where are we heading. */
final class OverviewController
{
    public function index(MonitorRunner $runner, Score $score, AnswerReport $answers, SignalReport $signals, FixService $fixes): View
    {
        $open = $runner->openCounts();
        $last = Run::where('status', 'done')->latest('started_at')->first();
        $runs = Run::where('status', 'done')->latest('started_at')->limit(30)->get()->reverse()->values();
        $report = $answers->build();

        return view('aeo-monitor::admin.overview', [
            'open' => $open,
            'score' => $score->of($open),
            'last' => $last,
            'lastAny' => Run::latest('started_at')->first(),
            'running' => $this->running('aeo-monitor-run'),
            'runs' => $runs,
            'newest' => $newest = Issue::counting(config('aeo-monitor.confirm_after_runs'))->ordered()->limit(8)->get(),
            'fixable' => $newest->mapWithKeys(fn (Issue $i) => [$i->id => $fixes->targetFor($i) !== null]),
            'changes' => $last ? Change::where('run_id', $last->id)->orderBy('path')->limit(12)->get() : collect(),
            'answers' => $report,
            'signals' => $signals->build(CarbonImmutable::today()),
        ]);
    }

    public function run(AfterResponse $after, MonitorRunner $runner): RedirectResponse
    {
        if ($this->running('aeo-monitor-run')) {
            return back()->with(['msg' => e(__('A check is already running. Refresh in a minute.')), 'type' => 'warning']);
        }
        $after->run(fn () => $runner->run('manual'));

        return back()->with(['msg' => e(__('Checking the site now. It takes about a minute; refresh to see the result.')), 'type' => 'success']);
    }

    private function running(string $lock): bool
    {
        $handle = Cache::lock($lock, 1);
        if ($handle->get()) {
            $handle->release();

            return false;
        }

        return true;
    }
}
