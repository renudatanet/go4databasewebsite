<?php

namespace App\AeoMonitor\Answers\Engines;

use App\AeoMonitor\Answers\EngineAnswer;
use App\AeoMonitor\Answers\EngineException;

/**
 * Perplexity's answer: the Agent API (Sonar chat completions ended on
 * 2026-09-27). Reads the older chat shape too, in case the account still
 * answers with it.
 */
final class PerplexityEngine extends HttpEngine
{
    public const DEFAULT_MODEL = 'perplexity/sonar';

    public function key(): string
    {
        return 'perplexity';
    }

    public function ask(string $question): EngineAnswer
    {
        $json = $this->post('https://api.perplexity.ai/v1/responses', [
            'model' => $this->modelId,
            'input' => $question,
            'tools' => [['type' => 'web_search']],
        ], ['Authorization' => 'Bearer ' . $this->apiKey]);

        $text = '';
        $citations = [];
        foreach ((array) ($json['output'] ?? []) as $item) {
            $type = $item['type'] ?? '';
            if ($type === 'search_results') {
                foreach ((array) ($item['results'] ?? []) as $r) {
                    $citations[] = ['url' => (string) ($r['url'] ?? ''), 'title' => (string) ($r['title'] ?? '')];
                }
            } elseif ($type === 'message') {
                foreach ((array) ($item['content'] ?? []) as $part) {
                    if (($part['type'] ?? '') === 'output_text') {
                        $text .= (string) ($part['text'] ?? '');
                    }
                }
            }
        }
        // Older chat-completions shape.
        if ($text === '' && isset($json['choices'][0]['message']['content'])) {
            $text = (string) $json['choices'][0]['message']['content'];
            foreach ((array) ($json['search_results'] ?? []) as $r) {
                $citations[] = ['url' => (string) ($r['url'] ?? ''), 'title' => (string) ($r['title'] ?? '')];
            }
            foreach ((array) ($json['citations'] ?? []) as $url) {
                $citations[] = ['url' => (string) $url, 'title' => ''];
            }
        }
        if (trim($text) === '') {
            throw new EngineException('perplexity: the response had no answer text');
        }

        return new EngineAnswer($text, self::unique($citations), (string) ($json['model'] ?? $this->modelId));
    }
}
