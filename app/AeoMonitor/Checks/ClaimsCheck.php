<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/**
 * Claims that need proof (certifications, star ratings, "#1"): AI assistants
 * repeat them as fact. Each is flagged until the owner marks it verified.
 */
final class ClaimsCheck extends BaseCheck
{
    /** @param array<string, string> $patterns claim name => regex */
    public function __construct(private array $patterns)
    {
    }

    public function key(): string
    {
        return 'claims';
    }

    public function name(): string
    {
        return 'Claims that need proof';
    }

    public function run(SiteSnapshot $site): iterable
    {
        $verified = array_map('mb_strtolower', $site->verifiedClaims);
        foreach ($this->patterns as $claim => $pattern) {
            if ($this->isVerified($claim, $verified)) {
                continue;
            }
            $hits = [];
            foreach ($site->htmlPages() as $path => $page) {
                if (@preg_match($pattern, $page->visibleText(), $m)) {
                    $hits[$path] = $m[0];
                }
            }
            if ($hits === []) {
                continue;
            }
            $examples = array_unique(array_values($hits));
            yield $this->finding(
                'claim-' . substr(hash('crc32b', $claim), 0, 8), Severity::Warning,
                'Unconfirmed claim: ' . $claim,
                'Says ' . implode(', ', array_map(fn ($e) => self::quote($e, 40), array_slice($examples, 0, 3))) . ' on ' . implode(', ', array_keys($hits)) . '.',
                'Assistants quote claims like this as fact. If it is not true (or no longer true) it is a trust and legal risk; if it is true, it is worth backing with a link to the proof.',
                'If it is true, add "' . $claim . '" to "Verified claims" in AEO Monitor > Settings (and link the certificate or review page). If not, remove it from those pages.',
                null, 'admin.aeo.settings',
            );
        }
    }

    /** @param list<string> $verified */
    private function isVerified(string $claim, array $verified): bool
    {
        $claim = mb_strtolower($claim);
        foreach ($verified as $line) {
            if ($line !== '' && (str_contains($claim, $line) || str_contains($line, $claim))) {
                return true;
            }
        }

        return false;
    }
}
