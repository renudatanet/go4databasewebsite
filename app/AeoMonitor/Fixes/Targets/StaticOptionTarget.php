<?php

namespace App\AeoMonitor\Fixes\Targets;

use App\AeoMonitor\Fixes\FixTarget;
use App\StaticOption;

/** A value in `static_options`, written through the site's helper so its caches are cleared. */
final class StaticOptionTarget implements FixTarget
{
    public function __construct(private string $option, private string $label)
    {
    }

    public function type(): string
    {
        return 'option';
    }

    public function key(): string
    {
        return $this->option;
    }

    public function column(): string
    {
        return $this->option;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function read(): ?string
    {
        $value = StaticOption::where('option_name', $this->option)->value('option_value');

        return $value === null ? null : (string) $value;
    }

    public function write(?string $value): void
    {
        update_static_option($this->option, $value);
    }
}
