<?php

namespace App\AeoMonitor\Console;

use App\AeoMonitor\Signals\SignalCollector;
use Illuminate\Console\Command;

/** Reads the access log for AI crawlers and pulls GA4 / Search Console numbers, where set up. */
final class CollectSignals extends Command
{
    protected $signature = 'aeo:signals';
    protected $description = 'Collect AI crawler hits, AI-referred visits and search clicks for the AEO Monitor';

    public function handle(SignalCollector $collector): int
    {
        $status = $collector->collect();
        if ($status === []) {
            $this->line('No signal source is set up (AEO Monitor > Settings > Signals).');
        }
        $failed = false;
        foreach ($status as $source => $s) {
            $failed = $failed || !$s['ok'];
            $this->{$s['ok'] ? 'info' : 'error'}(strtoupper($source) . ': ' . $s['message']);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
