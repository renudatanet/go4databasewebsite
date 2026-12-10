<?php

namespace App\AeoMonitor\Data;

/** What came back for one address: final status, headers and body. */
final class FetchedResource
{
    /**
     * @param array<string, string> $headers lower-case name => value
     * @param list<string> $redirects addresses passed through on the way
     */
    public function __construct(
        public readonly string $url,
        public readonly int $status,
        public readonly string $body = '',
        public readonly array $headers = [],
        public readonly array $redirects = [],
        public readonly ?string $error = null,
        public readonly float $seconds = 0.0,
    ) {
    }

    public static function failed(string $url, string $error): self
    {
        return new self($url, 0, '', [], [], $error);
    }

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /** "200", "404", or the reason it could not be fetched. */
    public function describe(): string
    {
        return $this->status > 0 ? (string) $this->status : ('no answer: ' . ($this->error ?? 'unknown error'));
    }
}
