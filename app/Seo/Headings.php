<?php

namespace App\Seo;

/**
 * Keeps a page to one <h1>.
 *
 * Custom pages (Pages records) already get their title as the breadcrumb's
 * <h1>, and several of their bodies open with an <h1> of their own, so
 * /privacy-policy, /terms-of-services and /gdpr-ccpa had two. A body <h1>
 * becomes an <h2> with Bootstrap's `h1` class, so it keeps its size.
 */
final class Headings
{
    public static function demoteH1(?string $html): string
    {
        $html = (string) $html;
        if (stripos($html, '<h1') === false) {
            return $html;
        }

        $html = preg_replace_callback('#<h1(\s[^>]*)?>#i', function ($m) {
            $attributes = $m[1] ?? '';
            if (preg_match('#\sclass\s*=\s*(["\'])(.*?)\1#is', $attributes)) {
                $attributes = preg_replace('#(\sclass\s*=\s*["\'])#i', '$1h1 ', $attributes, 1);
            } else {
                $attributes = ' class="h1"' . $attributes;
            }

            return '<h2' . $attributes . '>';
        }, $html);

        return preg_replace('#</h1\s*>#i', '</h2>', $html);
    }
}
