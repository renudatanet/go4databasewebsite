<?php

namespace App\AeoMonitor\Answers;

use App\AeoMonitor\Contracts\AnswerJudge;

/**
 * A judge that only reads the text: finds our name, our links and the
 * competitors' names. It cannot tell whether facts are right ("unchecked");
 * the Claude judge does that when an Anthropic key is set.
 */
final class TextJudge implements AnswerJudge
{
    public function judge(string $question, EngineAnswer $answer, JudgeBrief $brief): Verdict
    {
        $text = $answer->text;
        $brandAt = self::firstAt($text, self::brandPattern($brief->brand));
        $mentioned = $brandAt !== null;

        $linked = false;
        foreach ($answer->citations as $citation) {
            $host = strtolower((string) parse_url($citation['url'], PHP_URL_HOST));
            $bare = preg_replace('/^www\./', '', $brief->host);
            if (($host !== '' && ($host === $bare || str_ends_with($host, '.' . $bare))) || str_contains(strtolower($citation['title']), $bare)) {
                $linked = true;
                break;
            }
        }
        // The address written out in the answer ("go4database.com", with or without https://) counts too.
        if (!$linked && preg_match('#(?<![\w.-])(https?://)?(www\.)?' . preg_quote(preg_replace('/^www\./', '', $brief->host), '#') . '\b#i', $text)) {
            $linked = true;
        }

        $found = [];
        foreach ($brief->competitors as $name) {
            $at = self::firstAt($text, self::brandPattern($name));
            if ($at !== null) {
                $found[$name] = $at;
            }
        }
        asort($found);
        $position = null;
        if ($mentioned) {
            $position = 1 + count(array_filter($found, fn ($at) => $at < $brandAt));
        }

        return new Verdict($mentioned, $linked, $mentioned ? 'unchecked' : 'na', $position, array_keys($found), '', 'text');
    }

    /** "Apollo.io" also matches "Apollo io" / "Apollo"; "Go4Database" also "Go4 Database". */
    public static function brandPattern(string $name): string
    {
        $core = preg_replace('/\.(io|ai|com|co)$/i', '', trim($name)) ?? $name;
        $parts = preg_split('/[\s.\-]+/', $core) ?: [$core];
        $parts = preg_split('/(?<=[a-z])(?=\d)|(?<=\d)(?=[a-z])/i', implode(' ', $parts)) ?: $parts;
        $pattern = implode('[\s.\-]?', array_map(fn ($p) => preg_quote(trim($p), '/'), array_filter(array_map('trim', $parts))));

        return '/(?<![\pL\pN])' . $pattern . '(?![\pL\pN])/iu';
    }

    private static function firstAt(string $text, string $pattern): ?int
    {
        return preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE) ? (int) $m[0][1] : null;
    }
}
