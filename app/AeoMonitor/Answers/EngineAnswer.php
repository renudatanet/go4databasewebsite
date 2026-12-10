<?php

namespace App\AeoMonitor\Answers;

/** An assistant's answer: its text and the sources it cited (url, title). */
final class EngineAnswer
{
    /** @param list<array{url: string, title: string}> $citations */
    public function __construct(
        public readonly string $text,
        public readonly array $citations,
        public readonly string $model,
    ) {
    }
}
