<?php

namespace App\Seo;

use App\HomePage\HomePageText;

/**
 * Structured data for the pages that printed none.
 *
 * partials/og-meta prints JSON-LD only where an admin pasted some into a
 * schema field, so pricing, contact, FAQ, the lists index, the authors and
 * most custom pages had none. HeadTags asks this class for a graph only when
 * the head holds no JSON-LD at all, so anything an admin pastes still wins.
 * Everything is built from what the page itself shows.
 */
final class PageSchema
{
    /** Route name => [WebPage type, crumb label]. */
    private const PAGES = [
        'frontend.about' => ['AboutPage', 'About'],
        'frontend.contact' => ['ContactPage', 'Contact'],
        'frontend.faq' => ['WebPage', 'FAQ'],
        'frontend.price.plan' => ['WebPage', 'Pricing'],
        'frontend.author' => ['CollectionPage', 'Authors'],
        'frontend.b2c' => ['CollectionPage', 'Lists'],
        'frontend.email.verifier' => ['WebPage', 'Email Verifier'],
        'frontend.dynamic.page' => ['WebPage', null],
        'frontend.author.single' => ['ProfilePage', null],
        'blog.author' => ['ProfilePage', null],
    ];

    /**
     * The graph for a page whose head has no JSON-LD, or null for a page this
     * class doesn't describe.
     *
     * @param array<string, mixed> $data the view's variables
     */
    public static function forPage(?string $route, array $data, string $title, string $description, string $url): ?array
    {
        if (!isset(self::PAGES[$route])) {
            return null;
        }
        [$type, $label] = self::PAGES[$route];

        $page = $data['page_post'] ?? null;
        $author = $data['blogauthor'] ?? null;
        $label = $label ?? ($author->name ?? ($page->title ?? $title));

        $webpage = array_filter([
            '@type' => $type,
            '@id' => $url . '#webpage',
            'url' => $url,
            'name' => $title ?: $label,
            'description' => $description ?: null,
            'inLanguage' => 'en-US',
            'isPartOf' => ['@id' => Organization::websiteId()],
            'about' => in_array($route, ['frontend.about', 'frontend.contact'], true) ? ['@id' => Organization::id()] : null,
            'breadcrumb' => ['@id' => $url . '#breadcrumb'],
        ]);

        $crumbs = [['Home', Organization::site()]];
        if ($author) {
            $crumbs[] = ['Authors', url(get_static_option('author_page_slug') ?: 'author')];
        }
        $crumbs[] = [$label, $url];

        $graph = [
            Organization::node(),
            Organization::website(),
            $webpage,
            self::breadcrumb($url, $crumbs),
        ];

        if ($author) {
            $graph[2]['mainEntity'] = ['@id' => $url . '#person'];
            $graph[] = self::person($author, $url);
        }
        if ($route === 'frontend.price.plan' && !empty($data['all_price_plan'])) {
            $offers = self::offers($data['all_price_plan']);
            if ($offers) {
                $graph[] = [
                    '@type' => 'SoftwareApplication',
                    '@id' => $url . '#software',
                    'name' => 'Go4Database',
                    'applicationCategory' => 'BusinessApplication',
                    'operatingSystem' => 'Web',
                    'url' => Organization::site(),
                    'publisher' => ['@id' => Organization::id()],
                    'offers' => $offers,
                ];
            }
        }

        return $graph;
    }

    /**
     * The homepage's FAQ as an FAQPage, from the same Homepage content list
     * the visible accordion is drawn from; null when that section is off.
     */
    public static function homeFaq(string $lang, string $url): ?array
    {
        $home = new HomePageText($lang);
        if (!$home->on('faq')) {
            return null;
        }
        $questions = [];
        foreach ($home->pairs('faqs') as [$question, $answer]) {
            if (trim((string) $question) !== '' && trim((string) $answer) !== '') {
                $questions[] = self::question($question, $answer);
            }
        }

        return $questions ? [['@type' => 'FAQPage', '@id' => rtrim($url, '/') . '/#faq', 'mainEntity' => $questions]] : null;
    }

    /** @param array<int, array{0: string, 1: string}> $crumbs */
    private static function breadcrumb(string $url, array $crumbs): array
    {
        $items = [];
        foreach (array_values($crumbs) as $i => [$name, $item]) {
            $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => $item];
        }

        return ['@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $items];
    }

    private static function person(object $author, string $url): array
    {
        $image = !empty($author->image) ? (get_attachment_image_by_id($author->image, 'full', true)['img_url'] ?? null) : null;
        $bio = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) ($author->content ?? '')), ENT_QUOTES)));
        $profiles = array_values(array_filter([
            $author->linkedin ?? null,
            $author->twitter ?? null,
            $author->facebook ?? null,
            $author->instagram ?? null,
        ], fn ($link) => is_string($link) && preg_match('#^https?://#i', $link)));

        return array_filter([
            '@type' => 'Person',
            '@id' => $url . '#person',
            'name' => $author->name,
            'url' => $url,
            'jobTitle' => $author->position ?? null,
            'description' => $bio !== '' ? \Illuminate\Support\Str::limit($bio, 300) : null,
            'image' => $image,
            'sameAs' => $profiles ?: null,
            'worksFor' => ['@id' => Organization::id()],
        ]);
    }

    /** One Offer per plan with a published price, as the pricing cards show it. */
    private static function offers(iterable $groups): array
    {
        $offers = [];
        foreach ($groups as $plans) {
            foreach ($plans as $plan) {
                if ((string) $plan->monthly_original_price === '-1' || !is_numeric($plan->annual_price)) {
                    continue; // "Let's Talk": no price on the card
                }
                $offers[] = array_filter([
                    '@type' => 'Offer',
                    'name' => $plan->title,
                    'price' => (string) (0 + $plan->annual_price),
                    'priceCurrency' => 'USD',
                    'description' => trim((string) $plan->annual_bill_text) ?: null,
                    // The card shows the yearly plan's price per month.
                    'priceSpecification' => [
                        '@type' => 'UnitPriceSpecification',
                        'price' => (string) (0 + $plan->annual_price),
                        'priceCurrency' => 'USD',
                        'unitText' => 'MONTH',
                    ],
                    'url' => url()->current(),
                ], fn ($value) => $value !== null);
            }
        }

        return $offers;
    }

    private static function question(string $question, string $answer): array
    {
        return [
            '@type' => 'Question',
            'name' => trim($question),
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim(strip_tags($answer))],
        ];
    }
}
