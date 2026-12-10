<?php

namespace App\AeoMonitor\Http\Controllers\Admin;

use App\AeoMonitor\Answers\AnswerTracker;
use App\AeoMonitor\Answers\EngineFactory;
use App\AeoMonitor\Http\Requests\UpdateSettingsRequest;
use App\AeoMonitor\Support\MonitorSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * What to check and with what. API keys are write-only: stored encrypted,
 * never printed back; a blank box keeps the stored key.
 */
final class SettingsController
{
    public function index(MonitorSettings $settings, AnswerTracker $tracker): View
    {
        return view('aeo-monitor::admin.settings', [
            'settings' => $settings,
            'defaultModels' => EngineFactory::DEFAULT_MODELS,
            'estimate' => $tracker->estimate(),
            'logHint' => '/usr/local/lsws/logs/access.log',
        ]);
    }

    public function update(UpdateSettingsRequest $request, MonitorSettings $settings): RedirectResponse
    {
        $settings->update($request->settings());
        foreach ($request->secretsToClear() as $name) {
            $settings->setSecret($name, null);
        }
        foreach ($request->newSecrets() as $name => $value) {
            $settings->setSecret($name, $value);
        }

        return back()->with(['msg' => e(__('AEO Monitor settings saved.')), 'type' => 'success']);
    }
}
