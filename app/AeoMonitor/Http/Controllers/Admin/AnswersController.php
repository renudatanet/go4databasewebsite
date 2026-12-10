<?php

namespace App\AeoMonitor\Http\Controllers\Admin;

use App\AeoMonitor\Answers\AnswerReport;
use App\AeoMonitor\Answers\AnswerRunRefused;
use App\AeoMonitor\Answers\AnswerTracker;
use App\AeoMonitor\Models\Answer;
use App\AeoMonitor\Models\AnswerRun;
use App\AeoMonitor\Support\AfterResponse;
use App\AeoMonitor\Support\MonitorSettings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What AI assistants say when asked the tracked questions. */
final class AnswersController
{
    public function index(AnswerReport $report, AnswerTracker $tracker, MonitorSettings $settings): View
    {
        $now = CarbonImmutable::now();

        return view('aeo-monitor::admin.answers', $report->build() + [
            'enabled' => $settings->answersEnabled(),
            'activeEngines' => $settings->activeEngines(),
            'estimate' => $tracker->estimate(),
            'spent' => $tracker->spentThisMonth($now),
            'budget' => $settings->monthlyBudget(),
            'due' => $tracker->isDue($now),
            'runningRun' => AnswerRun::where('status', 'running')->where('started_at', '>', $now->subHours(2))->latest('started_at')->first(),
        ]);
    }

    public function show(Answer $answer): View
    {
        return view('aeo-monitor::admin.answer', ['answer' => $answer->load('question')]);
    }

    public function run(AnswerTracker $tracker, AfterResponse $after, MonitorSettings $settings): RedirectResponse
    {
        if ($settings->activeEngines() === []) {
            return back()->with(['msg' => e(__('No assistant is switched on with an API key yet. Add one in Settings.')), 'type' => 'warning']);
        }
        $after->run(function () use ($tracker) {
            try {
                $tracker->run('manual');
            } catch (AnswerRunRefused) {
                // shown on the screen through the runs list / budget
            }
        });

        return back()->with(['msg' => e(__('Asking the assistants now. A round takes a few minutes; refresh to see the answers.')), 'type' => 'success']);
    }

    public function export(): StreamedResponse
    {
        $name = 'aeo-answers-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Question', 'Assistant', 'Model', 'Mentioned', 'Linked', 'Facts', 'Position', 'Competitors named', 'Wrong facts', 'Score', 'Error']);
            Answer::with('question')->orderBy('id')->chunk(500, function ($answers) use ($out) {
                foreach ($answers as $a) {
                    fputcsv($out, array_map([self::class, 'cell'], [
                        $a->created_at?->format('Y-m-d'), $a->question->question ?? '', MonitorSettings::ENGINES[$a->engine] ?? $a->engine, $a->model,
                        $a->error ? '' : ($a->mentioned ? 'yes' : 'no'), $a->error ? '' : ($a->linked ? 'yes' : 'no'), $a->facts,
                        $a->position, implode(', ', (array) $a->competitors), $a->wrong_facts, $a->score, $a->error,
                    ]));
                }
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Neutralises spreadsheet formulas (=, +, -, @ at the start of a cell). */
    public static function cell(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }
}
