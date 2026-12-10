<?php

namespace App\AeoMonitor\Contracts;

/** Key/value settings. The site keeps them in `static_options`; tests in memory. */
interface OptionStore
{
    public function get(string $key, ?string $default = null): ?string;

    public function set(string $key, ?string $value): void;
}
