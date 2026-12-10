<?php

namespace App\AeoMonitor\Fixes;

use App\AeoMonitor\Fixes\Targets\RecordTarget;
use App\AeoMonitor\Fixes\Targets\StaticOptionTarget;
use App\SitePages\PageRegistry;
use App\SitePages\PageSeo;
use App\SitePages\SitePage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Finds where a page's meta title and description come from, using the same
 * keys the site reads: a built page's Page Settings / Page Manage options, a
 * custom page record (Pages), or a blog post. Anything else has no fix target.
 */
final class PageSources
{
    /** @var array<string, ?PageSource> */
    private array $memo = [];
    /** @var array<string, SitePage>|null public path => page */
    private ?array $built = null;

    public function __construct(private PageRegistry $registry, private PageSeo $seo, private string $lang)
    {
    }

    public function locate(string $path): ?PageSource
    {
        if (!array_key_exists($path, $this->memo)) {
            try {
                $this->memo[$path] = $this->find($path);
            } catch (Throwable $e) {
                report($e);
                $this->memo[$path] = null;
            }
        }

        return $this->memo[$path];
    }

    private function find(string $path): ?PageSource
    {
        if ($path === '/') {
            return new PageSource('admin.general.seo.settings', [], []);
        }

        $page = $this->builtPages()[$path] ?? null;
        if ($page !== null) {
            $targets = [];
            $fields = $this->seo->fields($page);
            foreach (['title' => 'meta_tags', 'description' => 'meta_description'] as $field => $seoField) {
                if (in_array($seoField, $fields, true)) {
                    $targets[$field] = new StaticOptionTarget(
                        $this->seo->key($page, $this->lang, $seoField),
                        $page->title . ' page: ' . ($field === 'title' ? 'meta title' : 'meta description') . ' (Page Manage)'
                    );
                }
            }

            return new PageSource(
                $page->metaKeys !== null || $page->seoKey !== null ? 'admin.page.manage.seo' : 'admin.page.manage.show',
                ['page' => $page->key],
                $targets
            );
        }

        if (preg_match('#^/blog/([^/]+)$#', $path, $m) && Schema::hasTable('blogs')) {
            $post = DB::table('blogs')->where('slug', urldecode($m[1]))->first(['id', 'title']);
            if ($post !== null) {
                return new PageSource('admin.blog.edit', ['id' => $post->id], $this->recordTargets('blogs', (int) $post->id, 'Blog post "' . mb_strimwidth((string) $post->title, 0, 50, '…') . '"'));
            }
        }

        $slug = trim(urldecode($path), '/');
        if ($slug !== '' && !str_contains($slug, '/') && Schema::hasTable('pages')) {
            $record = DB::table('pages')->where('slug', $slug)->first(['id', 'title']);
            if ($record !== null) {
                return new PageSource('admin.page.edit', ['id' => $record->id], $this->recordTargets('pages', (int) $record->id, 'Page "' . mb_strimwidth((string) $record->title, 0, 50, '…') . '"'));
            }
        }

        return null;
    }

    /** @return array<string, FixTarget> */
    private function recordTargets(string $table, int $id, string $label): array
    {
        return [
            'title' => new RecordTarget($table, $id, 'meta_tags', $label . ': meta title'),
            'description' => new RecordTarget($table, $id, 'meta_description', $label . ': meta description'),
        ];
    }

    /** @return array<string, SitePage> */
    private function builtPages(): array
    {
        if ($this->built === null) {
            $this->built = [];
            foreach ($this->registry->all() as $page) {
                if (!$page->hasSeo()) {
                    continue;
                }
                try {
                    $url = route($page->route);
                } catch (Throwable) {
                    continue; // route needs parameters or is not registered here
                }
                $path = '/' . trim((string) parse_url($url, PHP_URL_PATH), '/');
                $this->built[$path === '//' ? '/' : $path] = $page;
            }
        }

        return $this->built;
    }
}
