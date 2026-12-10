<?php

namespace App\AeoMonitor\Answers;

use App\AeoMonitor\Answers\Engines\AnthropicEngine;
use App\AeoMonitor\Contracts\AnswerJudge;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Claude Opus reads the answer next to our confirmed facts and decides
 * whether what it says about us is right. Mentions, links and competitor
 * order come from the text judge (exact, free); Claude adds the facts
 * verdict. Only the question, the public answer and the owner's confirmed
 * public company facts are sent. If Claude fails, the text verdict stands.
 */
final class ClaudeJudge implements AnswerJudge
{
    public const DEFAULT_MODEL = 'claude-opus-5-5';

    public function __construct(
        private TextJudge $text,
        private string $apiKey,
        private string $model,
        private int $timeout,
    ) {
    }

    public function judge(string $question, EngineAnswer $answer, JudgeBrief $brief): Verdict
    {
        $base = $this->text->judge($question, $answer, $brief);
        if (!$base->mentioned) {
            return $base;
        }
        try {
            $response = Http::withHeaders(AnthropicEngine::headers($this->apiKey))->timeout($this->timeout)->asJson()
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => $this->model,
                    'max_tokens' => 600,
                    'system' => 'You check what an AI assistant said about a company against the company\'s confirmed facts. Reply with JSON only.',
                    'messages' => [['role' => 'user', 'content' => $this->prompt($question, $answer, $brief)]],
                ]);
            $text = '';
            foreach ((array) $response->json('content') as $block) {
                $text .= ($block['type'] ?? '') === 'text' ? (string) $block['text'] : '';
            }
            $data = self::json($text);
            if (!$response->successful() || $data === null) {
                return $base;
            }
            $facts = in_array($data['facts'] ?? null, ['yes', 'partly', 'no'], true) ? $data['facts'] : 'unchecked';

            return new Verdict(
                $base->mentioned, $base->linked, $facts, $base->position, $base->competitors,
                mb_substr(trim((string) ($data['wrong'] ?? '')), 0, 1000), 'claude',
            );
        } catch (Throwable $e) {
            report($e);

            return $base;
        }
    }

    private function prompt(string $question, EngineAnswer $answer, JudgeBrief $brief): string
    {
        $facts = $brief->facts === []
            ? '(none confirmed yet: judge only what is clearly wrong about what the company is, e.g. calling it something it is not)'
            : implode("\n", array_map(fn ($k, $v) => "- {$k}: {$v}", array_keys($brief->facts), $brief->facts));

        return <<<TXT
Company: {$brief->brand} ({$brief->host}), a B2B contact data and lead generation platform.
Confirmed facts:
{$facts}

Question asked: {$question}

The assistant's answer:
<<<
{$answer->text}
>>>

What does the answer say about {$brief->brand}? Compare it with the confirmed facts.
Return JSON: {"facts": "yes" | "partly" | "no", "wrong": "each wrong or doubtful statement about {$brief->brand}, short, or empty"}
- "yes": nothing it says about {$brief->brand} is wrong.
- "partly": some of it is wrong or out of date.
- "no": mostly wrong.
Do not judge what it says about other companies.
TXT;
    }

    /** The first JSON object in a reply, also when wrapped in a code fence. */
    private static function json(string $text): ?array
    {
        if (!preg_match('/\{.*\}/s', $text, $m)) {
            return null;
        }
        $data = json_decode($m[0], true);

        return is_array($data) ? $data : null;
    }
}
