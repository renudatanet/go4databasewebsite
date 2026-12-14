<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Crawl of 14 Dec 2026: links in blog posts and FAQ answers to pages of this
 * site that no longer exist (404), and links to /pricing that carried utm
 * tags (a second, noindex address, and they overwrite where the visitor
 * really came from in Google Analytics).
 *
 * Only the address inside href="..." changes, and only when it is exactly one
 * of these; a link with no page to point to is taken off and its words stay.
 * The text as it was is saved to storage/app/seo-fixes/ and down() puts it
 * back wherever nobody has edited it since. updated_at is left alone: the
 * articles themselves did not change.
 */
return new class extends Migration
{
    private const BACKUP = 'seo-fixes/2026_12_14_links_backup.json';

    /** [old path => new path, or null to take the link off] */
    public const LINKS = [
        '/b2b/sales-and-marketing-directors-list' => '/list/business/sales-marketing-director',
        '/b2b/cardiologists-mailing-list' => '/list/healthcare/cardiologist',
        '/database' => '/list',
        '/price-plan' => '/pricing',
        '/blog/salesforce-vs-zoho-crm-2' => '/blog/salesforce-vs-zoho-crm',
        '/blog/go4database-vs-mailchimp' => null,
        '/pricing?utm_source=BlogPage&utm_medium=Internal&utm_campaign=app_login' => '/pricing',
    ];

    private const COLUMNS = [
        'blogs' => ['content', 'faq_content'],
        'faqs' => ['description'],
    ];

    public function up()
    {
        $saved = [];
        $links = 0;
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                    continue;
                }
                foreach (DB::table($table)->whereNotNull($column)->orderBy('id')->pluck('id') as $id) {
                    $old = (string) DB::table($table)->where('id', $id)->value($column);
                    // A serialised or JSON value can't be edited as plain text.
                    if (preg_match('/^\s*(a:\d+:|[\[{])/', $old)) {
                        continue;
                    }
                    [$new, $count] = $this->fix($old);
                    if ($count === 0 || $new === $old) {
                        continue;
                    }
                    $saved[] = ['table' => $table, 'column' => $column, 'id' => $id, 'old' => $old, 'new_hash' => sha1($new), 'new' => $new];
                    $links += $count;
                }
            }
        }
        if ($saved) {
            // The backup is written before anything changes.
            $before = Storage::exists(self::BACKUP) ? (json_decode(Storage::get(self::BACKUP), true) ?: []) : [];
            $rows = array_map(function ($row) {
                unset($row['new']);

                return $row;
            }, $saved);
            $json = json_encode(array_merge($before, $rows), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (!Storage::put(self::BACKUP, $json)) {
                throw new \RuntimeException('link-fix: the backup could not be written, nothing was changed');
            }
            DB::transaction(function () use ($saved) {
                foreach ($saved as $row) {
                    DB::table($row['table'])->where('id', $row['id'])->update([$row['column'] => $row['new']]);
                }
            });
        }
        foreach ($saved as $row) {
            echo 'link-fix: ' . $row['table'] . ' #' . $row['id'] . PHP_EOL;
        }
        echo 'link-fix: ' . $links . ' link(s) in ' . count($saved) . ' text(s)' . PHP_EOL;
    }

    public function down()
    {
        if (!Storage::exists(self::BACKUP)) {
            return;
        }
        foreach (array_reverse(json_decode(Storage::get(self::BACKUP), true) ?: []) as $row) {
            $now = (string) DB::table($row['table'])->where('id', $row['id'])->value($row['column']);
            if (sha1($now) === $row['new_hash']) {
                DB::table($row['table'])->where('id', $row['id'])->update([$row['column'] => $row['old']]);
            }
        }
        Storage::delete(self::BACKUP);
    }

    /** @return array{0: string, 1: int} the text with its dead links fixed, and how many there were */
    private function fix(string $html): array
    {
        $total = 0;
        foreach (self::LINKS as $from => $to) {
            $path = str_replace('&', '&(?:amp;)?', preg_quote($from, '~'));
            $href = 'href=(["\'])\s*((?:https?://(?:www\.)?go4database\.com)?)' . $path . '/?\s*\1';
            $html = $to === null
                ? preg_replace('~<a\b[^>]*\s' . $href . '[^>]*>(.*?)</a>~is', '$3', $html, -1, $count)
                : preg_replace('~(?<=\s)' . $href . '~i', 'href=$1${2}' . $to . '$1', $html, -1, $count);
            if ($html === null) {
                throw new \RuntimeException('link-fix: a text could not be read');
            }
            $total += $count;
        }

        return [$html, $total];
    }
};
