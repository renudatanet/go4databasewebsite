<?php

namespace App\AeoMonitor\Http\Controllers\Admin;

use App\AeoMonitor\Signals\SignalCollector;
use App\AeoMonitor\Signals\SignalReport;
use App\AeoMonitor\Support\AfterResponse;
use App\AeoMonitor\Support\MonitorSettings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** Is AI finding us: crawler hits, visits from assistants, search clicks. */
final class SignalsController
{
    public function index(SignalReport $report, SignalCollector $collector, MonitorSettings $settings): View
    {
        return view('aeo-monitor::admin.signals', $report->build(CarbonImmutable::today()) + [
            'status' => $collector->status(),
            'configured' => [
                'crawler' => $settings->accessLogPath() !== null,
                'ga4' => $settings->ga4Property() !== null && $settings->hasSecret('google_credentials'),
                'gsc' => $settings->searchConsoleSite() !== null && $settings->hasSecret('google_credentials'),
            ],
        ]);
    }

    public function collect(SignalCollector $collector, AfterResponse $after): RedirectResponse
    {
        $after->run(fn () => $collector->collect());

        return back()->with(['msg' => e(__('Collecting now. Refresh in a moment.')), 'type' => 'success']);
    }
}
