<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/** /llms.txt exists, follows the format, and every link in it works directly. */
final class LlmsTxtCheck extends BaseCheck
{
    public function key(): string
    {
        return 'llms-txt';
    }

    public function name(): string
    {
        return 'llms.txt';
    }

    public function run(SiteSnapshot $site): iterable
    {
        $llms = $site->llms;
        if (!$llms->ok()) {
            yield $this->finding(
                'missing', Severity::Info,
                'llms.txt does not load (' . $llms->describe() . ')',
                'Fetching ' . $site->url('/llms.txt') . ' answered ' . $llms->describe() . '.',
                'llms.txt is a short map of the site for AI tools. Google does not use it, so it is a small signal, but some assistants and agents read it.',
                'The file lives in public_html on the server (a copy is in git at public/llms.txt); put it back.',
            );

            return;
        }
        if (!preg_match('/^\s*#\s+\S/', $llms->body)) {
            yield $this->finding(
                'format', Severity::Info,
                'llms.txt does not start with a "# Site name" heading',
                'First line: ' . self::quote(strtok($llms->body, "\n") ?: ''),
                'The llms.txt format starts with one H1 naming the site; tools may skip a file without it.',
                'Make the first line "# ' . $site->brand . '" followed by a "> one-line summary".',
            );
        }

        $broken = [];
        $moved = [];
        foreach ($site->llmsLinks as $url => $result) {
            if (!$result->ok()) {
                // Other sites (LinkedIn, X…) often refuse robots; only a real 404/410 there means the link is dead.
                $own = strtolower((string) parse_url($url, PHP_URL_HOST)) === $site->host();
                if ($own || in_array($result->status, [404, 410], true)) {
                    $broken[$url] = $result->describe();
                }
            } elseif ($result->redirects !== []) {
                $moved[$url] = $result->redirects[array_key_last($result->redirects)]; // end() would write to a readonly property
            }
        }
        if ($broken !== []) {
            yield $this->finding(
                'broken-links', Severity::Warning,
                count($broken) === 1 ? '1 link in llms.txt does not work' : count($broken) . ' links in llms.txt do not work',
                implode("\n", array_map(fn ($u, $s) => $u . ' → ' . $s, array_keys(array_slice($broken, 0, 30, true)), array_slice($broken, 0, 30, true))) . (count($broken) > 30 ? "\n…" : ''),
                'Tools that read llms.txt follow its links. Dead links waste their visit and send them away empty-handed.',
                'Edit public_html/llms.txt (and public/llms.txt in git): remove these links or replace them with the pages\' current addresses.',
            );
        }
        if ($moved !== []) {
            yield $this->finding(
                'redirected-links', Severity::Info,
                count($moved) === 1 ? '1 link in llms.txt redirects' : count($moved) . ' links in llms.txt redirect',
                implode("\n", array_map(fn ($u, $t) => $u . ' → ' . $t, array_keys(array_slice($moved, 0, 30, true)), array_slice($moved, 0, 30, true))),
                'A redirect still works but costs a step; direct links are read more reliably.',
                'Replace each link in llms.txt with the address it ends up at.',
            );
        }
    }
}
