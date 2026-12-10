<?php

namespace App\AeoMonitor\Crawl;

use App\AeoMonitor\Data\FetchedResource;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * One fetched page, read the way a crawler reads it: what is before the
 * doctype, the title, meta tags, headings, canonical, structured data and
 * the visible words. Parsed once, lazily; every check reads the same result.
 */
final class PageDocument
{
    private ?DOMXPath $xpath = null;
    private bool $parsed = false;
    /** @var array<string, list<string>> */
    private array $metas = [];
    /** @var list<array{raw: string, data: mixed}> */
    private array $jsonLd = [];
    /** @var list<array<string, mixed>>|null */
    private ?array $nodes = null;
    private ?string $text = null;

    public function __construct(
        public readonly string $path,
        public readonly FetchedResource $response,
    ) {
    }

    public function html(): string
    {
        return $this->response->body;
    }

    public function isHtml(): bool
    {
        $type = (string) $this->response->header('content-type');

        return $this->response->ok() && ($type === '' || str_contains($type, 'html'));
    }

    /** Anything printed before `<!DOCTYPE`, trimmed; null when the page has no doctype. */
    public function textBeforeDoctype(): ?string
    {
        $html = ltrim($this->html(), "\xEF\xBB\xBF");
        $at = stripos($html, '<!doctype');
        if ($at === false) {
            return null;
        }

        return trim(substr($html, 0, $at));
    }

    public function hasDoctype(): bool
    {
        return stripos($this->html(), '<!doctype') !== false;
    }

    public function lang(): string
    {
        return $this->attr('//html', 'lang');
    }

    public function title(): ?string
    {
        $node = $this->query('//head/title')[0] ?? $this->query('//title')[0] ?? null;

        return $node ? self::clean($node->textContent) : null;
    }

    public function titleCount(): int
    {
        return count($this->query('//head/title'));
    }

    /** The first value of a `<meta name|property="…">`, null when absent. */
    public function meta(string $name): ?string
    {
        $this->parse();

        return $this->metas[strtolower($name)][0] ?? null;
    }

    public function metaCount(string $name): int
    {
        $this->parse();

        return count($this->metas[strtolower($name)] ?? []);
    }

    public function canonical(): ?string
    {
        foreach ($this->query('//link[@rel]') as $link) {
            if (in_array('canonical', preg_split('/\s+/', strtolower($link->getAttribute('rel'))), true)) {
                return trim($link->getAttribute('href'));
            }
        }

        return null;
    }

    /** Meta robots and the X-Robots-Tag header together, lower case. */
    public function robots(): string
    {
        return strtolower(trim(implode(', ', array_filter([
            $this->meta('robots'),
            $this->meta('googlebot'),
            $this->response->header('x-robots-tag'),
        ]))));
    }

    public function isNoindex(): bool
    {
        return (bool) preg_match('/\b(noindex|none)\b/', $this->robots());
    }

    /** @return list<string> the text of every h1 */
    public function h1s(): array
    {
        return array_map(fn (DOMElement $h) => self::clean($h->textContent), $this->query('//body//h1'));
    }

    /** @return list<array{raw: string, data: mixed}> each JSON-LD block; data is null when it does not parse */
    public function jsonLdBlocks(): array
    {
        $this->parse();

        return $this->jsonLd;
    }

    /**
     * Every typed node in the JSON-LD, nested ones included, with `@graph`
     * unwrapped: what Google and assistants actually read.
     *
     * @return list<array<string, mixed>>
     */
    public function nodes(): array
    {
        if ($this->nodes === null) {
            $this->nodes = [];
            foreach ($this->jsonLdBlocks() as $block) {
                if (is_array($block['data'])) {
                    $this->collect($block['data']);
                }
            }
        }

        return $this->nodes;
    }

    /** @return list<string> distinct schema types found in JSON-LD and microdata */
    public function schemaTypes(): array
    {
        $types = [];
        foreach ($this->nodes() as $node) {
            foreach ((array) $node['@type'] as $type) {
                $types[] = (string) $type;
            }
        }
        foreach ($this->microdataTypes() as $type) {
            $types[] = $type;
        }
        $types = array_values(array_unique($types));
        sort($types);

        return $types;
    }

    /** @return list<string> types declared with `itemtype` */
    public function microdataTypes(): array
    {
        $types = [];
        foreach ($this->query('//*[@itemtype]') as $el) {
            foreach (preg_split('/\s+/', trim($el->getAttribute('itemtype'))) as $url) {
                if ($url !== '') {
                    $types[] = basename(rtrim($url, '/'));
                }
            }
        }

        return array_values(array_unique($types));
    }

