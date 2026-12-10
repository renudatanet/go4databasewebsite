<?php

namespace App\AeoMonitor\Support;

use App\AeoMonitor\Contracts\OptionStore;

/** Settings in memory, for tests. */
final class ArrayOptionStore implements OptionStore
{
    /** @param array<string, string|null> $values */
    public function __construct(private array $values = [])
    {
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $value = $this->values[$key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    public function set(string $key, ?string $value): void
    {
        $this->values[$key] = $value;
    }
}
