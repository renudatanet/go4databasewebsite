<?php

namespace App\AeoMonitor\Signals;

use App\AeoMonitor\Support\MonitorSettings;
use Carbon\CarbonImmutable;

/**
 * Counts AI crawler hits per bot per day from the web server's access log
 * (combined format). Remembers how far it read in each file (by inode), so
 * each line is counted once; a rotated or truncated file is read from the
 * start. Only the user agent and date of each line are looked at.
 */
final class CrawlerLogReader
{
    private const OFFSETS_KEY = 'log_offsets';

    /** @param list<string> $bots user-agent tokens, e.g. GPTBot */
    public function __construct(private MonitorSettings $settings, private array $bots, private int $maxBytes)
    {
        // Longest first, so "Applebot-Extended" is not counted as "Applebot".
        usort($this->bots, fn (string $a, string $b) => strlen($b) <=> strlen($a));
    }

    /**
     * Counts what was added since the last remembered position. Call
     * remember() with the returned positions once the counts are stored, so a
     * failed save reads the same lines again instead of losing them.
     *
     * @return array{counts: array<string, array<string, int>>, positions: array<string, array{offset: int, head: string}>} counts: day (Y-m-d) => bot => hits
     */
    public function read(string $pattern): array
    {
        clearstatcache();
        $files = glob($pattern) ?: [];
        $known = json_decode((string) $this->settings->get(self::OFFSETS_KEY, '{}'), true) ?: [];
        $counts = [];
        $positions = [];
        foreach ($files as $file) {
            if (!is_file($file) || !is_readable($file) || str_ends_with($file, '.gz')) {
                continue;
            }
            $stat = stat($file);
            $id = $stat['ino'] . ':' . $stat['dev'];
            $head = self::head($file);
            $from = (int) ($known[$id]['offset'] ?? 0);
            // Truncated (copytruncate) or replaced: the file no longer starts the same way, so read it all.
            if ($from > $stat['size'] || ($known[$id]['head'] ?? null) !== $head) {
                $from = 0;
            }
            $positions[$id] = ['offset' => $this->readFile($file, $from, $counts), 'head' => $head];
        }

        return ['counts' => $counts, 'positions' => $positions];
    }

    /** @param array<string, array{offset: int, head: string}> $positions */
    public function remember(array $positions): void
    {
        $this->settings->set(self::OFFSETS_KEY, json_encode($positions));
    }

    /** A fingerprint of the file's first bytes (its first line once written). */
    private static function head(string $file): string
    {
        $handle = @fopen($file, 'rb');
        $start = $handle ? (string) fread($handle, 256) : '';
        if ($handle) {
            fclose($handle);
        }

        return sha1($start);
    }

    /** @param array<string, array<string, int>> $counts */
    private function readFile(string $file, int $from, array &$counts): int
    {
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            return $from;
        }
        fseek($handle, $from);
        $read = 0;
        $position = $from;
        while ($read < $this->maxBytes && ($line = fgets($handle)) !== false) {
            if (!str_ends_with($line, "\n")) {
                break; // the server is still writing it; read it next time
            }
            $read += strlen($line);
            $position += strlen($line);
            $this->count($line, $counts);
        }
        fclose($handle);

        return $position;
    }

    /** @param array<string, array<string, int>> $counts */
    public function count(string $line, array &$counts): void
    {
        $bot = $this->botIn($line);
        if ($bot === null || !preg_match('#\[(\d{2}/\w{3}/\d{4}):#', $line, $m)) {
            return;
        }
        $day = CarbonImmutable::createFromFormat('d/M/Y', $m[1]);
        if ($day === false) {
            return;
        }
        $key = $day->format('Y-m-d');
        $counts[$key][$bot] = ($counts[$key][$bot] ?? 0) + 1;
    }

    /** The bot named in the line's user agent (the last quoted field), if any. */
    public function botIn(string $line): ?string
    {
        if (!preg_match('/"([^"]*)"\s*$/', rtrim($line), $m)) {
            return null;
        }
        $agent = strtolower($m[1]);
        foreach ($this->bots as $bot) {
            if (str_contains($agent, strtolower($bot))) {
                return $bot;
            }
        }

        return null;
    }
}
