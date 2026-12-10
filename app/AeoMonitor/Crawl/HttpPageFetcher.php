<?php

namespace App\AeoMonitor\Crawl;

use App\AeoMonitor\Contracts\PageFetcher;
use App\AeoMonitor\Data\FetchedResource;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Fetches through Laravel's HTTP client, a few requests at a time so the
 * site never feels the monitor. Follows up to 5 redirects and records them.
 */
final class HttpPageFetcher implements PageFetcher
{
    public function __construct(
        private string $userAgent,
        private int $timeout,
        private int $concurrency,
        private int $maxBytes,
    ) {
    }

    public function fetchAll(array $urls): array
    {
        return $this->run($urls, 'GET');
    }

    public function statuses(array $urls): array
    {
        $results = $this->run($urls, 'HEAD');
        $retry = array_keys(array_filter($results, fn (FetchedResource $r) => in_array($r->status, [0, 403, 405, 501], true)));
        if ($retry !== []) {
            foreach ($this->run($retry, 'GET') as $url => $result) {
                $results[$url] = new FetchedResource($url, $result->status, '', $result->headers, $result->redirects, $result->error, $result->seconds);
            }
        }

        return $results;
    }

    /**
     * @param list<string> $urls
     * @return array<string, FetchedResource>
     */
    private function run(array $urls, string $method): array
    {
        $results = [];
        foreach (array_chunk(array_values(array_unique($urls)), max(1, $this->concurrency)) as $chunk) {
            $started = microtime(true);
            try {
                $responses = Http::pool(function (Pool $pool) use ($chunk, $method) {
                    foreach ($chunk as $url) {
                        $pool->as($url)
                            ->withHeaders(['User-Agent' => $this->userAgent, 'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'])
                            ->timeout($this->timeout)
                            ->withOptions(['allow_redirects' => ['max' => 5, 'track_redirects' => true], 'http_errors' => false])
                            ->send($method, $url);
                    }
                });
            } catch (Throwable $e) {
                foreach ($chunk as $url) {
                    $results[$url] = FetchedResource::failed($url, $e->getMessage());
                }
                continue;
            }
            $seconds = microtime(true) - $started;
            foreach ($chunk as $url) {
                $results[$url] = $this->toResource($url, $responses[$url] ?? null, $seconds);
            }
        }

        return $results;
    }

    private function toResource(string $url, mixed $response, float $seconds): FetchedResource
    {
        if (!$response instanceof Response) {
            $message = $response instanceof Throwable ? $response->getMessage() : 'no response';

            return FetchedResource::failed($url, self::shorten($message));
        }
        $headers = [];
        foreach ($response->headers() as $name => $values) {
            $headers[strtolower($name)] = implode(', ', (array) $values);
        }
        $redirects = array_values(array_filter(explode(', ', $headers['x-guzzle-redirect-history'] ?? '')));
        $body = $response->body();
        if (strlen($body) > $this->maxBytes) {
            $body = substr($body, 0, $this->maxBytes);
        }

        // This request's own time; the whole batch's time only when the client did not report it.
        $own = $response->handlerStats()['total_time'] ?? null;

        return new FetchedResource($url, $response->status(), $body, $headers, $redirects, null, is_numeric($own) ? (float) $own : $seconds);
    }

    private static function shorten(string $message): string
    {
        return mb_strimwidth(preg_replace('/\s+/', ' ', $message) ?? $message, 0, 160, '…');
    }
}
