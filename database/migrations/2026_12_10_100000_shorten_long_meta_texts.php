<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * AEO Monitor, 10 Dec 2026: four meta texts longer than search engines and
 * AI assistants show (titles over 65, descriptions over 160 characters).
 *
 * A description is only replaced while it still holds the exact text the
 * 9 Dec migration wrote; a title only while it is empty or missing (the page
 * then falls back to "{name} - {tagline} | Go4Database"). Anything an admin
 * has written is left alone. Changes are saved to storage/app/seo-fixes/
 * and down() puts back those still holding what this wrote. All four stay
 * editable in Page Manage.
 */
return new class extends Migration
{
    private const BACKUP = 'seo-fixes/2026_12_10_backup.json';

    /** [static option key, current text ('' = empty or missing), new text] */
    public const TEXTS = [
        ['about_page_en_US_meta_description',
            'Learn about Go4Database, the B2B contact data platform behind verified business email lists, the AI lead finder, Email Finder and Email Verifier, and how we help sales and marketing teams reach the right people.',
            'Go4Database is a B2B contact data platform: verified business email lists, an AI lead finder, Email Finder and Email Verifier for sales and marketing teams.'],
        ['ev_en_US_meta_description',
            'Check whether an email address is real before you send. The Go4Database Email Verifier tests the syntax, the domain and the mailbox, so you cut bounces and protect your sender reputation.',
            'Check if an email address is real before you send. The Go4Database Email Verifier tests syntax, domain and mailbox to cut bounces.'],
        ['working_page_en_US_meta_title', '', 'Working at Go4Database | Careers and Culture'],
        ['af_en_US_meta_title', '', 'Go4Database Affiliate Program'],
    ];

    public function up()
    {
        $changed = [];
        foreach (self::TEXTS as [$key, $old, $new]) {
            $row = DB::table('static_options')->where('option_name', $key)->first();
            $value = $row ? trim((string) $row->option_value) : '';
            if ($value !== $old) {
                continue;
            }
            if ($row) {
                DB::table('static_options')->where('id', $row->id)->update(['option_value' => $new, 'updated_at' => now()]);
            } else {
                DB::table('static_options')->insert(['option_name' => $key, 'option_value' => $new, 'created_at' => now(), 'updated_at' => now()]);
            }
            Cache::forget($key);
            $changed[] = ['name' => $key, 'old' => $row ? $row->option_value : null, 'new' => $new];
        }
        if ($changed) {
            $saved = Storage::exists(self::BACKUP) ? (json_decode(Storage::get(self::BACKUP), true) ?: []) : [];
            Storage::put(self::BACKUP, json_encode(array_merge($saved, $changed),JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        foreach ($changed as $change) {
            echo 'meta-fix: ' . $change['name'] . PHP_EOL;
        }
        echo 'meta-fix: ' . count($changed) . ' value(s) changed' . PHP_EOL;
    }

    public function down()
    {
        if (!Storage::exists(self::BACKUP)) {
            return;
        }
        foreach (json_decode(Storage::get(self::BACKUP), true) ?: [] as $change) {
            $query = DB::table('static_options')->where('option_name', $change['name'])->where('option_value', $change['new']);
            $change['old'] === null ? $query->delete() : $query->update(['option_value' => $change['old']]);
            Cache::forget($change['name']);
        }
    }
};
