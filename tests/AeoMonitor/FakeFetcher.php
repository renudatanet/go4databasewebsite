<?php

namespace Tests\AeoMonitor;

use App\AeoMonitor\Contracts\PageFetcher;
use App\AeoMonitor\Data\FetchedResource;

/** A site made of fixed responses. Anything not set answers 404. */
final class FakeFetcher implements PageFetcher
{
    /** @var array<string, FetchedResource> */
    public array $responses = [];
    /** @var list<string> every address asked for */
    public array $asked = [];

    public function set(string $url, string $body, int $status = 200, array $headers = ['content-type' => 'text/html; charset=UTF-8']): self
    {
        $this->responses[$url] = new FetchedResource($url, $status, $body, $headers);

        return $this;
    }

    /** The address answers after passing through $via (as a 301 chain would). */
    public function redirected(string $url, string $body, array $via): self
    {
        $this->responses[$url] = new FetchedResource($url, 200, $body, ['content-type' => 'text/html'], $via);

        return $this;
    }

    public function fail(string $url, string $error = 'timed out'): self
    {
        $this->responses[$url] = FetchedResource::failed($url, $error);

        return $this;
    }

    public function fetchAll(array $urls): array
    {
        $out = [];
        foreach ($urls as $url) {
            $this->asked[] = $url;
            $out[$url] = $this->responses[$url] ?? new FetchedResource($url, 404, 'Not found', ['content-type' => 'text/html']);
        }

        return $out;
    }

    public function statuses(array $urls): array
    {
        $out = [];
        foreach ($this->fetchAll($urls) as $url => $r) {
            $out[$url] = new FetchedResource($url, $r->status, '', $r->headers, $r->redirects, $r->error);
        }

        return $out;
    }
}
