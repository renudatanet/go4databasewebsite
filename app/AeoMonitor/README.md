# AEO Monitor (Admin → AEO Monitor)

Watches what AI assistants and search engines read on the site, says what is
wrong, why it matters and how to fix it, records what changed, fixes safe
database texts in one click (with undo), asks AI assistants the questions
buyers ask, and counts AI crawler visits and AI-referred traffic.

Admin screens only: the module adds **no public URL**. Every route is behind
`auth:admin` + `adminPermissionCheck:AEO Monitor` (permission key
`aeo_monitor`, granted to Super Admin by migration 000004; other roles get it
in Admin Manage → All Admin Role).

## Layout

```
AeoMonitorServiceProvider.php  composition root: bindings, CHECKS list, routes, views, commands, schedule
config.php                     pages, expected schema, bots, patterns, weights, costs (merged as aeo-monitor.*)
routes.php                     admin.aeo.* under /admin-home/aeo-monitor
Contracts/                     Check, PageFetcher, OptionStore, AnswerEngine, AnswerJudge
Data/                          Finding, FetchedResource, Severity (value objects)
Crawl/                         HttpPageFetcher, SnapshotBuilder → SiteSnapshot; PageDocument, RobotsTxt, Sitemap parsers
Checks/                        one class per check (Strategy); read the snapshot only, yield Findings
Runs/                          MonitorRunner (one run), IssueBook (lifecycle), ChangeLog, Score, Alerter
Fixes/                         FixService + FixTarget (option / record) + PageSources (where a page's texts live)
Answers/                       AnswerTracker (budgeted rounds), engines (Adapter per API), TextJudge / ClaudeJudge, AnswerReport
Signals/                       CrawlerLogReader, Ga4Client, SearchConsoleClient, GoogleServiceAccount, SignalCollector, SignalReport
Http/                          admin controllers + form requests
Support/                       MonitorSettings (aeo_* static options, encrypted secrets), AfterResponse
resources/views/admin/         screens; styles inline, scoped to .g4a (same tokens as Tracking's .g4t)
Database/Migrations/           aeo_* tables; run with --path=app/AeoMonitor/Database/Migrations
```

## How a check run works

`aeo:check` (daily 06:10, or "Check the site now", which runs after the page
is sent) → `SnapshotBuilder` fetches robots.txt, llms.txt, sitemap.xml, the
configured pages, every child sitemap, the newest blog post and one list page
(from the sitemaps), and the status of every llms.txt link → each check runs
on that snapshot (a check that throws becomes an info finding, the run goes
on) → `IssueBook` records findings by fingerprint (check | page | subject):

- new → open, streak 1; seen again → streak + 1; came back → reopened + 1
- not seen → resolved, but only for checks that completed and pages that
  loaded (a page that timed out keeps its other problems open)
- **critical counts at once; warnings and notes only from the 2nd run in a
  row** (`confirm_after_runs`), so one slow response raises no alarm
- muted (with a reason) = not counted, still tracked

Score = 100 − (12 × critical + 4 × warning + 1 × note), never below 0.
`ChangeLog` compares each page's title, description, canonical, robots, H1,
schema types and og:image, plus robots.txt / llms.txt hashes, with the run
before. New critical problems are emailed to Settings' alert address.

Fetching never adds a query string (the site marks `?` URLs noindex), sends
`Go4DatabaseAEOMonitor/1.0` as user agent, 6 requests at a time.

### Adding a check

1. A class in `Checks/` extending `BaseCheck`: `key()`, `name()`,
   `run(SiteSnapshot)` yielding `$this->finding(subject, Severity, title,
   details, why, how, page, adminRoute)`. Keep `subject` stable: it is part
   of the fingerprint.
2. Add it to `AeoMonitorServiceProvider::CHECKS` (and a binding if it takes
   config).
3. Add a fault to `tests/Feature/AeoMonitor/ChecksTest::faults()`: the healthy
   fixture must stay clean and your fault must fire only your check.

## Fixes

Only meta titles and descriptions, only where the site reads them from:
Page Manage / Page Settings options (`PageSeo::key`), `pages.meta_tags /
meta_description`, `blogs.meta_tags / meta_description` (`RecordTarget::ALLOWED`).
The form shows the current text; saving refuses if it changed meanwhile,
keeps the old text in `aeo_fixes`, and **Undo** restores it unless someone
edited it since. Code files are never written. Everything else links to the
admin screen where it is edited.

## AI answers

Off until Settings → AI answers is switched on **and** an assistant has a key.
`aeo:answers` runs daily at 07:05 but asks only when a round is due
(every N days). Each call's cost is estimated high (`answers.estimated_cost_usd`)
before it is made; the round stops when the next call would pass the monthly
budget. Only the question text goes to the assistants; the Claude judge gets
the question, the answer and the confirmed public company facts.

- OpenAI: Responses API + `web_search`; Perplexity: `/v1/responses` (Sonar's
  chat completions ended 2026-09-27; the old shape is still read); Gemini:
  `generateContent` + `google_search`; Anthropic: Messages + `web_search`
  (handles `pause_turn`).
- `TextJudge`: mentioned (brand spellings), linked (citation host/title or the
  domain written in the text), competitors in order, our position.
  `ClaudeJudge` (needs the Anthropic key; default `claude-opus-5-5`) adds
  facts right / partly / wrong and what was wrong.
- Model ids are editable in Settings; blank = the default in `EngineFactory`.

## Signals

`aeo:signals` daily 05:40, each source optional:

- **Access log** (Settings path, `*` allowed, `.gz` skipped): counts the bots
  in `config ai_bots` per day, reading only the date and user agent. Offsets
  per inode in `aeo_log_offsets`, so lines are counted once; a truncated file
  is read again from the start; a line still being written waits. The site
  user must be able to read the log (LiteSpeed: `/usr/local/lsws/logs/` or the
  vhost's log, usually readable by root only — copy or grant read access).
- **GA4** (property id + service account): sessions whose source is an AI
  assistant host (`signals.ai_referrers`), last 10 days re-fetched each run.
- **Search Console** (property as shown there + same service account): daily
  clicks, last 13 days.

A week more than 30% below the week before (and at least 20) is flagged.

## Settings keys

`aeo_base_url`, `aeo_pages`, `aeo_brand`, `aeo_alert_email`, `aeo_fact_*`,
`aeo_verified_claims`, `aeo_forbidden_texts`, `aeo_answers_enabled`,
`aeo_answer_engines`, `aeo_answers_frequency_days`, `aeo_answers_budget`,
`aeo_competitors`, `aeo_model_{engine|judge}`, `aeo_log_path`,
`aeo_ga4_property`, `aeo_gsc_site`; secrets `aeo_secret_{openai_key,
perplexity_key, gemini_key, anthropic_key, google_credentials}` (Laravel
`Crypt`, so they depend on `APP_KEY`; never printed back).

## Operations

```
php artisan migrate --path=app/AeoMonitor/Database/Migrations --force
php artisan aeo:check [--trigger=deploy]
php artisan aeo:answers [--force]
php artisan aeo:signals
```

On live run artisan as the site user (`runuser -u godat9817 -- php artisan …`),
never as root. The schedule needs `schedule:run` in the site user's crontab
(already there for Tracking). Runs and answers older than `retention_days`
(400) are pruned.

## Tests

```
vendor/bin/phpunit tests/Feature/AeoMonitor tests/Unit/AeoMonitor
```

No test touches the network: `tests/AeoMonitor/SiteFixture` is a healthy site
in a `FakeFetcher`, and the API tests use `Http::fake()` with stray requests
prevented.
