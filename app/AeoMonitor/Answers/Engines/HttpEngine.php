<?php

namespace App\AeoMonitor\Answers\Engines;

use App\AeoMonitor\Answers\EngineException;
use App\AeoMonitor\Contracts\AnswerEngine;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Shared HTTP handling for the assistant APIs: JSON in, JSON out, errors without secrets. */
abstract class HttpEngine implements AnswerEngine
{
    public function __construct(protected string $apiKey, protected string $modelId, protected int $timeout)
    {
    }

    public function model(): string
    {
        return $this->modelId;
    }

    /** @param array<string, string> $headers */
    protected function post(string $url, array $body, array $headers): array
    {
        try {
            $response = Http::withHeaders($headers)->timeout($this->timeout)->acceptJson()->asJson()->post($url, $body);
        } catch (ConnectionException $e) {
            throw new EngineException($this->key() . ': could not connect (' . mb_strimwidth($e->getMessage(), 0, 120, '…') . ')');
        }

        return $this->decode($response);
    }

    private function decode(Response $response): array
    {
        $json = $response->json();
        if ($response->failed()) {
            $raw = is_array($json) ? ($json['error']['message'] ?? $json['error'] ?? $json['message'] ?? '') : '';
            $message = is_string($raw) ? $raw : (string) json_encode($raw);
            throw new EngineException($this->key() . ': HTTP ' . $response->status() . ($message !== '' ? ' — ' . mb_strimwidth(str_replace($this->apiKey, '***', $message), 0, 240, '…') : ''));
        }
        if (!is_array($json)) {
            throw new EngineException($this->key() . ': the answer was not JSON');
        }

        return $json;
    }

    /**
     * @param list<array{url: string, title: string}> $citations
     * @return list<array{url: string, title: string}> unique by address
     */
    protected static function unique(array $citations): array
    {
        $seen = [];
        foreach ($citations as $c) {
            if (is_string($c['url'] ?? null) && $c['url'] !== '' && !isset($seen[$c['url']])) {
                $seen[$c['url']] = ['url' => $c['url'], 'title' => (string) ($c['title'] ?? '')];
            }
        }

        return array_values($seen);
    }
}
