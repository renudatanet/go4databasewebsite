# Go4Database Website — Architecture Reference

Laravel 9 (PHP 8.1 in the running dev server; PHP 8.5 CLI also present via
Homebrew — use the same PHP the running server uses when in doubt, see
"Local dev environment" below), MySQL. This started life as a CodeCanyon
multi-purpose site-builder template (many industry-vertical demo homepages)
and is being customized/rebranded into the live Go4Database marketing site.
**~128 controllers, 85 models (all flat under `app/`, not `app/Models/`),
126 migrations, 212 frontend blade views, ~27 admin view sections.**

Read this file before touching frontend or backend code. The single most
important fact in this repo: **the live homepage has been hand-customized
into mostly-static HTML, which silently disconnected it from most of the
admin panel that theoretically controls it.** Section "Live homepage" below
explains exactly which admin screens still do something and which are now
dead controls. Always check that before assuming "edit it in the admin
panel" is the right answer, or before assuming a blade edit needs a backend
counterpart.

## Local dev environment

- App URL: `http://127.0.0.1:8002` (matches `APP_URL` in `.env`)
- Web server (PHP 8.1), run from the project root — check
  `lsof -nP -iTCP:8002 -sTCP:LISTEN` before starting a second one:
  `/opt/homebrew/opt/php@8.1/bin/php -S 127.0.0.1:8002 -t public server.php`
  **The `-t public` is required.** Without it the document root is the project
  root, every `/assets/...` CSS/JS/image 404s ("Invalid argument" in the
  server log) and pages render unstyled while still returning 200.
- MySQL runs on **port 3307** (not the default 3306), socket
  `/tmp/mysql_go4db.sock`, db `go4databasewebsite`, user `root`, no password.
  It's the Homebrew MySQL with data dir `/opt/homebrew/var/mysql`, separate
  from the system MySQL at `/usr/local/mysql` (which holds 3306 and 33060):
  `/opt/homebrew/opt/mysql/bin/mysqld_safe --datadir=/opt/homebrew/var/mysql --port=3307 --socket=/tmp/mysql_go4db.sock --mysqlx=OFF &`
- Admin login: `http://127.0.0.1:8002/login/admin`. One admin account exists:
  `admin@go4database.local` / username `admin` (table `admins`). Password is
  bcrypt-hashed and unrecoverable — reset it via `php artisan tinker` if
  needed (`Admin::find(1)->update(['password' => bcrypt('...')])`).

## Request → render pipeline

```
routes/web.php:409   Route::get('/', 'FrontendController@index')->name('homepage')
  → FrontendController@index()   (app/Http/Controllers/FrontendController.php, ~line 86)
      → view('frontend.frontend-home', $blade_data)
        resources/views/frontend/frontend-home.blade.php
          @extends('frontend.frontend-master')
          $page_partial = 'home-'.get_static_option('home_page_variant');   // e.g. '01'
          @include('frontend.home-pages.'.$page_partial)                    // → home-01.blade.php
            resources/views/frontend/frontend-master.blade.php  (MASTER LAYOUT)
              @include('frontend.partials.header')   <html><head>, favicon, CSS, preloader
              @yield('content')                        the home-XX partial itself
              @include('frontend.partials.footer')    footer + closing tags + JS bundles
```

Inner pages (about, contact, blog, pricing, login, etc.) use a **different**
wrapper: `resources/views/frontend/frontend-page-master.blade.php`, which
adds `frontend.partials.navbar-variant.navbar-{{navbar_variant}}` and a
breadcrumb, but shares the same `header`/`footer` partials.

`app/Http/Middleware/GlobalVariableMiddleware.php` runs a view composer on
`['frontend/*','components/*']` that injects `$global_static_field_data`,
`$all_social_item`, `$all_language`, `$primary_menu`, `$footer_widgets`,
`$all_usefull_links`/`$all_important_links`, `$popup_details` into **every**
frontend view automatically — don't be surprised these exist with no
visible `->with()` call.

## The `static_options` settings system

Generic key/value settings table, table `static_options`, model
`StaticOption`. Helpers in `app/Helpers/helpers.php`:
- `get_static_option($key, $default = null)` — cached read (`Cache::remember`,
  6400s). Now defensively returns `$default` if the table doesn't exist yet
  (guards fresh installs).
- `set_static_option($key, $value)` / `update_static_option($key, $value)` —
  write, used by every admin "settings" screen.
- `filter_static_option_value($key, $collection)` — reads a key out of a
  pre-fetched collection (`$static_field_data` / `$global_static_field_data`)
  instead of hitting the DB again, used heavily in blade files.

`app/Helpers/HomePageStaticSettings.php` → `get_home_field($variant)` returns
the list of option keys relevant to a given home page variant
(`default_settings()` shared keys + a per-variant `home_XX()` method). This
is how `FrontendController@index` decides which `static_options` rows to
pull for `$static_field_data`.

**Nearly all of this codebase's "is X admin-editable" questions reduce to:
find the `static_options` key in the relevant blade file, then find which
admin controller/route calls `update_static_option()` on that same key.**

## Live homepage (`home-01.blade.php`, variant `home_page_variant = '01'`)

This is the actual production homepage — not a generic template sample. It's
1718 lines, ~3-4x the size of the other home-XX variants, mentions
"Go4Database" 13+ times, and has the newest mtime of any file in
`home-pages/`. It was substantially hand-rewritten to hardcoded HTML/CSS,
which means **most of its own admin-panel section editors no longer do
anything visible**. Section order and data source, top to bottom:

| # | Section | Data source | Still admin-editable? |
|---|---|---|---|
| 1 | Top support bar | `frontend.partials.homesupportbar` → `supportbar` partial, gated on `navbar_variant` being empty + `home_page_support_bar_section_status` | Yes — Topbar Settings |
| 2 | Main nav | `frontend.partials.navbar-new` | Menu items **yes** — Menus Manage (same menu as inner pages); logo and Log in / Sign up buttons hardcoded. See "Navbar" below |
| 3 | Hero, search/demo card, stats strip, trust logos, credits promo, AI-verified tabs, feature grid, comparison table, integration screenshots | `$home` (`App\HomePage\HomePageText`) | **Yes** — Page Manage > Home > Homepage content (since 2026-11-25; see below) |
| 4 | Testimonials (`#case-studies`) | Eloquent `$all_testimonial` | Quotes via Testimonial CRUD; heading, text and on/off in Homepage content |
| 5 | "Most Active Users" mailing list (`#favorite-lists`) | Eloquent `$all_work_category` / `$all_work` (Works model) | Cards via Works CRUD; heading, text, first tab, button and on/off in Homepage content |
| 6 | Blog/News grid (`#blog`) | `$static_field_data` gated on `home_page_latest_news_section_status`; title/desc from `home_page_01_{lang}_latest_news_*`; cards from `$all_blog` | **Yes** — admin `/admin-home/home-page-01/latest-news` + Blog CRUD |
| 7 | FAQ accordion | `$home` | **Yes** — Homepage content (questions are "Question \| Answer" lines) |
| 8 | CTA banner | `$home` | **Yes** — Homepage content |
| 9 | "Get Custom Prospecting" contact form (`#contact`) | `$home`; posts to `home-contact.submit` (`HomeLeadFormController`) | **Yes** — wording in Homepage content; sent forms are Form Leads ("Homepage: talk to an expert"). It used to send nothing at all |
| 10 | `frontend.partials.contact-section` (stacked right after #9) | **Real, working** contact form: gated on `home_page_contact_section_status`, map from `home_page_01_contact_area_map_location`, fields from `get_in_touch_form_fields`, posts to `route('frontend.get.touch')` | **Yes** — admin `/admin-home/home-page-01/contact-area` |
| 11 | Floating chat bubble, `frontend.partials.chat-widget` (last include in the file) | `chat_widget_*` static options, gated on `chat_widget_status` | **Yes** — admin `/admin-home/general-settings/chat-widget-settings`, see "Chat widget" below |

Admin controller for this page: `app/Http/Controllers/HomePageController.php`
(`home_01_*` methods, `middleware('auth:admin')`). Routes under
`routes/admin.php`, prefix `/admin-home/home-page-01/...`
(`admin.homeone.*` route names), views in
`resources/views/backend/pages/home/home-01/*.blade.php`. **Of those admin
screens (about-us, quality-area, price-plan, case-study, team-member,
cta-area, brand-logo-area, testimonial-title, service-area), only
Latest News, Section Manage (the `*_section_status` toggles), and Contact
Area still have a live effect** — the rest write to `static_options` but
nothing on the page reads them anymore.

### Homepage content (Page Manage > Home > Homepage content)

Built 2026-11-25 at the user's request ("the home page edit section same as
the pages, all thing edit option"). `App\HomePage\HomePageText` (extends
`App\Careers\PageText`, keys `home_page_text_{lang}_{key}`) holds every text,
link, list and image of home-01, its DEFAULTS being the page exactly as
built; `HomePageFields` maps them to the admin screen (one card per section,
types input/textarea/lines/url/image/switch) and to validation.
`Admin\HomeContentController`, route `admin.home.content`
(`/admin-home/home-content`, permission Home Page Manage), first tab of Home
in Page Manage. The screen pre-fills each field with what the page shows.
- home-01 reads them through `$home` (set at the top of the blade). Lists are
  "a | b" lines (`pairs`/`lines`); `marked()` turns *stars* into the green
  highlight span (escaped); `url()` refuses anything but http(s), /, #,
  mailto:, tel:; `show_*` switches hide whole sections.
