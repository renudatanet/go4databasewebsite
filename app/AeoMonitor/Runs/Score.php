<?php

namespace App\AeoMonitor\Runs;

/** 100 minus a weight per counted issue, never below 0. Simple on purpose, so the owner can follow it. */
final class Score
{
    /** @param array{critical: int, warning: int, info: int} $weights */
    public function __construct(private array $weights)
    {
    }

    /** @param array{critical: int, warning: int, info: int} $counts */
    public function of(array $counts): int
    {
        $penalty = 0;
        foreach ($this->weights as $severity => $weight) {
            $penalty += ($counts[$severity] ?? 0) * $weight;
        }

        return max(0, 100 - $penalty);
    }

    /** @return array{critical: int, warning: int, info: int} */
    public function weights(): array
    {
        return $this->weights;
    }
}
