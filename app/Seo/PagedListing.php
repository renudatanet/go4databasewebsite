<?php

namespace App\Seo;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * Pages 2, 3, ... of a listing (/blog?page=2). Each holds its own articles or
 * roles, so it names itself as canonical and may be indexed, as Google asks
 * for paginated lists; every other address with a query string (searches,
 * utm tags) stays noindex and canonical to the clean address.
 */
final class PagedListing
{
    /** The view variables that hold a listing's paginator. */
    private const LISTINGS = ['all_blogs', 'all_jobs'];

    /**
     * The page number when this request is page 2 or later of a listing that
     * has something on that page and carries no other parameter, else 1.
     *
     * @param array<string, mixed> $data the view's variables
     */
    public static function number(Request $request, array $data): int
    {
        $page = $request->query('page');
        if (array_keys($request->query()) !== ['page'] || !is_string($page) || !preg_match('/^[1-9]\d{0,4}$/', $page) || (int) $page < 2) {
            return 1;
        }
        foreach (self::LISTINGS as $name) {
            $list = $data[$name] ?? null;
            if ($list instanceof LengthAwarePaginator && $list->currentPage() === (int) $page && count($list->items()) > 0) {
                return (int) $page;
            }
        }

        return 1;
    }

    /** The head of page N: its own og:url, and "Page N" in the titles so no two pages share one. */
    public static function head(string $head, int $page, string $canonical): string
    {
        if ($page < 2) {
            return $head;
        }
        $head = preg_replace_callback('#(<meta property="og:url" content=")[^"]*(")#i', function ($m) use ($canonical) {
            return $m[1] . e($canonical) . $m[2];
        }, $head);

        return preg_replace_callback(
            '#(<title[^>]*>|<meta (?:property|name)="(?:og|twitter):title" content=")(.*?)(</title>|")#is',
            function ($m) use ($page) {
                return preg_match('/\bPage ' . $page . '\b/', $m[2]) ? $m[0] : $m[1] . rtrim($m[2]) . ' - Page ' . $page . $m[3];
            },
            $head
        );
    }
}
