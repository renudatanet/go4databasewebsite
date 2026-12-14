<?php

namespace App\Seo;

/**
 * Completes the head that partials/og-meta prints.
 *
 * og-meta is ~2,000 lines of per-page branches, and most branches print a
 * title and a description but no social-card tags and no structured data.
 * Rather than add the same lines to every branch, the header captures what
 * og-meta printed and passes it through here, which only ever adds what is
 * missing: anything a page or an admin field already prints is left alone.
 */
final class HeadTags
{
    /**
     * @param array<string, mixed> $data the view's variables
     */
    public static function complete(string $head, ?string $route, array $data, string $canonical, string $lang): string
    {
        try {
            $head = self::tidyTitle($head);
            $title = self::text(self::match('#<title[^>]*>(.*?)</title>#is', $head));
            $description = self::text(self::match('#<meta\s+name="description"\s+content="([^"]*)"#i', $head));

            $add = [];
            if (!self::has($head, 'og:title') && preg_match('/\pL/u', $title)) {
                $add[] = self::property('og:title', $title);
            }
            if (!self::has($head, 'og:description') && $description !== '') {
                $add[] = self::property('og:description', $description);
            }
            if (!self::has($head, 'og:url')) {
                $add[] = self::property('og:url', $canonical);
            }
            if (!self::has($head, 'og:type')) {
                $add[] = self::property('og:type', 'website');
            }
            if (!self::has($head, 'og:site_name')) {
                $add[] = self::property('og:site_name', 'Go4Database');
            }
            $image = self::match('#property="og:image"\s+content="([^"]*)"#i', $head);
            if ($image === '' && ($image = self::defaultImage()) !== '') {
                $add[] = self::property('og:image', $image);
            }
            if (!self::has($head, 'twitter:card')) {
                $add[] = '<meta name="twitter:card" content="' . ($image !== '' ? 'summary_large_image' : 'summary') . '">';
            }

            $graphs = [];
            if (stripos($head, 'application/ld+json') === false) {
                $graphs[] = PageSchema::forPage($route, $data, $title, $description, $canonical);
            }
            // The homepage's schema is an admin field; its FAQ is added beside it.
            if ($route === 'homepage' && stripos($head, '"FAQPage"') === false) {
                $graphs[] = PageSchema::homeFaq($lang, $canonical);
            }
            foreach (array_filter($graphs) as $graph) {
                $add[] = '<script type="application/ld+json">' . json_encode(
                    ['@context' => 'https://schema.org', '@graph' => $graph],
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
                ) . '</script>';
            }

            return $add ? $head . "\n    " . implode("\n    ", $add) . "\n" : $head;
        } catch (\Throwable $e) {
            // Never let an extra tag cost the page its head.
            report($e);

            return $head;
        }
    }

    /** "Affiliate Program\n      -      Site" becomes "Affiliate Program - Site". */
    private static function tidyTitle(string $head): string
    {
        return preg_replace_callback('#(<title[^>]*>)(.*?)(</title>)#is', function ($m) {
            return $m[1] . trim(preg_replace('/\s+/u', ' ', $m[2])) . $m[3];
        }, $head, 1);
    }

    private static function has(string $head, string $name): bool
    {
        return (bool) preg_match('#(property|name)="' . preg_quote($name, '#') . '"#i', $head);
    }

    private static function match(string $pattern, string $head): string
    {
        return preg_match($pattern, $head, $m) ? $m[1] : '';
    }

    /** Decoded, single-spaced text of an already escaped attribute or element. */
    private static function text(string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private static function property(string $name, string $content): string
    {
        return '<meta property="' . $name . '" content="' . e($content) . '">';
    }

    /** The built-in share image, used while General Settings has none. */
    public const BUILT_IN_IMAGE = 'assets/frontend/images/share-default.png';

    /** General Settings' site-wide Open Graph image, else the built-in one. */
    private static function defaultImage(): string
    {
        $id = get_static_option('og_meta_image_for_site');
        $set = $id ? (string) (get_attachment_image_by_id($id, 'full', true)['img_url'] ?? '') : '';
        if ($set !== '') {
            return $set;
        }
        // Live serves public_html (beside @core), locally it is public/.
        $served = dirname(base_path()) . '/' . self::BUILT_IN_IMAGE;

        return is_file($served) || is_file(public_path(self::BUILT_IN_IMAGE)) ? asset(self::BUILT_IN_IMAGE) : '';
    }
}
