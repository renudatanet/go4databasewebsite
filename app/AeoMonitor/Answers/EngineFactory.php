<?php

namespace App\AeoMonitor\Answers;

use App\AeoMonitor\Answers\Engines\AnthropicEngine;
use App\AeoMonitor\Answers\Engines\GeminiEngine;
use App\AeoMonitor\Answers\Engines\OpenAiEngine;
use App\AeoMonitor\Answers\Engines\PerplexityEngine;
use App\AeoMonitor\Contracts\AnswerEngine;
use App\AeoMonitor\Contracts\AnswerJudge;
use App\AeoMonitor\Support\MonitorSettings;

/** Builds the assistants that are switched on and have a key, and the judge (Claude Opus when there is an Anthropic key). */
final class EngineFactory
{
    public const DEFAULT_MODELS = [
        'openai' => OpenAiEngine::DEFAULT_MODEL,
        'perplexity' => PerplexityEngine::DEFAULT_MODEL,
        'gemini' => GeminiEngine::DEFAULT_MODEL,
        'anthropic' => AnthropicEngine::DEFAULT_MODEL,
        'judge' => ClaudeJudge::DEFAULT_MODEL,
    ];

    public function __construct(private MonitorSettings $settings, private int $timeout)
    {
    }

    /** @return list<AnswerEngine> */
    public function engines(): array
    {
        $engines = [];
        foreach ($this->settings->activeEngines() as $key) {
            $engines[] = $this->make($key, (string) $this->settings->secret($key . '_key'));
        }

        return $engines;
    }

    public function make(string $key, string $apiKey): AnswerEngine
    {
        $model = $this->settings->model($key) ?? self::DEFAULT_MODELS[$key];

        return match ($key) {
            'openai' => new OpenAiEngine($apiKey, $model, $this->timeout),
            'perplexity' => new PerplexityEngine($apiKey, $model, $this->timeout),
            'gemini' => new GeminiEngine($apiKey, $model, $this->timeout),
            'anthropic' => new AnthropicEngine($apiKey, $model, $this->timeout),
        };
    }

    public function judge(): AnswerJudge
    {
        $key = $this->settings->secret('anthropic_key');
        if ($key === null) {
            return new TextJudge();
        }

        return new ClaudeJudge(new TextJudge(), $key, $this->settings->model('judge') ?? self::DEFAULT_MODELS['judge'], $this->timeout);
    }

    public function usesClaudeJudge(): bool
    {
        return $this->settings->hasSecret('anthropic_key');
    }
}
