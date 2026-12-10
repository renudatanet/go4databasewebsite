<?php

namespace App\AeoMonitor\Contracts;

use App\AeoMonitor\Data\FetchedResource;

/** Fetches addresses over HTTP. The site uses Laravel's client; tests use fixed pages. */
interface PageFetcher
{
    /**
     * Fetches the bodies of several addresses (GET), in parallel where possible.
     *
     * @param list<string> $urls
     * @return array<string, FetchedResource> keyed by the address asked for
     */
    public function fetchAll(array $urls): array;

    /**
     * Status only, for link checks (HEAD, falling back to GET when refused).
     *
     * @param list<string> $urls
     * @return array<string, FetchedResource> bodies are empty
     */
    public function statuses(array $urls): array;
}