    /** @return list<array<string, mixed>> nodes of one type (or any of several) */
    public function nodesOfType(string ...$types): array
    {
        return array_values(array_filter($this->nodes(), function (array $node) use ($types) {
            return array_intersect(array_map('strval', (array) $node['@type']), $types) !== [];
        }));
    }

    /** Visible words: the body without scripts, styles and templates. */
    public function visibleText(): string
    {
        if ($this->text === null) {
            $body = $this->query('//body')[0] ?? null;
            if ($body === null) {
                return $this->text = '';
            }
            $clone = $body->cloneNode(true);
            $doc = new DOMDocument();
            $doc->appendChild($doc->importNode($clone, true));
            $xp = new DOMXPath($doc);
            foreach (iterator_to_array($xp->query('//script|//style|//noscript|//template|//svg')) as $junk) {
                $junk->parentNode?->removeChild($junk);
            }
            // A space after every element, so "<li>Home</li><li>About</li>" reads as two words.
            foreach (iterator_to_array($xp->query('//*')) as $element) {
                $element->appendChild($doc->createTextNode(' '));
            }
            $this->text = self::clean($doc->textContent);
        }

        return $this->text;
    }

    public function wordCount(): int
    {
        // Letters and digits in any script ("2026", "ДАННЫЕ" and "e-mail" each count once).
        return preg_match_all('/[\pL\pN]+(?:[\'’-][\pL\pN]+)*/u', $this->visibleText());
    }

    /** The page's SEO head in a few fields, to notice when any of it changes. */
    public function signature(): array
    {
        return [
            'title' => (string) $this->title(),
            'description' => (string) $this->meta('description'),
            'canonical' => (string) $this->canonical(),
            'robots' => $this->robots(),
            'h1' => implode(' | ', $this->h1s()),
            'schema' => implode(', ', $this->schemaTypes()),
            'og_image' => (string) $this->meta('og:image'),
        ];
    }

    public static function clean(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }

    /** @return list<DOMElement> */
    private function query(string $xpath): array
    {
        $this->parse();
        if ($this->xpath === null) {
            return [];
        }
        $found = $this->xpath->query($xpath);

        return $found === false ? [] : array_values(array_filter(iterator_to_array($found), fn ($n) => $n instanceof DOMElement));
    }

    private function attr(string $xpath, string $name): string
    {
        $node = $this->query($xpath)[0] ?? null;

        return $node ? trim($node->getAttribute($name)) : '';
    }

    private function parse(): void
    {
        if ($this->parsed) {
            return;
        }
        $this->parsed = true;
        $html = $this->html();
        if ($html === '' || !$this->isHtml()) {
            return;
        }

        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $this->xpath = new DOMXPath($doc);

        foreach ($this->xpath->query('//meta') as $meta) {
            /** @var DOMElement $meta */
            $key = strtolower(trim($meta->getAttribute('name') ?: $meta->getAttribute('property')));
            if ($key !== '' && $meta->hasAttribute('content')) {
                $this->metas[$key][] = self::clean($meta->getAttribute('content'));
            }
        }

        foreach ($this->xpath->query('//script') as $script) {
            /** @var DOMElement $script */
            if (strtolower(trim($script->getAttribute('type'))) !== 'application/ld+json') {
                continue;
            }
            $raw = trim($script->textContent);
            $data = json_decode($raw, true);
            $this->jsonLd[] = ['raw' => $raw, 'data' => json_last_error() === JSON_ERROR_NONE ? $data : null];
        }
    }

    private function collect(mixed $value): void
    {
        if (!is_array($value)) {
            return;
        }
        if (isset($value['@type'])) {
            $this->nodes[] = $value;
        }
        foreach ($value as $key => $child) {
            if (is_array($child) && $key !== '@context') {
                $this->collect($child);
            }
        }
    }

    /**
     * A company's phone numbers or emails: on the node itself and in its
     * contactPoint(s), where the site's Organization keeps the phone.
     *
     * @param array<string, mixed> $node
     * @return list<string>
     */
    public static function contactValues(array $node, string $field): array
    {
        $values = [];
        $points = $node['contactPoint'] ?? [];
        $points = is_array($points) && !array_is_list($points) ? [$points] : (array) $points;
        foreach (array_merge([$node], array_filter($points, 'is_array')) as $holder) {
            foreach ((array) ($holder[$field] ?? []) as $value) {
                if (is_string($value) && trim($value) !== '') {
                    $values[] = trim($value);
                }
            }
        }

        return array_values(array_unique($values));
    }
}
