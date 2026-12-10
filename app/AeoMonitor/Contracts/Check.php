<?php

namespace App\AeoMonitor\Contracts;

use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Finding;

/**
 * One AEO/GEO check. It reads the snapshot (never the network or the
 * database) and returns what is wrong, with why it matters and how to fix it.
 * A new check is one class added to the registry in the service provider.
 */
interface Check
{
    /** Stable key, e.g. "titles". Stored with each issue; never rename. */
    public function key(): string;

    /** Name shown in the admin, e.g. "Titles". */
    public function name(): string;

    /** @return iterable<Finding> */
    public function run(SiteSnapshot $site): iterable;
}
