<?php

namespace App\AeoMonitor\Fixes;

/** Where a page's title and description are edited: the admin screen, and the fields a fix may write. */
final class PageSource
{
    /** @param array<string, FixTarget> $targets "title" / "description" => target */
    public function __construct(
        public readonly string $adminRoute,
        public readonly array $adminParams,
        public readonly array $targets,
    ) {
    }

    public function target(string $field): ?FixTarget
    {
        return $this->targets[$field] ?? null;
    }
}