- Logo strip and partner logos: empty list = the built-in, hand-styled
  wordmarks (kept in the blade as the @else); a list replaces them. Promo and
  the three capability screenshots: empty = built-in image, else the media
  library pick.
- home-01.js (`?v=10`): rotating words come from `#hero-rotating-word`'s
  `data-words`, search tabs from each tab's `data-titles` (the old presets are
  the fallback), and the contact form really posts (JSON) and shows the
  answer in `.g4d-contact-note`. Deploy the JS to `public_html/assets` too.
- If a section is added or much changed in height, update its
  `content-visibility` height at the end of home.css (see Page speed).
- Tests: `vendor/bin/phpunit tests/Feature/HomePage`.

**When the user asks to change a home-01 section**: check the table above
first. If it's marked "hardcoded", the fix is a direct edit to
`home-01.blade.php` (or its CSS/JS at `public/assets/frontend/css/home.css`,
`public/assets/frontend/js/home-01.js`) — there's no backend counterpart to
touch. If it's marked "admin-editable", make the change through the
`HomePageController` route/`static_options` key (or the relevant CRUD
model), not by hardcoding text into the blade file, or the admin panel will
drift out of sync again.

## Lead search (homepage and list pages)

Both call the app (`app.go4database.com`) straight from the browser; the app's
CORS list only allows `https://www.go4database.com`, so local origins are
blocked. To test the homepage search locally, set `WEBSITE_LEADS_LOCAL_PROXY=true`
in `.env` (only honoured when `APP_ENV=local`): the page then searches through
`/local-dev/website-leads` and `/local-dev/website-leads/contact`
(`WebsiteLeadsLocalProxyController`), which forward to the API server-side. Run the dev server with `PHP_CLI_SERVER_WORKERS=4`,
since the built-in server is otherwise single-threaded and a 5-8s uncached
search stalls the whole page.

- **Homepage** (`home-01.js`): `GET /api/website/leads` with `title`,
  `industry_business`, `location` (comma separated values, e.g. `CEO, CTO`).
  Returns `{data: [...max 5], total}` with `has_email`/`has_phone` flags and a
  per-lead `contact_token`, but no email, phone, LinkedIn or id. With all three
  boxes empty the JS skips the request and hides the results table; "No results
  found." is only for a real search with no matches.
  Above the rows a summary reads "Showing 5 of 28,697 matching leads" with a
  "Sign up free to see all" link (`utm_campaign=see_all_leads`, GA4 event of the
  same name). The table's CSS is a `<style>` block next to `#results-container`
  in `home-01.blade.php`, not `home.css`, so it deploys without copying assets;
  below 900px the rows turn into cards.
- **Reveal** (same file): "View Email"/"View Phone" call
  `GET /api/website/leads/contact?token=…&type=email|contact` for that one lead
  and show the value as text (never innerHTML). 404 means the search's tokens
  are older than 30 minutes, so the page re-runs the search; 429 means the
  visitor passed 10/minute or 100/day, so the button becomes a "Sign up free to
  see more" link to Register (`utm_campaign=view_email_limit|view_contact_limit`).
  Leads flagged without an email/phone show "No … available" without a call.
  GA4 events: `view_email`, `view_contact`, `reveal_limit_reached`,
  `see_all_leads`.
- **List pages** (`list/list-single.blade.php`): on the same
  `/api/website/leads` + `/api/website/leads/contact` click-to-reveal API
  since commit a4d34c1 (2026-09-16), live as well. The old `/api/getleads`
  is no longer called from any list page.
- **Cache busting:** LiteSpeed serves JS with a one-year `immutable` cache, so
  bump the `?v=` on the `home-01.js` script tag in `home-01.blade.php` with
  every change to that file. Production's `public_html/assets` is a separate
  copy, so changed JS must also be copied there.

## Layout trap: `position: sticky` is dead site-wide by default

The theme sets **`overflow-x: hidden` on `body`**, which makes body a scroll
container and silently disables `position: sticky` anywhere on the page. There
is no error, the element just never sticks. The fix used on the FAQ page is
`body:has(.fq){overflow-x:clip;overflow-y:visible;}` — `clip` hides overflow
without creating the scroll container. Scope it to the page, never change body
globally, other pages rely on `hidden` to suppress horizontal scroll.

Two companions to the same bug, both only findable by measuring in a browser:
a sticky child needs its grid parent to span the row (`align-self:stretch`),
and grid items default to `min-width:auto`, so a horizontal scroll row inside
one will drag the whole grid wider than the viewport (`min-width:0` fixes it).

## Page speed (PageSpeed mobile)

Two rounds, 2026-10-27. Server: `get_static_option()` memoises per request and
caches missing keys as `__g4_unset__` (Laravel's cache won't store null, so
they were re-queried every call), the table check runs once, and
`get_work_category_by_id()` loads its two tables once: homepage ~640 → ~50
queries. The homepage article pop-up fetches its text from
`/home-article/{id}` instead of shipping every article in the page.
`php artisan media:copies --root=<web root>` (`App\Actions\MediaCopies`, also
behind General Settings → Regenerate Media Image and called by the blog agent)
makes the missing `large-`/`grid-`/`thumb-` copies.
`php artisan media:light` (`App\Actions\LightCopies`, hourly in the scheduler)
makes small WebP copies in `media-uploader/small/` of what the blog shows small:
`icon-` 64px square (author photos, "Most read" thumbnails, ~1 KB), `banner-`
740px (blog cards) and `logo-`/`logo2x-` 34/68px high (header logo with srcset,
footer logo). Pages ask for them as sizes of `get_attachment_image_by_id()`
(`icon`, `banner`, `logo2x`) and get `thumb`/`large`/the original until made.

Front end: PageSpeed's score turned on one thing, whether Lighthouse's Chrome
showed the first frame at ~0.5s or dropped it and waited 1-2s more (score ~95
vs ~62, the 66 that was live). It dropped it when the first frame was slow to
build or something busy ran beside it. What keeps it fast, measured on an
HTTP/2 copy of live with a far-server delay:
- No stylesheet `<link>` the page waits on: `inline_stylesheet($path)`
  (helpers.php) puts `mobile-nav.css` (every page, header.blade.php) and
  `home.css` (home-01) inline, read from the folder the site serves (live:
  `public_html`, not `@core/public`). Edit the files in `assets/` as before,
  but deploy the served copy; there is no `?v=` to bump for them now.
- No font preloads in the header (a preloaded font can hold the first paint).
- `content-visibility: auto` on the homepage sections below the first screen
  (end of home.css), with each section's measured content height, padding
  excluded, per breakpoint. Without it the first frame laid out the whole
  ~23,000px page. If a section is added, renamed or much changed in height,
  update its height there. Full-page screenshots show those sections blank
  (they are never scrolled to); compare by scrolling, not `full_page`.
