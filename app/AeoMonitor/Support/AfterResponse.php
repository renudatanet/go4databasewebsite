<?php

namespace App\AeoMonitor\Support;

use Illuminate\Contracts\Foundation\Application;

/**
 * Runs slow work (a full check run, a round of AI questions) after the
 * admin's page has been sent, so the request never times out. The work
 * itself takes a lock, so pressing the button twice does not run it twice.
 */
final class AfterResponse
{
    public function __construct(private Application $app)
    {
    }

    public function run(callable $work): void
    {
        $this->app->terminating(function () use ($work) {
            @set_time_limit(0);
            ignore_user_abort(true);
            try {
                $work();
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
