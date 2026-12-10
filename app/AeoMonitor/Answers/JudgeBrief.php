<?php

namespace App\AeoMonitor\Answers;

/** What a judge needs to know about us: name, site, confirmed facts, competitors. */
final class JudgeBrief
{
    /**
     * @param array<string, string> $facts confirmed public company facts only
     * @param list<string> $competitors
     */
    public function __construct(
        public readonly string $brand,
        public readonly string $host,
        public readonly array $facts,
        public readonly array $competitors,
    ) {
    }
}