- Tawk.to (`partials/twakto.blade.php`) is put in a `<template>` and started
  after `load`, on first scroll/tap/key or after 4s. Running at once, its
  ~220KB was the main cause of the dropped first frame.
- Post pages preload their lead image from the head (`blog-single`, the
  `style` section), since its `<img>` comes after ~80KB of inline CSS.

Second round (PageSpeed then said 78, TBT 240ms):
- Tawk.to starts only on a real interaction (scroll, wheel, tap, pointer
  move, key); a 4s timer still landed inside the test.
- gtag.js (180KB) is requested on `load`: header.blade.php rewrites the
  `<script async src=".../gtag/js?...">` tag of the admin's Google Analytics
  snippet; the inline dataLayer/config part still runs at once, so gtag()
  calls queue. Visits that leave before `load` aren't counted. A snippet of
  another shape is printed unchanged.
- `partials/analytics-engaged` (2026-12-14) sends GA one `engaged_10s` event
  once the page has been visible and focused 10s, because GA otherwise learns
  a one-page visit was engaged only from the message sent on leaving, which
  phones lose (GA said 91.7% bounce, Admin > Tracking 57%). Not a key event.
- No transitions until `load` (`#g4-still` in the header): style.css's
  `transition: all` animated every deferred stylesheet's arrival.
- The chat widget restores its transcript and arms the teaser after `load`
  (or on first open): its first localStorage read could stall ~40ms while
  the page was being drawn, and its scroll-to-bottom forced a full layout.
  It now scrolls the log only while open.
- fontawesome.min.css had `font-display: swap;` then `font-display: auto;`
  in each @font-face (the second won, icons were invisible while loading);
  the `auto` lines are gone, link is `?v=2`. That file is now in git.
- Hero: heroFloat animates `translate` (not `transform`, which heroFadeUp
  also animates, so neither could run on the compositor); the typing caret
  is a `::after` bar blinking by opacity over the transparent border.
- Below-the-fold homepage images and the footer logo are `loading="lazy"`;
  homepage blog cards use the `large-` copy.
  `render_image_markup_by_attachment_id()` takes extra tag attributes as a
  4th argument for this.

Measuring: my own runs from India were dominated by the 280ms round trip
(server is in Boston); PageSpeed's API needs a key (anonymous quota is
usually spent). What worked: a small local HTTP/2 server serving saved live
pages and their assets with ~0.3s added per request, and Lighthouse 12.8.2
against it; `--throttling-method=provided` runs show the observed first paint
directly, and it varies run to run, so test 5-6 times.

## FAQ page

`resources/views/frontend/pages/faq-page.blade.php`, served by
`FrontendController@faq_page`, assets at `public/assets/frontend/css/faq.css`
and `js/faq.js`. Rebuilt 2026-09-10 as a search-first help centre: live client
side filtering over question + answer text, a sticky topic rail with counts
that follow the search, scroll-spy highlighting, and an empty state pointing at
the contact page. Purely a front-end change, the controller, `Faq`/`FaqCategory`
models and admin CRUD are untouched, as is the schema.org markup.

The breadcrumb banner is suppressed for this page in
`frontend-page-master.blade.php` by **route name** (`frontend.faq`) rather than
path, because the slug is admin-configurable and differs between environments.

## Blog listings (`/blog`, `/blog/{category}`, `/blog/search`)

All three render one shared view, `pages/blog/partials/listing.blade.php`
(with `card`, `pagination` and `style` partials beside it; CSS and the
newsletter script are inline in `style`, so it deploys as views). Rebuilt
2026-10-25 as a magazine layout: header with search and topic chips, then on
the index's first page a lead story beside a "Most read" list, then a grid.
- Data: `FrontendController::blog_listing_data()` adds the topics that have
  posts (with counts), the header totals, the five most-read posts
  (`total_visitors` is a varchar, cast to sort) and eager-loads each post's
  `authorData`/`category`. Called from `blog_page`, `blog_search_page` and
  the category branch of `blog_single_page`.
- Admin sources: page name, description and SEO from Page Settings
  (`blog_page_{lang}_*`); posts per page, read-more text, FAQ category and
  the page's wording from Blog → Blog Page Settings (per language:
  `blog_page_{lang}_subtitle` — header text, else the meta description —
  `_search_hint`, `_most_read_title`, `_latest_title`, `_faq_title`,
  `_newsletter_title`, `_newsletter_text`; each empty one falls back to the
  default in `listing.blade.php`); posts, categories and authors from their
  CRUD screens.
- **Category URLs are served by `blog_single_page`**, not
  `category_wise_blog_page`: `blog/{slug}` is registered before
  `blog/{any}`, so it checks `BlogCategory::where('slug', …)` first. Live's
  `blog_categories` has a `slug` column that the local DB lacks, so locally
  every `/blog/{anything}` (posts too) errors on that query.
- The Widgets Manage "blog" sidebar (`pages/blog/sidebar.blade.php`) is no
  longer shown on the listings: categories became the topic chips, the
  newsletter widget became the band at the foot (same
  `frontend.subscribe.newsletter` route, so sign-ups still land in
  Newsletter Manage). The old breadcrumb banner is switched off by
  `@section('no-breadcrumb')`, checked in `frontend-page-master`.
- No numbered page links, by request: "Show more articles" is the only way
  on. It is a real `<a href="?page=N" rel="next">` (search keeps `search=`),
  which the script turns into fetching that page and appending its
  `.g4b-grid` in place, so the address stays `/blog`; crawlers and no-script
  visitors follow the link. `?page=N` pages (2+, with
  posts on them and no other parameter) are indexable and name themselves as
  canonical (`App\Seo\PagedListing`, 2026-12-14; also /career and authors);
  `partials/header.blade.php` keeps every other URL with a query string
  `noindex, follow` with a clean canonical. The old AJAX
  `javascript:void(0)` pagination is gone.
- Search lives at `/blog/search?s=…` (2026-11-25, Saleshandy-style, from a
  QC sheet); the old `/blog-search?search=…` is a 301 to it
  (`BlogSearchRedirectController`, keeps the words and page). The route is
  registered before `blog/{slug}`. Forms send `s` (listing box with
  `data-param="s"`, header search pop-up, sidebar widget); the controller
  still reads `search` too.
- Search matches title **or** excerpt (title matches first, `%`/`_`
  escaped). Asked for JSON (`Accept: application/json`), the same
  `blog_search_page` route returns the search box's instant results (top 6,
  or the most-read posts when the box is empty).
- Images: cards and the lead story use the `banner` WebP copy (740px, else `large-`), with the
  media library's alt text and width/height; the lead image is
  `fetchpriority="high"`. Post images added without the media uploader
  (e.g. by the blog agent) have no copies, so pages fell back to originals
  of up to 2.4 MB; General Settings → Regenerate Media Image (sidebar link
  restored) makes the missing copies in ~20-second batches until none are
  left, and should be rerun after such posts are added.
