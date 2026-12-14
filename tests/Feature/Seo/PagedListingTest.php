<?php

namespace Tests\Feature\Seo;

use App\Seo\PagedListing;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class PagedListingTest extends TestCase
{
    private function number(string $url, int $items = 3, int $page = 2, string $name = 'all_blogs'): int
    {
        return PagedListing::number(Request::create($url), [$name => new LengthAwarePaginator(array_fill(0, $items, 'x'), 30, 10, $page)]);
    }

    public function test_a_listings_later_pages_are_pages_of_their_own(): void
    {
        $this->assertSame(2, $this->number('/blog?page=2'));
        $this->assertSame(2, $this->number('/career?page=2', 3, 2, 'all_jobs'));
    }

    public function test_everything_else_with_a_query_string_is_not(): void
    {
        $this->assertSame(1, $this->number('/blog'));
        $this->assertSame(1, $this->number('/blog?page=1', 3, 1));
        $this->assertSame(1, $this->number('/blog?page=999', 0, 999));
        $this->assertSame(1, $this->number('/blog?page=2&utm_source=x'));
        $this->assertSame(1, $this->number('/blog/search?s=crm&page=2'));
        $this->assertSame(1, $this->number('/blog?page=02'));
        $this->assertSame(1, $this->number('/blog?page[]=2'));
        $this->assertSame(1, PagedListing::number(Request::create('/pricing?page=2'), []));
    }

    public function test_the_head_names_the_page_once(): void
    {
        $head = '<title>Blog</title><meta property="og:url" content="https://x.test/blog"><meta property="og:title" content="Blog">';

        $this->assertSame($head, PagedListing::head($head, 1, 'https://x.test/blog'));
        $this->assertSame(
            '<title>Blog - Page 2</title><meta property="og:url" content="https://x.test/blog?page=2"><meta property="og:title" content="Blog - Page 2">',
            PagedListing::head($head, 2, 'https://x.test/blog?page=2')
        );
        $this->assertSame('<title>Topic - Page 2 - Site</title>', PagedListing::head('<title>Topic - Page 2 - Site</title>', 2, 'u'));
    }
}
