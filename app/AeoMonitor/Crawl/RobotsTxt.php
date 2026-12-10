<?php

namespace App\AeoMonitor\Crawl;

/**
 * robots.txt read the way Google documents it (RFC 9309): a crawler obeys the
 * one group naming it (else the `*` group), and within it the longest
 * matching Allow/Disallow rule wins, Allow on a tie.
 */
final class RobotsTxt
{
    /** @var list<array{agents: list<string>, rules: list<array{allow: bool, path: string}>}> */
    private array $groups = [];
    /** @var list<string> */
    private array $sitemaps = [];

    public function __construct(public readonly string $content)
    {
        $this->parse($content);
    }

    /** Whether $agent may fetch $path. */
    public function allows(string $agent, string $path = '/'): bool
    {
        $rules = $this->rulesFor($agent);
        $best = null;
        foreach ($rules as $rule) {
            if ($rule['path'] === '' || !self::matches($rule['path'], $path)) {
                continue;
            }
            $length = strlen($rule['path']);
            if ($best === null || $length > $best['length'] || ($length === $best['length'] && $rule['allow'])) {
                $best = ['length' => $length, 'allow' => $rule['allow']];
            }
        }

        return $best === null || $best['allow'];
    }

    /** Whether a group names this crawler itself (not only through `*`). */
    public function names(string $agent): bool
    {
        $agent = strtolower($agent);
        foreach ($this->groups as $group) {
            if (in_array($agent, $group['agents'], true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public function sitemaps(): array
    {
        return $this->sitemaps;
    }

    /** @return list<array{allow: bool, path: string}> */
    private function rulesFor(string $agent): array
    {
        $agent = strtolower($agent);
        $own = [];
        $star = [];
        foreach ($this->groups as $group) {
            if (in_array($agent, $group['agents'], true)) {
                $own = array_merge($own, $group['rules']);
            } elseif (in_array('*', $group['agents'], true)) {
                $star = array_merge($star, $group['rules']);
            }
        }

        return $this->names($agent) ? $own : $star;
    }

    private static function matches(string $rule, string $path): bool
    {
        $anchored = str_ends_with($rule, '$');
        $pattern = preg_quote($anchored ? substr($rule, 0, -1) : $rule, '#');
        $pattern = str_replace('\*', '.*', $pattern);

        return (bool) preg_match('#^' . $pattern . ($anchored ? '$' : '') . '#', $path);
    }

    private function parse(string $content): void
    {
        $current = null;
        $lastWasAgent = false;
        foreach (preg_split('/\r\n|\r|\n/', $content) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line) ?? '');
            if ($line === '' || !str_contains($line, ':')) {
                continue;
            }
            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);

            if ($field === 'user-agent') {
                if (!$lastWasAgent || $current === null) {
                    $this->groups[] = ['agents' => [], 'rules' => []];
                    $current = array_key_last($this->groups);
                }
                $this->groups[$current]['agents'][] = strtolower($value);
                $lastWasAgent = true;
                continue;
            }
            $lastWasAgent = false;

            if ($field === 'sitemap') {
                $this->sitemaps[] = $value;
            } elseif (($field === 'allow' || $field === 'disallow') && $current !== null) {
                $this->groups[$current]['rules'][] = ['allow' => $field === 'allow', 'path' => $value];
            }
        }
    }
}