- SEO: `partials/meta.blade.php` adds Open Graph/Twitter tags (image: Page
  Settings meta image, else the newest post's). The listing adds a
  CollectionPage + ItemList JSON-LD block that points at the site-wide
  Organization/WebSite nodes in `partials/og-meta.blade.php`, which already
  carries the breadcrumb. "Page Heading (H1)" in Blog Page Settings
  (`blog_page_{lang}_heading`) overrides the H1 (see Header below).
- Header (2026-10-27): centred, `g4b-hero--center` (the post page shares
  `g4b-hero`, so the new look is scoped to that class). No more
  articles/topics/authors counts. A "New" chip links the newest post (index
  page 1 only). The H1 is Blog Page Settings' "Page Heading (H1)" when set;
  when empty, the index shows a fixed "Explore insights on B2B Growth"
  (highlighted `.g4b-mark`). A cycling topic word was tried and rejected
  by the user: keep it fixed. A slow green glow (`.g4b-glow`) drifts behind.
  Every header text is in Blog Page Settings, per language: `heading`,
  `heading_highlight` (the green words; default "B2B Growth" only with the
  default heading), `subtitle`, `new_label`, `search_placeholder`,
  `search_hint`, `all_label`.
- FAQ section under the index's articles: up to six questions from the FAQ
  category picked in Blog → Blog Page Settings → "FAQ Section"
  (`blog_page_faq_category`: a category id, `none` to hide, or empty for
  "Data & Accuracy"). `FrontendController::blog_page_faqs()`; the questions
  themselves are edited under Faq.

## Blog post page (`/blog/{slug}`)

`pages/blog/blog-single.blade.php` is now only the meta/OG tags; the page is
`partials/post.blade.php` with its CSS/JS inline in `partials/post-style.blade.php`
(it reuses the listing's `partials/style` tokens, card and newsletter partials).
Rebuilt 2026-10-26; Disqus comments, the Font Awesome CDN and `blog.css` were
dropped from it on purpose.
- Everything below the article is backend data, from
  `FrontendController::blog_post_extras()`: related posts (same category
  first), mailing lists (`B2BList` matched on the title's words, and a
  "Decision makers" tab of role lists), the latest 3 case studies, Brand
  Logos (falls back to four fixed logos while none have an image), reading
  time. Author card and byline use the post's `Author` (bio = its content).
  These extras fail soft: `blog_post_extras()` catches any query error,
  logs it and returns empty panels, so the article itself always shows.
- `publish_date` is free text in the admin (only `required`); it is parsed
  in a try/catch, falling back to `created_at`, in both `blog-single` and
  `og-meta`. Keep it that way, a bad date must not 500 the post.
- The contents box is headed "Table of Contents" by default (was "On this
  page", changed 2026-11-25 from a QC sheet); `toc_title` overrides it.
- Wording: Blog → Blog Single Page Settings, "Post page wording" fields,
  keys `blog_single_page_{lang}_{toc_title,cta_*,faq_title,author_title,
  lists_*,about_*,partners_title,case_title}`; empty = the default shown in
  each field's help text.
- "On this page" follows the reader (script in `post-style`): read /
  current / ahead states, a green line down the rail set through the
  `--g4p-fill` CSS variable, and "N% read". The rail is the items' left
  borders and the line is the list's `::before`, inside the scrolling list
  so neither gets clipped.
- The lead image is never cropped: most are ~2.7:1 banners with the title
  written on them. Its height attribute comes from `media_uploads.dimensions`
  ("851 x 315 pixels", written by both the uploader and the blog agent).
  Four posts point at 350px `grid-…` re-uploads instead of their 851px
  originals, which is why they look soft — a media choice, not CSS.
- The FAQ block shows only when the post has FAQ rows or `faq_content`
  (it used to print "No FAQ Found"). At render, not in the DB, the body
  loses its empty `<p>` paragraphs and its `<h1>`s become `<h2>` (some
  posts use Heading 1 for sections; the title is the page's only H1).
  Line breaks at the start or end of a paragraph/heading/cell (`<p><br>…`,
  `…<br>&nbsp;</p>`, from documents pasted in) are dropped too, and runs of
  3+ `<br>` become two; they were most of the page's empty space.
- Posts carry promo boxes, `<div id="BigCTA">` with an `<a id="TrailBtn">`
  button (263 boxes in 95 posts). The old theme's style.css forces
  `#TrailBtn` into Montserrat, which isn't loaded (serif fallback), so
  `post-style` restyles both as a mint card and a green pill button at
  `.g4p-body #…` specificity, and the render strips the blog agent's inline
  `style` from `TrailBtn` (its `!important`s can't be overridden).
- Spacing scale in `post-style`: 8/12/16/24/32/40/48px; headings H1 46 /
  H2 28 / H3 21 / H4 18px (phones 28/22/19/17).
- Author photos (post page and cards) fall back to the initial when the
  media record's file is missing from disk, e.g. `image-71776673131.png`.
  The check is relative to the web root, like `get_attachment_image_by_id`'s
  own, so in the scratch preview (run from the project root) every author
  shows an initial.
- JSON-LD for posts is built as a PHP array in `partials/og-meta.blade.php`
  (the old hand-written block was invalid JSON on posts without FAQs).
- Previewing locally needs the live `blog_categories.slug` column (see the
  listings section), so post pages can't be opened on the local server as is.

## Lists index (`/list`, route `frontend.b2c`)

`pages/list/list.blade.php`, rebuilt 2026-10-27 in the blog's look: it
includes `blog/partials/style` (tokens, centred header, search box, chips,
buttons) plus its own `list/partials/index-style`. `list.css` is no longer
loaded here, only by the single list pages.
- Data: `FrontendController::list()` — industries (`ListCategory`, List >
  Category), a cached per-industry digest (count + 6 sample lists), and a
  title search on `?q=`. Asked for JSON it returns the blog search box's
  shape, so the shared suggestion script works here too; that script reads
  `data-param` (`q`) and `data-noun` (`list`) off the form, defaulting to
  the blog's `search` / `article`.
- Wording: List > **List Page** (`ListController::page_settings`, route
  `admin.list.page.settings`), keys `list_page_{lang}_{field}` for the
  fields in `ListController::PAGE_TEXTS`. `{lists}`, `{industries}` and
  `{with}` in texts become live numbers, as do `{count}`/`{industry}`/
  `{Industry}` in the card texts and `{query}` in the results heading; "cta_notes" is one per line. The
  header has no "what every list holds" ticks, removed at the user's request.
- Icons: a drawn SVG per industry matched on its name; an admin icon is
  used instead unless it is `fa-exclamation-triangle`, the picker default
  every live industry carried.

## Sitemaps (`/sitemap.xml` and the list sitemaps)

`SitemapController`, views in `resources/views/frontend/sitemap/`.
`sitemap.xml` is an index of pages, b2b, blog, b2c, case study and career
sitemaps **plus one list sitemap per industry**. Built 2026-11-10, made
two-level 2026-11-19 at the user's request ("no third layer"):
- `sitemap.xml` > `/list_sitemap_{industry}.xml` (one per List > Category,
  `App\Sitemaps\ListSitemap`) > that industry's list pages. Nothing in
  between: `/list_sitemap.xml` is a 301 to `/sitemap.xml` (it was an index
  of the industries; a sitemap index may not hold another index anyway).
- An industry appears once it has a list a visitor can open (an empty
  sitemap is invalid); its sitemap is 404 until then. Lists are filtered
  like `list_single` (everything but drafts; imported rows have status
  "1"). A list goes in its category's sitemap whatever the category's
  status; if its category is gone it goes by its address (`/healthcare/x`
  > Healthcare's, or a new "Hospitality" one from `/hospitality/x`). Only
  lists matching no industry (a one-part address with no category) go in
  `list_sitemap_uncategorized.xml`. Why: on 2026-11-19 live's Healthcare
  lists had lost their category link and all 445 fell into uncategorized.
  Categories of the same slug in several languages share one sitemap.
- Real dates only: an industry's lastmod is its newest list's
  `updated_at`, a list's its own (the old view invented "10-15 days ago").
  The index views print `<lastmod>` only when there is a date.
- `/list` itself moved to `pages_sitemap.xml`.
- **Locally `public/sitemap.xml` (an old static file, in git) shadows the
  route** on the dev server; live serves `public_html`, which has no such
  file. Test the real one through the kernel or `tests/Feature/Sitemaps`.

## SEO head and structured data (`App\Seo`, 2026-12-09, AEO/GEO audit)

- `partials/header.blade.php` captures what `partials/og-meta` prints and
  passes it through `App\Seo\HeadTags::complete()`, which only **adds** what
  is missing: og:title/description/url/type/site_name, og:image (General
  Settings' site OG image), twitter:card, a tidied `<title>`. Anything a page
  already prints wins. Failures are reported and the head is printed as is.
- Pages whose head has no JSON-LD get one graph from `App\Seo\PageSchema`
  (route-name map: about, contact, FAQ, pricing with an Offer per priced
  plan, lists index, authors index and author pages with Person, email
  verifier, custom Pages records). An admin schema field that is filled still
  wins. The homepage also gets an FAQPage from Homepage content's FAQ list.
  /faq's FAQPage is microdata on `.fq-main` (don't add a JSON-LD one too).
- One Organization: `App\Seo\Organization` (id `{site}/#organization`,
  with the slash; og-meta, the blog listing and JobSchema were changed to the
  same ids). The company facts in it (phone etc.) are the ones the old blocks
  used; change them there once the facts are agreed.
- b2c pages: Service, not Product, and no more invented aggregateRating.
- Custom pages: a body `<h1>` becomes `<h2 class="h1">` when the breadcrumb
  (which holds the page's H1) is shown (`App\Seo\Headings`).
  When the breadcrumb is switched off (it is only hidden with `d-none`) and
  the content has its own `<h1>`, the breadcrumb's title is a `<p>` instead
  (`partials/breadcrumb.blade.php`), so the page keeps one H1.
- Blog posts drop empty headings and a "URL Slug: …" note at render.
- `pages_sitemap.xml`'s date in the index is the newest of its pages
  (`App\Sitemaps\PageDates`, also used by the pages sitemap itself).
- Live data fixes: migration `2026_12_09_000000_fix_placeholder_seo_texts`
  (exact-text guarded; backup in `storage/app/seo-fixes/`; rollback restores).
- `/llms.txt` is a static file served from `public_html` (copy in git at
  `public/llms.txt`); it is not generated. Re-check its links after URL changes.
- Tests: `vendor/bin/phpunit tests/Feature/Seo`.

## Page Manage: every page in one place (`/admin-home/page-manage`)

Built 2026-11-19 at the user's request ("one section, and inside all the
pages; click Affiliate and every option of the affiliate is there"). Sidebar
group **Page Manage** (right under Dashboard): All Pages (an overview card
per page, with search), then every page.
- **One list of pages: `App\SitePages\PageRegistry::definitions()`**: each
  page's public route and its tabs as [label, admin route, permission].
  **When you build a new page with its own route and admin screens, add it
  there**; the sidebar, the overview, the tab bars and Pages > All Pages all
  read it, and `tests/Feature/SitePages` fails if a route it names is gone.
- Opening a page (`admin.page.manage.show`) goes to its first screen the
  admin may open. The tabs **are the existing screens**, unchanged, saving
  where they always did; the admin layout draws a tab bar above any screen
  that is a page's tab (`backend/page-manage/partials/tabs`, fed by
  `App\View\Composers\PageManageTabsComposer`). Tab links carry `?pm={page}`
  (not `page`, list screens paginate with it) and the choice is kept in the
  session, so screens two pages share (Roles: Career and Working at) and
  screens that redirect after saving keep the right bar.
- `App\SitePages\PageManager`: what the signed-in admin may see (each tab
  keeps its screen's sidebar permission). `BuiltPages` (Pages > All Pages
  and the "hidden record" flag) now reads the registry too.
- **Address & SEO tab** (`admin.page.manage.seo`, Admin\PageManageController):
  for pages whose address and SEO live in Page Settings (`seo` key in the
  registry). `App\SitePages\PageSeo` reads/writes the same keys Page
  Settings does (`{seo}_page_slug`, `{seo}_page_{lang}_{name,meta_tags,
  meta_description,schema_code,meta_image}`), so the two never disagree.
  `SlugGuard` refuses an address another page has, one another route answers,
  or a custom page's (Pages record); an unchanged address always passes.
  Authors is `slug_editable => false`: web.php hardcodes `/author`.
  Changing an address does not yet redirect the old one.
- **Meta title & description tab** (same route) for the pages with fixed
  addresses: Working at, Email Verifier, Email Finder, Affiliate (2026-11-19).
  Their keys are the registry's `meta` map (`working_page_`, `ev_`, `ef_`,
  `af_{lang}_meta_title|meta_description`); the description keys are the
  ones their content screens already use. Templates read them through
  `PageSeo::valueFor($page, $field)`; a set meta title becomes the page's
  `meta-title` section, which `partials/og-meta` prints as the whole
  `<title>` (its two general branches check `@hasSection('meta-title')`).
  Email Verifier's description used to be hardcoded; it is the default now.
- og-meta's Case Studies title read `case_study_{lang}_meta_tags`, a key
  nothing writes; it now reads `case_study_page_…` (Page Settings / Page
  Manage) first. Note og-meta's per-page title chain only runs while About's
  SEO title is set (an old quirk, left as is).
- Affiliate, Email Verifier and Email Finder's seven links left General
  Settings in the sidebar (they are under Page Manage now; URLs unchanged).
- A Pages record whose slug a built route answers (live: "Email Verifier",
  id 37, hidden by `/email-verifier`) is flagged "Not shown on the site" in
  Pages > All Pages and on its edit screen: `/{slug}` is registered last.

## Form leads (the list pages' forms, Admin > List > Form Leads)

Built 2026-11-19. The single list page (`list/list-single.blade.php`) has
three forms; every submission is now kept in table `form_leads`
(`App\FormLeads`), before anything else happens:
- "Talk to marketing expert" (`service-lead.submit`, `/lead-submit`) and the
  sample request (`sample-lead.submit`, `/sample-submit`) still send the
  email they always sent to `success@go4database.com` (`LeadMailer`); a
  failed send only marks the lead `emailed = false` and is logged, the
  visitor sees no error. They answer back at the form (`#lead-form`,
  `#sample-data-section`) so the thank-you message is in view.
- "Get 1200 Free Leads" posts to `list-signup.submit` (`/list-signup`),
  which keeps a valid email and redirects to the app's login page with the
  form's UTM tags and `email=`, where the form used to go directly.
- The list page's redesign (homepage theme `list-theme.css`, images under
  `assets/frontend/images/list/`, login links with UTM tags) was made on
  live on 2026-11-10 and brought into git on 2026-11-19 (commit fcd8a81).
- All three are `ListLeadFormController` (the old
  `FrontendController@submit/submitSample` methods are no longer routed;
  left in place because live's FrontendController may differ from git).
  Each form includes `list/partials/form-guard` (hidden `list_id`, saved
  with the list title, and a `website_url` spam trap); routes are
  throttled and carry `tracking.identify:list_expert|list_sample|list_signup`
  (labels in `App\Tracking\Models\Identity::LABELS`).
- Admin: `Admin\FormLeadController`, `admin.form.leads*` under
  `/admin-home/list/form-leads` (permission Services, like the List menu):
  filter by form/status, search, status new/contacted/done, delete, CSV
  (spreadsheet formulas neutralised, phone numbers kept). Also a tab on the
  Lists page in Page Manage. Migration
  `2026_11_19_100000_create_form_leads_table`.
- Tests: `vendor/bin/phpunit tests/Feature/FormLeads`.

## Careers (`/career`, its categories, roles and `/apply/{id}`)

Rebuilt 2026-10-30 in the blog's look (it includes `blog/partials/style`,
then `jobs/partials/style`, CSS and JS inline, so it deploys as views).
Live's slug is `career` (`career_with_us_page_slug`; locally `jobs` unless set).
- One board view, `pages/jobs/jobs.blade.php`, serves `/career`, a category
  (`/career/{slug}`, which `jobs_single` checks before jobs) and
  `/career-search` (JSON for the search box's instant results).
  `FrontendController::career_board()`; the queries are `App\Careers\JobBoard`:
  published, this language, deadline not passed (a role is open through its
  whole deadline day; an unreadable deadline counts as none). Closed roles
  leave the lists but keep their page (marked closed, `noindex`).
- A role (`jobs-single`): sections cleaned at render by
  `App\Careers\JobContent` (Google Docs pastes: inline styles, spans, empty
  paragraphs; styled-span bold kept as `<strong>`). The DB is left as written.
- Apply (`jobs-apply`): draws the Form Builder's Apply Job Form fields with
  labels, same names/required/mimes, and posts to the untouched
  `JobPaymentController::store_jobs_applicant_data` (fees and gateways as
  before). Job applications name the visitor in Tracking (`job_application`).
- Wording: Jobs > Job Page Settings, `career_page_{lang}_{key}`, defaults in
  `App\Careers\CareerText::DEFAULTS` (the admin screen shows the same ones);
  role page labels are Job Single Page Settings', defaults in
  `CareerText::LABELS`. "Roles Shown Before Show More" is `site_job_post_items`.
- Categories (Jobs > Job Category) now edit their slug, meta description and
  SEO title; live already had those columns (added by hand), the migration
  `2026_10_30_000000` adds only what's missing. Bulk delete keeps categories
  still holding a job (that orphaned "Inside Sales Executive", which 500ed).
- SEO: `og-meta` hands career routes to `@yield('career-schema')` before its
  URL-word checks (which gave "b2b-sales-leader" the B2B lists' markup and a
  broken BreadcrumbList); `App\Careers\JobSchema` builds valid JSON-LD,
  with a JobPosting per open role for Google's job search (address parts and
  salary currency in Job Page Settings). Role views pass `role_category`, not
  `job_category`, and the apply view `$role`, not `$job`: og-meta titles any
  page holding those after the category / the role.
- Drafts are 404 for visitors (they used to be public); a logged-in admin
  previews one at its address. `career_sitemap.xml` lists only published,
  open roles and published categories.
- Fixed in Jobs admin: a job saved with the Slug box empty got
  `Str::slug($title, $lang)` (the language as separator: "qaentenstengienr"),
  and a clone got its title plus digits, spaces and all. Note the admin's
  date boxes are bootstrap-datepicker (admin-master): typing into them from
  a test script is cleared on blur, set them through `datepicker('update')`.
- No route was added: the career pages use the same five addresses as
  before; only `POST /apply` gained the Tracking identity middleware.
- Tests: `vendor/bin/phpunit tests/Unit/Careers tests/Feature/Careers`.

### Working at Go4Database (`/career/working-at-go4database`)

Built 2026-11-02 after ZoomInfo's "Working at" page, in the homepage's colours
(the hero's pink-purple-blue gradient and dot grid, home.css `.g4d-hero`)
with original copy, and **about the company, not a list of roles** (the user
asked for that): header (+ quotes from the team), Who we are, What we do,
How we work, What our customers say, Where we work, Our teams, an optional
band, Join the team. Open roles stay on /career, which every button opens.
A version in ZoomInfo's exact section order (with the roles list and
filters) was built and rejected by the user: keep this one.
Route `frontend.jobs.working`, registered before `career/{slug}` so it isn't
taken for a team or role; view `pages/jobs/working.blade.php` +
`partials/working-style` (CSS only, inline).
- Data: `App\Careers\WorkingPage`: the blocks by section, the newest
  published customer `Testimonial`s (same as the homepage's), offices with
  the count of open roles whose `job_location` contains their filter word
  (the office link is a /career-search for it), teams with open roles
  (`JobBoard`, so counts match /career; each links to its team page).
- Admin: Jobs > Working at Go4Database (`JobsController::working_page`,
  `admin.jobs.working.*`): wording per language (`working_page_{lang}_{key}`,
  defaults in `App\Careers\WorkingPageText`; `story_text` is one paragraph
  per line, "none" hides), team photos (`working_page_team_image_{category
  id}`), and blocks in table `career_page_items`, sections `offering` (with
  `link`, a /path or https URL), `value`, `quote`, `office` (with `filter`).
  `CareerPageItem::SECTIONS` says which fields each section uses. The
  migration seeds offerings and values worded from the site's pages and job
  posts, and the Noida office; quotes start empty and must be real people.
- Header (2026-11-02): built like the homepage hero banner (rounded
  gradient panel, dots fading right, green glow orbs, dashed data lines);
  the quote cards sit in `.g4w-people` after it and overlap its bottom
  edge onto the white page, like the homepage search card. Decoration is
  in the header's pink-purple (icon tiles, empty photo panels, quote marks,
  initials); links stay the site's green, as on the homepage.
- Photos go through the view's `$photo()`, which returns null when the
  media file is missing (checked from the web root and under `public/`),
  so cards show an initial or icon instead of a broken image.
- The header's quotes are a coverflow carousel like ZoomInfo's (script in
  `working-style` sets each card's `data-pos`, -2..2 or `far`; CSS places
  them): the first line of a quote is its headline, the rest its body; name
  in a serif, photo over a pink-purple circle (initial when there's no
  photo). A quote's `cutout` flag (admin tick box) says its photo is a PNG
  with the background removed: it then stands in front of the circle like
  ZoomInfo's; otherwise the photo is cropped to a round portrait in it.
  Locally, admin uploads land in the project root's `assets/` (the dev
  server's working directory), not `public/assets/`, so they 404 there.
  Arrows, dots, side-card click, swipe, arrow keys, 7s auto-advance that
  pauses on hover/focus and is off for reduced motion; without script, a
  sideways-scrolling row.
- `CareerText` and `WorkingPageText` share `App\Careers\PageText`.
- /career links to it from the "Why people join us" heading
  (`career_page_{lang}_working_link`, "none" hides). It is in
  `career_sitemap.xml` and in Pages › All Pages' built pages.
- The media picker shows no library images locally (local media records and
  files don't match; Site Identity behaves the same); it works on live.

## Tracking (Admin → Tracking)

Built 2026-10-29: first-party visit and click tracking, a self-contained
module in `app/Tracking/` (its own provider, routes, migrations, views and
tests). **Read `app/Tracking/README.md` before changing it**; it has the
layout, data flow, settings keys, operations and the app's message spec.
- Every page is tracked through one include in `partials/footer.blade.php`
  (`tracking::tracker`), started after `load`, not printed for logged-in
  admins. It posts to `/t/collect`, which runs outside the `web` group.
- Names come only from forms (`tracking.identify:*` middleware on five
  routes in `web.php`, controllers untouched) and from the app's signed
  `POST /t/app-event`. Sign up / Log in links to the app get `g4v=<visitor
  id>` at click time; the app must send it back (README spec).
- No Composer packages were added (the location-file reader and device
  parsing are in the module), so deploys stay file copies. Run its
  migrations with `--path=app/Tracking/Database/Migrations` only; the
  location files come from `php artisan tracking:geo-update` (git-ignored,
  `storage/app/tracking/geo/`).
- Its scheduler jobs need `schedule:run` in the **site user's** crontab.
- Tests: `vendor/bin/phpunit tests/Unit/Tracking` and
  `vendor/bin/phpunit --testsuite Feature --filter Tracking`.

## AEO Monitor (Admin → AEO Monitor)

Built 2026-12-10 at the user's request ("in the backend make an AEO and GEO
tracker … a section: fix this error, why we have to fix it, how"). A
self-contained module in `app/AeoMonitor/` like Tracking (own provider,
config, routes, migrations, views, tests). **Read `app/AeoMonitor/README.md`
before changing it.**
- Admin only, no public URL; permission "AEO Monitor" (`aeo_monitor`).
  Screens: Overview (score, critical count, changes, AI mention rate),
  Problems (each with what / why / how / where, mute with a reason),
  Changes, Fixes made (undo), AI answers, Questions, Signals, Settings.
- `aeo:check` daily 06:10 reads the live pages like a crawler and runs the
  checks in `Checks/`; critical problems count at once, the rest after two
  runs in a row. "Fix it here" exists only for meta titles/descriptions held
  in the DB (Page Manage options, `pages`, `blogs`), with undo; it never edits
  code. Add a check: a class + `AeoMonitorServiceProvider::CHECKS` + a fault in
  `tests/Feature/AeoMonitor/ChecksTest`.
- AI answers (`aeo:answers`, OpenAI / Perplexity / Gemini / Anthropic with web
  search, Claude Opus as fact judge) are off until switched on with a key;
  a monthly budget stops a round before it is passed. Only the questions
  (and, to the judge, the confirmed public facts) leave the server.
- Signals (`aeo:signals`): AI crawler hits from the access log, AI-referred
  GA4 sessions, Search Console clicks; each optional.
- Company facts, provable claims and competitors are Settings, not code: the
  checks compare the site and the answers with them.
- Tests: `vendor/bin/phpunit tests/Feature/AeoMonitor tests/Unit/AeoMonitor`.

## Chat widget

The conversation system itself runs on a **separate server owned by the user**
(a `.in` domain), not in this codebase. This repo only contains the bubble and
a server-side bridge to that API.

- `resources/views/frontend/partials/chat-widget.blade.php` — launcher, panel,
  CSS and JS all in one file. CSS is inlined **on purpose**: production's
  `public_html/assets` is a real directory rather than a link to
  `@core/public/assets`, so a separate stylesheet would need copying by hand on
  every deploy. Don't split it out.
- `ChatWidgetController@send` (`POST /chat/send`, throttled) forwards the
  message to the external API server-to-server. The browser never calls the
  other domain, which is what avoids CORS, keeps the API key off the page, and
  allows the far end to be plain HTTP.
- `ChatWidgetSettingsController` — admin screen at General Settings → Chat
  Widget Settings. Endpoint, auth header/value, request field names, reply
  field path, timeout and all visitor-facing copy are `chat_widget_*` static
  options, so retargeting the API is an admin change, never a deploy. It also
  has a `test()` action that sends one throwaway message and returns the raw
  response, which is how you discover an unfamiliar API's reply field.
- Reply extraction tries `REPLY_CANDIDATES` in order when `reply_path` is
  blank; a plain-text (non-JSON) response body is used as-is.
- **Off unless `chat_widget_status` is `1`.** Included only by
  `home-01.blade.php`; move the `@include` into `frontend.partials.footer` to
  put it on every page.

## Navbar — one menu, one shared design

- **The menu items everywhere come from the Menu Builder**:
  `render_frontend_menu($primary_menu)`, where `$primary_menu` = the default
  `Menu` record (`app/MenuBuilder/`, admin at Appearance Settings → Menus
  Manage, `MenuController`, table `menus`; `$primary_menu` is injected by
  `GlobalVariableMiddleware`). B2B Leads is a `ServiceMegaMenu` item, which
  is where its mega menu comes from. Editing Menus Manage changes the
  homepage and every inner page alike.
- **`navbar-new.blade.php`** — the homepage's (`home-01`). Renders that menu,
  but keeps its own hardcoded logo (`assets/frontend/images/logo.png`,
  linking `#top`) and GA-tagged Log in / Sign up buttons. Its old hardcoded
  menu is still in the file as a fallback, shown only when the admin menu
  renders empty (e.g. a local DB with no default menu, which is the case
  locally today, so the local homepage shows the fallback).
- **`navbar-variant/navbar-04.blade.php`** — every inner page on live
  (`frontend-page-master` includes `navbar-{{navbar_variant}}`, and live's
  `navbar_variant` is `04`). Logo from `site_logo`. Locally `navbar_variant`
  is empty, so local inner pages render the old theme `navbar-.blade.php`
  instead and can't be used to preview the live inner-page navbar.
  `navbar.blade.php` is an unused twin of navbar-04 (home-02/03/04 only).
- **`navbar-style.blade.php`** — the CSS and JS all three share, inline so
  it deploys as a view. Everything is scoped to `#g4d-header`, which
  outranks home.css's old `!important` nav rules and the inline style the
  menu builder writes onto `.g4d-nav`; those were left in place, not
  removed. It also: glides a highlight between items and rests it on the
  current page; adds the icon tile and one-line description to each
  dropdown item from a path/label map in its script (the menu builder has no
  description field), drawn via `data-*` attributes and CSS so the link text
  stays a plain title for `mobile-nav.js`, which copies it into the phone
  drawer; switches to the drawer below 1100px (`mobile-nav.css` itself
  switches at 992px; the partial brings it forward); and lets a dropdown
  label that is a real page (B2B Leads → `/b2b`) navigate on click despite
  `home-01.js`, which makes every label click-to-toggle on the homepage.
- Mega menu column titles are `<p class="mega-col-title">`, not `<h4>`: as
  headings they came before every page's `<h1>`. The phone drawer that
  `mobile-nav.js` builds is a `div` (an `<aside>` may not take
  `role="dialog"`). `<html lang>` turns the `en_US` slug into `en-US`.
- Which home page variant (01–21) is live: Appearance Settings → Home
  Variant (`admin.home.variant`, `AdminDashboardController@home_variant`).
  Which inner-page navbar style is used: Appearance Settings → Navbar
  Settings (`admin.navbar.settings`, sets `navbar_variant`).

## Logo / favicon — inconsistent source of truth

- **Favicon**: consistently DB-driven everywhere including the homepage —
  `header.blade.php` reads `site_favicon` (General Settings → Site
  Identity). One source of truth.
- **Logo**: DB-driven (`site_logo`/`site_white_logo`, same Site Identity
  screen) on every inner page and on `navbar.blade.php`, but **hardcoded**
  to `assets/frontend/images/logo.png` in `navbar-new.blade.php`. Changing
  the logo in admin currently updates every page except the live homepage.

## Footer

One footer for the whole site: `resources/views/frontend/partials/footer.blade.php`,
included by both `frontend-master.blade.php` and
`frontend-page-master.blade.php`. CSS is inline in the file, for the same
deploy reason as the chat widget.
- Four link columns ("Product Features", "Popular Datasets", "Healthcare
  Industry Lists", "Compliances") — **DB-driven**: each is a menu picked by
  the `footer_column_{one..four}_menu_id` / `_title` static options
  (Appearance Settings → Footer Settings); a column with no menu is left out.
- "Ask AI about Go4Database" (under the social icons) — **hardcoded**: five
  tiles opening ChatGPT, Perplexity, Grok, Claude and Google AI Mode with a
  prefilled question (`$askAiPrompt` in the file); clicks go to GA4 as
  `ask_ai` with the assistant name.
- Copyright line — **DB-driven**, `get_footer_copyright_text()` reads
  `site_{lang}_footer_copyright` (General Settings → Basic Settings).
- Social icons — **DB-driven**, `SocialIcons::all()` (Topbar Settings →
  social items; shared list used by both top bar and footer).
- Appearance Settings → Footer Color Settings writes static-option keys
  (`footer_widget_title_color` etc.) that **no longer appear anywhere** in
  the current `footer.blade.php` — dead admin control.
- A duplicate `footer.blade copy.php` exists (backup, not routed) — ignore.

## Top bar / contact info

- **`TopBarController`** — navbar CTA button text/toggle, `SocialIcons`
  CRUD, home-07-specific info items. Admin: Appearance Settings → Topbar
  Settings, `/admin-home/appearance-setting/topbar-settings`.
- **`ContactInfoController`** / model `ContactInfoItem` (table
  `contact_info_items`) — Admin: All Page Settings → Contact Page Manage →
  Contact Info. Data IS fetched by `FrontendController@index` and passed to
  home-01, but **home-01.blade.php never reads it** (dead on the homepage);
  it IS rendered on the real Contact Us page and on `home-10`/`home-14`.

## General Settings (`GeneralSettingsController`, prefix `/admin-home/general-settings/...`)

One controller, ~20 sub-pages, all under `resources/views/backend/general-settings/`:
Site Identity (logo/white-logo/favicon) · Basic Settings (title, tagline,
footer copyright, OG image, sticky nav, maintenance mode, language switcher,
SSL redirect) · Color Settings · Typography · SEO (meta tags/description/
schema) · Third-party Scripts · Email Template · Email Settings
(per-form success messages) · SMTP · Page Settings (per-page slugs/meta) ·
Payment Gateway (PayPal/Paytm/Razorpay/Paystack/Mollie/COD/Flutterwave/
Midtrans/Payfast/Cashfree/Instamojo/Mercado Pago) · Custom CSS/JS · Cache ·
GDPR · Preloader · Popup · Sitemap · RSS Feed · Module toggles · DB Upgrade ·
License (Envato key). All persist via `update_static_option()`/
`get_static_option()` into `static_options` — same mechanism as everything
above.

## Home page variants (`static_options.home_page_variant`, `'01'`–`'21'`)

Numeric string picks `home-XX.blade.php` directly — no name-based routing.
Each variant has a matching **admin section-editor** controller (returns
views under `backend.pages.home.<vertical>.*`) surfaced conditionally in
the sidebar's "Home Page Manage" submenu based on the active variant. There
is no separate "frontend renderer" controller per vertical — the blade file
itself is the renderer, fed by `FrontendController@index` + variant-specific
branches inside it.

| Variant | Vertical | Admin controller |
|---|---|---|
| 01–04 | Default multipurpose (01 = **live**, 02 adds team, 03 drops quality/adds CTA+brands, 04 adds team) | `HomePageController` |
| 05 | Portfolio | `PortfolioHomePageController` |
| 06 | Logistics | `LogisticsHomePageController` |
| 07 | Industry | `IndustryHomePageController` |
| 08 | Creative Agency | `CreativeAgencyHomePageController` |
| 09 | Construction | `ConstructionHomePageController` |
| 10 | Lawyer | `LawyerHomePageController` |
| 11 | Political | `PoliticalHomePageController` |
| 12 | Medical | `MedicalHomePageController` |
| 13 | Charity | `CharityHomePageController` |
| 14 | Creative Design Agency | `CreativeDesignAgencyHomePageController` |
| 15 | Fruit (sic "Frouit") | `FrouitHomePageController` |
| 16 | Cleaning | `CleaningHomePageController` |
| 17 | Course | `CourseHomePageController` |
| 18 | Grocery | `GroceryHomePageController` |
| 19 | Fashion Ecommerce | `Admin\FashionEcommerceHomePageController` (admin-only, no root frontend controller) |
| 20 | Newspaper | `Admin\NewspaperHomePageManageController` |
| 21 | Creative Agency ("Two") | `Admin\CreativeAgencyHomePageManageController` |

Dead/stray files in `home-pages/`: `home-new.php` (5 bytes, "hello",
referenced by a broken `@include` missing a closing quote in
`frontend-home-demo.blade.php`), `home-01.blade copy.php` (backup),
`page-builder.blade.php` (stub for the alternate drag-drop Page Builder
render path, toggled by `static_options.home_page_page_builder_status` —
currently off).

## Content vertical modules

Pattern: frontend is served by the monolithic `FrontendController.php`
(~2500 lines) for most verticals; admin CRUD is a same-named root-level
controller (not namespaced under `Admin/`) gated by
`adminPermissionCheck:*` middleware in `routes/admin.php`. Only Courses and
Appointments get dedicated `App\Http\Controllers\Frontend\*` classes.
Several "sub-entity" models have no dedicated admin controller — folded
into the parent (`EventAttendance`/`EventPaymentLogs`→`EventsController`,
`DonationLogs`→`DonationController`, `JobApplicant`→`JobsController`,
`ProductRatings`→`ProductsController`).

| Module | Model → table | Admin controller(s) | Admin views |
|---|---|---|---|
| Blog | `Blog`→`blogs`, `BlogCategory`, `Author`→`author_new` | `BlogController`, `AuthorController` | `backend/pages/blog/`, `backend/pages/author/` |
| Courses | `Course`, `CoursesCategory`, `CourseInstructor`, `CourseLession`, `CourseReview`, `CourseCoupon`, `CourseEnroll`, `CourseCurriculm`, `CourseCertificate` | `CoursesController` + category/coupon/instructor/lesson/review controllers, `Admin\CourseCertificateController`, `Admin\CourseEmailTemplateController` | `backend/courses/` |
| Jobs | `Jobs`, `JobsCategory`, `JobApplicant` | `JobsController` (jobs + applicants), `JobsCategoryController` | `backend/jobs/` |
| Events | `Events`, `EventsCategory`, `EventAttendance`, `EventPaymentLogs` | `EventsController` (events + attendance + payment logs), `EventsCategoryController` | `backend/events/` |
| Appointments | `Appointment`, `AppointmentCategory`, `AppointmentBooking`, `AppointmentBookingTime`, `AppointmentReview` | `AppointmentController` + category/booking-time/booking/review controllers | `backend/appointment/` |
| Donations | `Donation`, `DonationLogs` | `DonationController` (donations + payment logs) | `backend/donations/` |
| Products/Ecommerce | `Products`, `ProductCategory`, `ProductSubCategory`, `ProductVariant`, `ProductOrder`, `ProductCoupon`, `ProductShipping`, `ProductRatings` | `ProductsController` + category/subcategory/variant/coupon/shipping controllers, `ProductOrderController` | `backend/products/` |
| Misc blocks | `Testimonial`, `TeamMember`, `PricePlan`(+Category), `Brand`, `Works`/`WorksCategory`, `CaseStudy`/`Category`, `Faq`, `KeyFeatures`, `Counterup`, `HeaderSlider`, `ContactInfoItem`, `Services`/`ServiceCategory`/`ServiceSubcategory` | one controller each, same name as model | `backend/pages/{works,case-study,service,price-plan}/` + single-file views `faqs.blade.php`, `team-member.blade.php`, `brand.blade.php`, `counterup.blade.php`, `key-features.blade.php`, `testimonial.blade.php` |

Known dead/stale code (leave alone unless asked to clean up):
`app/Http/Controllers/ServiceController-old.php`,
`app/Http/Controllers/MediaUploadControllerOld.php`,
`ProductRatingsController.php` (orphaned, not wired into any route),
`service-old.blade.php` / `service-single-old.blade.php`.

## Admin panel navigation (ground truth of what's reachable in the UI)

`resources/views/backend/partials/sidebar.blade.php`. Top-level groups:
Dashboard, Admin Manage, Users Manage, Newsletter Manage, Pages, Blogs,
Author, Advertisements, B2C, List, Case Study, B2B, Image Gallery, Video
Gallery, Price Plan, Faq, Brand Logos, Team Members, Testimonial, Counterup,
All Modules, **All Page Settings** (Home Page Manage, About Page Manage,
Contact Page Manage, etc.), **Appearance Settings** (Topbar, Navbar, Home
Variant, Breadcrumb, Footer Color, Menus Manage, Widgets Manage, Popup
Builder, Form Builder, Email Templates, Media Images), **General Settings**
(see above), Languages. Each item gated by
`check_page_permission_by_string('<Permission Name>')`.

## Workflow rule for future edit requests

When asked to change a frontend section:
1. Find the section in `home-01.blade.php` (or the relevant page) and check
   whether it renders from a `static_options` key / Eloquent model
   (admin-editable) or is plain hardcoded HTML (blade-only edit) — see the
   table above for home-01 specifically.
2. If admin-editable: change it through the admin controller/route (so the
   admin panel stays truthful) rather than hardcoding the new value into
   the blade file.
3. If hardcoded: edit the blade file (and matching CSS/JS under
   `public/assets/frontend/`) directly — there is no backend counterpart,
   don't go looking for one.
4. If unsure which, grep the blade file for `static_options`/
   `filter_static_option_value`/`get_static_option`/an Eloquent variable
   name before editing either side.

## Full inventory (for grep-ability, not memorization)

- **Frontend views** (`resources/views/frontend/`, 212 files): `home-pages/`
  (24), `pages/` (16 direct + 16 subfolders: products, courses, blog,
  events, jobs, service, work, appointment, donations, knowledgebase,
  case-study, emails, list, author, package, support-ticket),
  `partials/` (34 direct + `navbar-variant/`, `preloader/`,
  `custom-js-for-page-builder-addon/`), `payment/` (11), `sitemap/` (9),
  `user/` (5 + `dashboard/` 14). Root-level: `frontend-home.blade.php`,
  `frontend-home-demo.blade.php`, `frontend-master.blade.php`,
  `frontend-master-new.blade.php`, `frontend-page-master.blade.php`,
  `home.blade.php`, `maintain.blade.php`, `thankyou.blade.php`.
- **Backend views** (`resources/views/backend/`, ~27 top-level folders):
  appointment, courses, donations, email-template, events, form-builder,
  frontend-user, general-settings, image-gallery, jobs, knowledgebase,
  languages, maintain-page, media-images, newsletter, package-order-manage,
  page-builder, pages (contains `home/`, `blog/`, `works/`, `case-study/`,
  `service/`, `price-plan/`, `menu/`, `contact-page/`), partials,
  payment-logs, popup-builder, products, quote-manage, support-ticket,
  user-role-manage, video-gallery, widgets.
- **Migrations**: 126 files, `2014_10_12` (Laravel stock) through
  `2026_09_08` (same-day). Core content-architecture migrations:
  `create_static_options_table`, `create_pages_table`, `create_menus_table`,
  `create_widgets_table`, `create_page_builders_table`.
- Models live flat under `app/` (no `app/Models/`), all rely on Laravel's
  default table-name convention (no explicit `$table` found in a spot check
  of 15 core models) except two appointment models
  (`AppointmentCategory`, `AppointmentBookingTime`) which also use the
  default convention.
