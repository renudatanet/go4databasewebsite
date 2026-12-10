<?php

namespace Tests\AeoMonitor;

/**
 * A small healthy site to start from: every page passes every check, so a
 * test changes one thing and sees exactly one problem appear.
 */
final class SiteFixture
{
    public const BASE = 'https://www.example-site.test';
    public const PAGES = ['/', '/about', '/pricing'];
    public const EMAIL = 'hello@example-site.test';

    public static function page(string $path, array $o = []): string
    {
        $name = $path === '/' ? 'Home' : ucfirst(trim($path, '/'));
        $title = $o['title'] ?? "Go4Database {$name}: verified B2B contact data";
        $description = $o['description'] ?? "Go4Database {$name} page. Verified B2B emails and phone numbers for sales teams, with GDPR and CCPA compliant sourcing.";
        $canonical = array_key_exists('canonical', $o) ? $o['canonical'] : self::BASE . $path;
        $h1 = array_key_exists('h1', $o) ? $o['h1'] : "{$name} at Go4Database";
        $robots = $o['robots'] ?? 'index, follow';
        $org = ['@type' => 'Organization', '@id' => self::BASE . '/#organization', 'name' => 'Go4Database', 'url' => self::BASE . '/', 'logo' => self::BASE . '/logo.png', 'email' => self::EMAIL,
            'sameAs' => ['https://www.linkedin.com/company/go4database', 'https://x.com/go4database', 'https://www.facebook.com/go4database']];
        $graph = [$org, ['@type' => 'WebPage', '@id' => self::BASE . $path, 'name' => $title]];
        if ($path === '/') {
            $graph[] = ['@type' => 'WebSite', '@id' => self::BASE . '/#website', 'name' => 'Go4Database', 'url' => self::BASE . '/'];
            $graph[] = ['@type' => 'FAQPage', 'mainEntity' => [['@type' => 'Question', 'name' => 'What is Go4Database?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'A B2B contact data provider.']]]];
        }
        if ($path === '/pricing') {
            $graph[] = ['@type' => 'Product', 'name' => 'Go4Database Pro', 'offers' => ['@type' => 'Offer', 'price' => '49', 'priceCurrency' => 'USD']];
        }
        $schema = $o['schema'] ?? json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES);
        $body = $o['body'] ?? ($path === '/pricing' ? 'Pro plan: $49 per month. ' : '') . str_repeat('Go4Database helps sales teams reach the right buyers with verified contact data and clear pricing. ', 30);
        $extra = $o['head'] ?? '';

        return <<<HTML
<!DOCTYPE html>
<html lang="en-US">
<head>
<meta charset="utf-8">
<title>{$title}</title>
<meta name="description" content="{$description}">
<meta name="robots" content="{$robots}">
<link rel="canonical" href="{$canonical}">
<meta property="og:title" content="{$title}">
<meta property="og:description" content="{$description}">
<meta property="og:url" content="{$canonical}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Go4Database">
<meta property="og:image" content="https://www.example-site.test/share.png">
<meta name="twitter:card" content="summary_large_image">
<script type="application/ld+json">{$schema}</script>
{$extra}
</head>
<body>
<h1>{$h1}</h1>
<p>{$body}</p>
</body>
</html>
HTML;
    }

    public static function robots(string $extra = ''): string
    {
        return "User-agent: *\nAllow: /\n{$extra}\nSitemap: " . self::BASE . "/sitemap.xml\n";
    }

    public static function sitemapIndex(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            . '<sitemap><loc>' . self::BASE . '/pages_sitemap.xml</loc><lastmod>2026-12-01</lastmod></sitemap></sitemapindex>';
    }

    public static function pagesSitemap(array $paths = self::PAGES): string
    {
        $urls = '';
        foreach ($paths as $p) {
            $urls .= '<url><loc>' . self::BASE . $p . '</loc><lastmod>2026-12-01</lastmod></url>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $urls . '</urlset>';
    }

    public static function llms(): string
    {
        return "# Go4Database\n\n> Verified B2B contact data.\n\n## Pages\n\n- [About](" . self::BASE . "/about): who we are\n- [Pricing](" . self::BASE . "/pricing): plans\n";
    }

    /** A healthy site in a fake fetcher. */
    public static function fetcher(): FakeFetcher
    {
        $f = new FakeFetcher();
        foreach (self::PAGES as $p) {
            $f->set(self::BASE . $p, self::page($p));
        }
        $f->set(self::BASE . '/robots.txt', self::robots(), 200, ['content-type' => 'text/plain']);
        $f->set(self::BASE . '/llms.txt', self::llms(), 200, ['content-type' => 'text/plain']);
        $f->set(self::BASE . '/sitemap.xml', self::sitemapIndex(), 200, ['content-type' => 'application/xml']);
        $f->set(self::BASE . '/pages_sitemap.xml', self::pagesSitemap(), 200, ['content-type' => 'application/xml']);

        return $f;
    }
}
