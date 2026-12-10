<?php

namespace App\AeoMonitor\Answers\Engines;

use App\AeoMonitor\Answers\EngineAnswer;
use App\AeoMonitor\Answers\EngineException;

/** Claude's answer with web search: Anthropic Messages API and its web_search tool. */
final class AnthropicEngine extends HttpEngine
{
    public const DEFAULT_MODEL = 'claude-sonnet-5-5';
    public const API_VERSION = '2023-06-01';
    /** At most 2 requests of at most 3 searches each: what config's cost estimate for one question covers. */
    private const MAX_TURNS = 2;

    public function key(): string
    {
        return 'anthropic';
    }

    public function ask(string $question): EngineAnswer
    {
        $messages = [['role' => 'user', 'content' => $question]];
        $content = [];
        for ($turn = 0; $turn < self::MAX_TURNS; $turn++) {
            $json = $this->post('https://api.anthropic.com/v1/messages', [
                'model' => $this->modelId,
                'max_tokens' => 2048,
                'messages' => $messages,
                'tools' => [['type' => 'web_search_20250305', 'name' => 'web_search', 'max_uses' => 3]],
            ], self::headers($this->apiKey));
            $content = array_merge($content, (array) ($json['content'] ?? []));
            // A long search can pause; sending the reply back lets it continue.
            if (($json['stop_reason'] ?? '') !== 'pause_turn') {
                break;
            }
            $messages[] = ['role' => 'assistant', 'content' => $json['content'] ?? []];
        }

        $text = '';
        $citations = [];
        foreach ($content as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text .= (string) ($block['text'] ?? '');
                foreach ((array) ($block['citations'] ?? []) as $c) {
                    $citations[] = ['url' => (string) ($c['url'] ?? ''), 'title' => (string) ($c['title'] ?? '')];
                }
            }
        }
        if (trim($text) === '') {
            throw new EngineException('anthropic: the response had no answer text');
        }

        return new EngineAnswer($text, self::unique($citations), $this->modelId);
    }

    /** @return array<string, string> */
    public static function headers(string $key): array
    {
        return ['x-api-key' => $key, 'anthropic-version' => self::API_VERSION];
    }
}
