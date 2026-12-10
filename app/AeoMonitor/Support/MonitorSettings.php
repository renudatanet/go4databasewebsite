<?php

namespace App\AeoMonitor\Support;

use App\AeoMonitor\Contracts\OptionStore;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Every setting of the monitor, typed, under `aeo_*` static options.
 * Secrets (API keys, Google credentials) are stored encrypted with the app
 * key and never sent back to the browser.
 */
final class MonitorSettings
{
    public const FACT_FIELDS = [
        'telephone' => 'Phone',
        'email' => 'Public email',
        'street_address' => 'Street address',
        'locality' => 'City',
        'region' => 'State / region',
        'postal_code' => 'Postal code',
        'country' => 'Country',
    ];

    public const ENGINES = ['openai' => 'ChatGPT (OpenAI)', 'perplexity' => 'Perplexity', 'gemini' => 'Gemini (Google)', 'anthropic' => 'Claude (Anthropic)'];

    public const SECRETS = ['openai_key', 'perplexity_key', 'gemini_key', 'anthropic_key', 'google_credentials'];

    public function __construct(private OptionStore $options)
    {
    }

    public function baseUrl(): string
    {
        $url = trim((string) $this->options->get('aeo_base_url', ''));
        if ($url === '') {
            $url = (string) config('app.url');
        }

        return rtrim($url, '/');
    }

    /** @return list<string> paths, each starting with "/" */
    public function pages(): array
    {
        $lines = $this->lines('aeo_pages');
        $paths = $lines === [] ? config('aeo-monitor.default_pages') : $lines;

        return array_values(array_unique(array_map(fn ($p) => self::path($p), $paths)));
    }

    public function pagesText(): string
    {
        return implode("\n", $this->pages());
    }

    public function brand(): string
    {
        return trim((string) $this->options->get('aeo_brand', '')) ?: 'Go4Database';
    }

    /** @return array<string, string> confirmed company facts; empty ones left out */
    public function facts(): array
    {
        $facts = [];
        foreach (array_keys(self::FACT_FIELDS) as $field) {
            $value = trim((string) $this->options->get('aeo_fact_' . $field, ''));
            if ($value !== '') {
                $facts[$field] = $value;
            }
        }

        return $facts;
    }

    /** @return list<string> claims the owner has confirmed are true */
    public function verifiedClaims(): array
    {
        return $this->lines('aeo_verified_claims');
    }

    /** @return list<string> old or wrong facts that must not appear anywhere */
    public function forbiddenTexts(): array
    {
        return $this->lines('aeo_forbidden_texts');
    }

    /** @return list<string> */
    public function competitors(): array
    {
        $list = $this->lines('aeo_competitors');

        return $list !== [] ? $list : ['Apollo.io', 'ZoomInfo', 'Lusha', 'Seamless.AI', 'Cognism', 'UpLead', 'RocketReach', 'Hunter'];
    }

    public function alertEmail(): ?string
    {
        $email = trim((string) $this->options->get('aeo_alert_email', ''));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    // ---- AI answers (phase 3)

    public function answersEnabled(): bool
    {
        return $this->options->get('aeo_answers_enabled', '0') === '1';
    }

    /** @return list<string> engines switched on that also have a key */
    public function activeEngines(): array
    {
        $on = array_filter(explode(',', (string) $this->options->get('aeo_answer_engines', '')));

        return array_values(array_filter($on, fn ($e) => isset(self::ENGINES[$e]) && $this->secret($e . '_key') !== null));
    }

    /** @return list<string> */
    public function selectedEngines(): array
    {
        return array_values(array_filter(explode(',', (string) $this->options->get('aeo_answer_engines', '')), fn ($e) => isset(self::ENGINES[$e])));
    }

    public function answersFrequencyDays(): int
    {
        return max(1, (int) ($this->options->get('aeo_answers_frequency_days', '') ?: config('aeo-monitor.answers.default_frequency_days')));
    }

    public function monthlyBudget(): float
    {
        $value = $this->options->get('aeo_answers_budget', '');

        return $value === null || $value === '' ? (float) config('aeo-monitor.answers.default_monthly_budget_usd') : max(0.0, (float) $value);
    }

    public function model(string $engine): ?string
    {
        $value = trim((string) $this->options->get('aeo_model_' . $engine, ''));

        return $value === '' ? null : $value;
    }

    // ---- Signals (phase 4)

    public function accessLogPath(): ?string
    {
        $value = trim((string) $this->options->get('aeo_log_path', ''));

        return $value === '' ? null : $value;
    }

    public function ga4Property(): ?string
    {
        $value = preg_replace('/\D/', '', (string) $this->options->get('aeo_ga4_property', ''));

        return $value === '' ? null : $value;
    }

    public function searchConsoleSite(): ?string
    {
        $value = trim((string) $this->options->get('aeo_gsc_site', ''));

        return $value === '' ? null : $value;
    }

    // ---- storage

    public function get(string $key, ?string $default = null): ?string
    {
        return $this->options->get('aeo_' . $key, $default);
    }

    public function set(string $key, ?string $value): void
    {
        $this->options->set('aeo_' . $key, $value);
    }

    /** @param array<string, string|null> $values */
    public function update(array $values): void
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value);
        }
    }

    public function secret(string $name): ?string
    {
        $stored = (string) $this->options->get('aeo_secret_' . $name, '');
        if ($stored === '') {
            return null;
        }
        try {
            $value = Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }

        return $value === '' ? null : $value;
    }

    public function hasSecret(string $name): bool
    {
        return $this->secret($name) !== null;
    }

    public function setSecret(string $name, ?string $value): void
    {
        $value = $value === null ? '' : trim($value);
        $this->options->set('aeo_secret_' . $name, $value === '' ? '' : Crypt::encryptString($value));
    }

    /** "/about" from "about", "/about/", "https://site/about". */
    public static function path(string $value): string
    {
        $value = trim($value);
        if (preg_match('#^https?://#i', $value)) {
            $value = (string) (parse_url($value, PHP_URL_PATH) ?? '/');
        }
        $value = '/' . trim($value, '/');

        return $value === '//' ? '/' : $value;
    }

    /** @return list<string> */
    private function lines(string $key): array
    {
        $text = (string) $this->options->get($key, '');

        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $text) ?: [])));
    }
}
