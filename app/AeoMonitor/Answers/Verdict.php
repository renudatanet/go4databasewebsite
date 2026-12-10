<?php

namespace App\AeoMonitor\Answers;

/** How one answer did: mentioned, linked, facts right, where we ranked among competitors. */
final class Verdict
{
    public const FACTS = ['yes', 'partly', 'no', 'na', 'unchecked'];

    /** @param list<string> $competitors in the order they appear */
    public function __construct(
        public readonly bool $mentioned,
        public readonly bool $linked,
        public readonly string $facts,
        public readonly ?int $position,
        public readonly array $competitors,
        public readonly string $wrongFacts,
        public readonly string $judgedBy,
    ) {
    }

    /** 0–3: one point for a mention, one for a link, one for right facts (half if partly). */
    public function score(): float
    {
        return ($this->mentioned ? 1 : 0) + ($this->linked ? 1 : 0) + match ($this->facts) {
            'yes' => 1.0, 'partly' => 0.5, default => 0.0,
        };
    }
}
