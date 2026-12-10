<?php

/*
| Fixed behaviour of the AEO / GEO Monitor. Things the owner changes (pages,
| company facts, keys, budget) are settings in the admin, not here; this file
| holds what only a developer should change, with the reason next to it.
*/
return [
    'routes' => [
        'admin_prefix' => 'admin-home/aeo-monitor',
    ],

    'http' => [
        // Identifies the monitor in the site's own access log. Not a browser,
        // so the Tracking module never counts it as a visit.
        'user_agent' => 'Go4DatabaseAEOMonitor/1.0 (+https://www.go4database.com)',
        'timeout' => 25,
        'concurrency' => 6,
        'max_body_bytes' => 4_000_000,
    ],

    // Pages checked on every run when the admin has not listed its own.
    // The newest blog post and one list page are added from the sitemaps.
    'default_pages' => [
        '/', '/about', '/contact', '/pricing', '/faq', '/blog', '/list',
        '/career', '/career/working-at-go4database', '/author',
        '/email-verifier', '/email-finder', '/affiliate', '/case-study',
        '/privacy-policy', '/gdpr-ccpa', '/iso', '/reseller',
    ],

    // Structured data each page should carry (any one of the types per row).
    // Paths are matched exactly; "blog-post" means any /blog/{slug} page.
    'expected_schema' => [
        '/' => [['Organization'], ['WebSite'], ['FAQPage']],
        '/about' => [['AboutPage', 'WebPage']],
        '/contact' => [['ContactPage', 'WebPage']],
        '/pricing' => [['Offer']],
        '/faq' => [['FAQPage']],
        '/list' => [['CollectionPage', 'WebPage']],
        '/author' => [['CollectionPage', 'WebPage']],
        'blog-post' => [['BlogPosting', 'Article', 'NewsArticle'], ['BreadcrumbList']],
    ],

    // Minimum words of visible text before a page counts as thin.
    'thin_content' => [
        '/about' => 300,
        'default' => 120,
    ],

    // AI crawlers in robots.txt. "search" bots decide whether we can be found
    // and cited in AI answers at all; "training" bots feed future models.
    'ai_bots' => [
        'search' => ['OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'Perplexity-User', 'Claude-SearchBot', 'Claude-User', 'Googlebot', 'Bingbot', 'DuckAssistBot', 'Applebot'],
        'training' => ['GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'meta-externalagent', 'Amazonbot', 'cohere-ai', 'Bytespider'],
    ],

    // Texts that mean a title or description was never filled in.
    'placeholder_patterns' => [
        '/^(title|description|meta (title|description)|page title|seo title|untitled|home|about us|test)$/i',
        '/lorem ipsum/i',
        '/\b(title|description) (here|goes here)\b/i',
        '/^\{.*\}$/',
        '/crm software examples/i',
    ],

    // Claims that need proof before AI assistants repeat them. The owner marks
    // the true ones as verified in Settings.
    'claim_patterns' => [
        'ISO 27001' => '/ISO\s*\/?\s*IEC\s*27001|ISO\s*27001/i',
        'SOC 2' => '/SOC\s*2\b/i',
        'Star rating' => '/\b[3-5]\.\d\s*(\/\s*5|out of 5|stars?)\b/i',
        '"#1" or "best" claim' => '/#\s?1\s+(b2b|data|lead|provider|platform)|\bthe best b2b\b/i',
    ],

    // Severity weights for the 0-100 score: 100 minus the sum, floored at 0.
    'score_weights' => ['critical' => 12, 'warning' => 4, 'info' => 1],

    // A warning or info has to show up in this many runs in a row before it
    // counts, so one slow response is not an alarm. Critical counts at once.
    'confirm_after_runs' => 2,

    // Keep this many days of runs, changes and answers.
    'retention_days' => 400,

    // Words that are page furniture, not content, when comparing changes.
    'change_fields' => ['title', 'description', 'canonical', 'robots', 'h1', 'schema', 'og_image'],

    'answers' => [
        'max_questions' => 25,
        'default_frequency_days' => 7,
        'default_monthly_budget_usd' => 20,
        // Estimated cost of one call, used for the budget before the provider
        // bills it. Kept high on purpose so the cap is never exceeded.
        // Worst case per question, searches included, so the budget is never passed:
        // OpenAI tokens + web search call; Perplexity Sonar; Gemini + Google Search grounding;
        // Claude: up to 2 requests × (3 searches at $0.01 + tokens); judge: one Opus call.
        'estimated_cost_usd' => [
            'openai' => 0.05, 'perplexity' => 0.02, 'gemini' => 0.05, 'anthropic' => 0.12, 'judge' => 0.04,
        ],
        'timeout' => 90,
    ],

    'signals' => [
        // Hostnames AI assistants send as the referrer when a reader clicks a citation.
        'ai_referrers' => [
            'chatgpt.com' => 'ChatGPT', 'chat.openai.com' => 'ChatGPT',
            'perplexity.ai' => 'Perplexity', 'www.perplexity.ai' => 'Perplexity',
            'gemini.google.com' => 'Gemini', 'copilot.microsoft.com' => 'Copilot',
            'claude.ai' => 'Claude', 'you.com' => 'You.com', 'phind.com' => 'Phind',
            'chat.deepseek.com' => 'DeepSeek', 'grok.com' => 'Grok', 'meta.ai' => 'Meta AI',
        ],
        // How much of a log file to read per run at most.
        'max_log_bytes' => 64_000_000,
        // A week this much lower than the week before becomes a warning.
        'drop_warning_ratio' => 0.30,
    ],
];
