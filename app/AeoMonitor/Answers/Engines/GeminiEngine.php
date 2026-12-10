<?php

namespace App\AeoMonitor\Answers\Engines;

use App\AeoMonitor\Answers\EngineAnswer;
use App\AeoMonitor\Answers\EngineException;

/**
 * Gemini's answer grounded in Google Search. Its source links are Google
 * redirect addresses; the title holds the source's domain, which is what the
 * judge matches on.
 */
final class GeminiEngine extends HttpEngine
{
    public const DEFAULT_MODEL = 'gemini-4-hydrogen';

    public function key(): string
    {
        return 'gemini';
    }

    public function ask(string $question): EngineAnswer
    {
        $model = rawurlencode($this->modelId);
        $json = $this->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
            'contents' => [['parts' => [['text' => $question]]]],
            'tools' => [['google_search' => (object) []]],
        ], ['x-goog-api-key' => $this->apiKey]);

        $candidate = $json['candidates'][0] ?? [];
        $text = implode('', array_map(fn ($p) => (string) ($p['text'] ?? ''), (array) ($candidate['content']['parts'] ?? [])));
        $citations = [];
        foreach ((array) ($candidate['groundingMetadata']['groundingChunks'] ?? []) as $chunk) {
            if (isset($chunk['web'])) {
                $citations[] = ['url' => (string) ($chunk['web']['uri'] ?? ''), 'title' => (string) ($chunk['web']['title'] ?? '')];
            }
        }
        if (trim($text) === '') {
            throw new EngineException('gemini: the response had no answer text' . (isset($candidate['finishReason']) ? ' (' . $candidate['finishReason'] . ')' : ''));
        }

        return new EngineAnswer($text, self::unique($citations), (string) ($json['modelVersion'] ?? $this->modelId));
    }
}
