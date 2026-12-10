<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Contracts\Check;
use App\AeoMonitor\Data\Finding;
use App\AeoMonitor\Data\Severity;

/** Shared helpers: building findings and shortening evidence for display. */
abstract class BaseCheck implements Check
{
    protected function finding(
        string $subject,
        Severity $severity,
        string $title,
        string $details,
        string $why,
        string $how,
        ?string $page = null,
        ?string $adminRoute = null,
        array $adminParams = [],
        ?string $fix = null,
        array $fixContext = [],
    ): Finding {
        return new Finding(
            check: $this->key(),
            subject: $subject,
            severity: $severity,
            title: $title,
            details: $details,
            why: $why,
            how: $how,
            page: $page,
            adminRoute: $adminRoute,
            fix: $fix,
            fixContext: $fixContext,
            adminParams: $adminParams,
        );
    }

    protected static function quote(?string $text, int $max = 160): string
    {
        $text = trim((string) $text);

        return $text === '' ? '(empty)' : '"' . mb_strimwidth($text, 0, $max, '…') . '"';
    }
}
