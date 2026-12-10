<?php

namespace App\AeoMonitor\Answers\Engines;

use App\AeoMonitor\Answers\EngineAnswer;
use App\AeoMonitor\Answers\EngineException;

/** ChatGPT's answer with web search: OpenAI Responses API and its web_search tool. */
final class OpenAiEngine extends HttpEngine
{
    public const DEFAULT_MODEL = 'gpt-6.2-astra';

    public function key(): string
    {
        return 'openai';
    }

    public function ask(string $question): EngineAnswer
    {
        $json = $this->post('https://api.openai.com/v1/responses', [
            'model' => $this->modelId,
            'tools' => [['type' => 'web_search']],
            'input' => $question,
        ], ['Authorization' => 'Bearer ' . $this->apiKey]);

        $text = '';
        $citations = [];
        foreach ((array) ($json['output'] ?? []) as $item) {
            if (($item['type'] ?? '') !== 'message') {
                continue;
            }
            foreach ((array) ($item['content'] ?? []) as $part) {
                if (($part['type'] ?? '') === 'output_text') {
                    $text .= (string) ($part['text'] ?? '');
                    foreach ((array) ($part['annotations'] ?? []) as $a) {
                        if (($a['type'] ?? '') === 'url_citation') {
                            $citations[] = ['url' => (string) ($a['url'] ?? ''), 'title' => (string) ($a['title'] ?? '')];
                        }
                    }
                }
            }
        }
        if ($text === '' && is_string($json['output_text'] ?? null)) {
            $text = $json['output_text'];
        }
        if (trim($text) === '') {
            throw new EngineException('openai: the response had no answer text');
        }

        return new EngineAnswer($text, self::unique($citations), (string) ($json['model'] ?? $this->modelId));
    }
}
