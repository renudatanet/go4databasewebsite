<?php

use App\AeoMonitor\Http\Controllers\Admin\AnswersController;
use App\AeoMonitor\Http\Controllers\Admin\ChangesController;
use App\AeoMonitor\Http\Controllers\Admin\FixesController;
use App\AeoMonitor\Http\Controllers\Admin\IssuesController;
use App\AeoMonitor\Http\Controllers\Admin\OverviewController;
use App\AeoMonitor\Http\Controllers\Admin\QuestionsController;
use App\AeoMonitor\Http\Controllers\Admin\SettingsController;
use App\AeoMonitor\Http\Controllers\Admin\SignalsController;
use Illuminate\Support\Facades\Route;

/*
| Admin > AEO Monitor. Admin screens only: the module adds no public URL.
| Behind the admin login and the "AEO Monitor" permission.
*/
Route::prefix(config('aeo-monitor.routes.admin_prefix'))
    ->middleware(['web', 'auth:admin', 'adminPermissionCheck:AEO Monitor', 'setlang:backend'])
    ->name('admin.aeo.')
    ->group(function () {
        Route::get('/', [OverviewController::class, 'index'])->name('overview');
        Route::post('/run', [OverviewController::class, 'run'])->middleware('throttle:6,1')->name('run');

        Route::get('/issues', [IssuesController::class, 'index'])->name('issues');
        Route::post('/issues/{issue}/mute', [IssuesController::class, 'mute'])->whereNumber('issue')->name('issues.mute');
        Route::post('/issues/{issue}/unmute', [IssuesController::class, 'unmute'])->whereNumber('issue')->name('issues.unmute');

        Route::get('/issues/{issue}/fix', [FixesController::class, 'create'])->whereNumber('issue')->name('fix');
        Route::post('/issues/{issue}/fix', [FixesController::class, 'store'])->whereNumber('issue')->name('fix.store');
        Route::get('/fixes', [FixesController::class, 'index'])->name('fixes');
        Route::post('/fixes/{fix}/undo', [FixesController::class, 'undo'])->whereNumber('fix')->name('fixes.undo');

        Route::get('/changes', [ChangesController::class, 'index'])->name('changes');

        Route::get('/answers', [AnswersController::class, 'index'])->name('answers');
        Route::get('/answers/export', [AnswersController::class, 'export'])->name('answers.export');
        Route::get('/answers/{answer}', [AnswersController::class, 'show'])->whereNumber('answer')->name('answers.show');
        Route::post('/answers/run', [AnswersController::class, 'run'])->middleware('throttle:3,1')->name('answers.run');

        Route::get('/questions', [QuestionsController::class, 'index'])->name('questions');
        Route::post('/questions', [QuestionsController::class, 'store'])->name('questions.store');
        Route::put('/questions/{question}', [QuestionsController::class, 'update'])->whereNumber('question')->name('questions.update');
        Route::delete('/questions/{question}', [QuestionsController::class, 'destroy'])->whereNumber('question')->name('questions.destroy');

        Route::get('/signals', [SignalsController::class, 'index'])->name('signals');
        Route::post('/signals/collect', [SignalsController::class, 'collect'])->middleware('throttle:6,1')->name('signals.collect');

        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');
    });
