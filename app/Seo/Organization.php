<?php

namespace App\Seo;

/**
 * The one Organization node of the site's structured data.
 *
 * Every page's JSON-LD names the company through the same @id, so search
 * engines and AI assistants see one company instead of several. The values
 * are the ones the hand-written blocks in partials/og-meta already use.
 */
final class Organization
{
    public const LOGO = '/assets/uploads/media-uploader/go4database-logo1751528079.png';

    public const SAME_AS = [
        'https://www.facebook.com/Go4Database',
        'https://twitter.com/go4database',
        'https://www.instagram.com/go4database/',
        'https://www.youtube.com/@Go4Database',
        'https://www.linkedin.com/company/go4database/',
        'https://in.pinterest.com/go4database/',
    ];

    public static function site(): string
    {
        return rtrim(url('/'), '/');
    }

    public static function id(): string
    {
        return self::site() . '/#organization';
    }

    public static function websiteId(): string
    {
        return self::site() . '/#website';
    }

    /** @return array<string, mixed> */
    public static function node(): array
    {
        $site = self::site();

        return [
            '@type' => 'Organization',
            '@id' => self::id(),
            'name' => 'Go4Database',
            'url' => $site,
            'logo' => [
                '@type' => 'ImageObject',
                '@id' => $site . '/#logo',
                'url' => $site . self::LOGO,
                'contentUrl' => $site . self::LOGO,
                'width' => 300,
                'height' => 300,
                'caption' => 'Go4Database',
            ],
            'image' => ['@id' => $site . '/#logo'],
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'telephone' => '+1 786 785 2141',
                'contactType' => 'customer service',
                'areaServed' => 'US',
                'availableLanguage' => 'en',
            ],
            'sameAs' => self::SAME_AS,
        ];
    }

    /** @return array<string, mixed> */
    public static function website(): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => self::websiteId(),
            'name' => 'Go4Database',
            'url' => self::site(),
            'publisher' => ['@id' => self::id()],
        ];
    }
}
