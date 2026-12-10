<?php

namespace App\AeoMonitor\Data;

/** How much a problem hurts how AI assistants and search engines read the site. */
enum Severity: string
{
    /** Stops AI or Google reading or trusting a page (down, noindex, blocked, broken markup). */
    case Critical = 'critical';
    /** Weakens how we are read or shown (missing tags, wrong facts, unproven claims). */
    case Warning = 'warning';
    /** Worth knowing; small effect on its own. */
    case Info = 'info';

    public function label(): string
    {
        return match ($this) {
            self::Critical => 'Critical',
            self::Warning => 'Warning',
            self::Info => 'Info',
        };
    }

    /** Sort order: critical first. */
    public function rank(): int
    {
        return match ($this) {
            self::Critical => 0,
            self::Warning => 1,
            self::Info => 2,
        };
    }
}
