<?php

namespace App\AeoMonitor\Checks;

use App\AeoMonitor\Crawl\SiteSnapshot;
use App\AeoMonitor\Data\Severity;

/** Open Graph and Twitter tags: what LinkedIn, WhatsApp, X and chat apps show when a link is shared. */
final class SocialTagsCheck extends BaseCheck
{
    public function key(): string
    {
        return 'social';
    }

    public function name(): string
    {
        return 'Share previews';
    }

    public function run(SiteSnapshot $site): iterable
    {
        $pages = $site->htmlPages();
        $withoutImage = [];
        foreach ($pages as $path => $page) {
            $missing = array_values(array_filter(['og:title', 'og:description', 'og:url'], fn ($tag) => ($page->meta($tag) ?? '') === ''));
            if ($missing !== []) {
                yield $this->finding(
                    'missing-' . implode('-', $missing), Severity::Warning,
                    'Share preview is missing ' . implode(', ', $missing),
                    'Missing tags: ' . implode(', ', $missing) . '.',
                    'These tags decide the title and text of the card shown when someone shares the page on LinkedIn, WhatsApp, X or Slack. Missing ones make the app guess.',
                    'App\\Seo\\HeadTags adds them from the page title and description; check the page has both, and that it uses partials/header.blade.php.',
                    $path,
                );
            }
            if (($page->meta('og:image') ?? '') === '') {
                $withoutImage[] = $path;
            }
            if (($page->meta('twitter:card') ?? '') === '') {
                yield $this->finding(
                    'twitter-card', Severity::Info,
                    'No Twitter/X card type',
                    'No <meta name="twitter:card">.',
                    'Without it X shows a plain link instead of a card.',
                    'App\\Seo\\HeadTags adds it; check this page uses partials/header.blade.php.',
                    $path,
                );
            }
        }

        if ($withoutImage === []) {
            return;
        }
        if (count($withoutImage) >= max(3, (int) ceil(count($pages) / 2))) {
            yield $this->finding(
                'no-site-image', Severity::Warning,
                'No share image on ' . count($withoutImage) . ' of ' . count($pages) . ' pages',
                'Pages without og:image include: ' . implode(', ', array_slice($withoutImage, 0, 8)) . (count($withoutImage) > 8 ? '…' : ''),
                'When the site has no share image, LinkedIn, WhatsApp and Slack pick any picture from the page or show none, so shared links look unbranded and get fewer clicks.',
                'Open General Settings > Basic Settings, choose an image (1200 × 630 px, logo and a short line on your brand colour) in the "Image" field and save. Every page without its own image then uses it.',
                null, 'admin.general.basic.settings',
            );

            return;
        }
        foreach ($withoutImage as $path) {
            yield $this->finding(
                'no-image', Severity::Info,
                'Page has no share image (og:image)',
                'No <meta property="og:image">.',
                'Shared links without an image get far fewer clicks.',
                'Set the page\'s meta image in its SEO settings, or the site-wide image in General Settings > Basic Settings.',
                $path,
            );
        }
    }
}
