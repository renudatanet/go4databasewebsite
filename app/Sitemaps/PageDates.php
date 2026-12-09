<?php

namespace App\Sitemaps;

use App\Author;
use App\ContactInfoItem;
use App\Faq;
use App\Page;
use App\PricePlan;
use Carbon\Carbon;

/**
 * The real "last changed" dates behind pages_sitemap.xml.
 *
 * The sitemap index gave pages_sitemap.xml the newest custom page's date
 * only (stuck at 27 July), while pricing, the FAQ, the lists index and others
 * inside it had changed since. Both now read this class, so the index's date
 * is the newest date the pages sitemap itself shows.
 */
final class PageDates
{
    /** @var array<string, ?Carbon>|null */
    private ?array $dates = null;

    /** @return array<string, ?Carbon> pricing, about, contact, faq, author, list */
    public function fixed(): array
    {
        if ($this->dates !== null) {
            return $this->dates;
        }

        return $this->dates = [
            'pricing' => self::newestOf(fn () => PricePlan::max('updated_at')),
            'about' => self::carbon(get_static_option('about_page_updated_at')),
            'contact' => self::newestOf(fn () => ContactInfoItem::max('updated_at')),
            'faq' => self::newestOf(fn () => Faq::max('updated_at')),
            'author' => self::newestOf(fn () => Author::max('updated_at')),
            'list' => self::newestOf(fn () => (new ListSitemap())->lastModified()),
        ];
    }

    /** The newest date in the pages sitemap, custom pages included. */
    public function newest(): ?string
    {
        $dates = array_filter(array_merge(
            array_values($this->fixed()),
            [self::newestOf(fn () => Page::max('updated_at'))]
        ));
        if (!$dates) {
            return null;
        }
        usort($dates, fn (Carbon $a, Carbon $b) => $b <=> $a);

        return $dates[0]->toAtomString();
    }

    /** A date from a query; a failing query leaves that date out rather than the sitemap. */
    private static function newestOf(callable $query): ?Carbon
    {
        try {
            return self::carbon($query());
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** A malformed stored value must not take the sitemap down. */
    private static function carbon($value): ?Carbon
    {
        if (empty($value)) {
            return null;
        }
        try {
            return Carbon::parse($value);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
