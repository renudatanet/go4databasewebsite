<?php

namespace Tests\Feature\AeoMonitor;

use App\AeoMonitor\Signals\CrawlerLogReader;

/** Tester: access-log offsets across copytruncate rotation. */
class TesterSignalsTest extends AeoTestCase
{
    private string $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->log = tempnam(sys_get_temp_dir(), 'aeo-tester-log');
    }

    protected function tearDown(): void
    {
        @unlink($this->log);
        parent::tearDown();
    }

    private function line(string $agent): string
    {
        return '1.2.3.4 - - [10/Dec/2026:06:00:00 +0000] "GET / HTTP/1.1" 200 512 "-" "' . $agent . "\"\n";
    }

    private function reader(): CrawlerLogReader
    {
        return new CrawlerLogReader($this->settings, ['GPTBot', 'ClaudeBot'], 64_000_000);
    }

    /** logrotate copytruncate keeps the inode; if the new file is already longer than the old offset, its start is skipped. */
    public function test_copytruncate_then_more_lines_than_before_are_all_counted(): void
    {
        file_put_contents($this->log, str_repeat($this->line('Mozilla/5.0 (compatible; GPTBot/1.2)'), 3));
        $this->reader()->remember($this->reader()->read($this->log)['positions']);

        // Rotation by copytruncate: same inode, emptied, then a busy day writes 5 new lines.
        $h = fopen($this->log, 'r+');
        ftruncate($h, 0);
        fclose($h);
        file_put_contents($this->log, str_repeat($this->line('Mozilla/5.0 (compatible; ClaudeBot/1.0)'), 5), FILE_APPEND);

        $counts = $this->reader()->read($this->log)['counts'];

        $this->assertSame(5, $counts['2026-12-10']['ClaudeBot'] ?? 0, 'RISK: after copytruncate the first lines of the new file are skipped (offset reused): ' . json_encode($counts));
    }
}
