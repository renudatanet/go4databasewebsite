<?php

namespace App\AeoMonitor\Http\Requests;

use App\AeoMonitor\Support\MonitorSettings;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

final class UpdateSettingsRequest extends FormRequest
{

    public function authorize(): bool
    {
        return true; // behind the admin login and the AEO Monitor permission
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'base_url' => ['nullable', 'url', 'regex:#^https?://#i', 'max:191'],
            'pages' => ['nullable', 'string', 'max:10000'],
            'brand' => ['nullable', 'string', 'max:80'],
            'alert_email' => ['nullable', 'email', 'max:191'],
            'verified_claims' => ['nullable', 'string', 'max:5000'],
            'forbidden_texts' => ['nullable', 'string', 'max:5000'],
            'answers_enabled' => ['nullable', 'boolean'],
            'answer_engines' => ['nullable', 'array'],
            'answer_engines.*' => ['string', 'in:' . implode(',', array_keys(MonitorSettings::ENGINES))],
            'answers_frequency_days' => ['required', 'integer', 'between:1,90'],
            'answers_budget' => ['required', 'numeric', 'between:0,1000'],
            'competitors' => ['nullable', 'string', 'max:3000'],
            'log_path' => ['nullable', 'string', 'max:255', 'regex:#^/[^\0]*log[^/\0]*$#i', 'not_regex:#(^|/)\.\.(/|$)|^/(proc|sys|dev)/#'],
            'ga4_property' => ['nullable', 'string', 'max:40', 'regex:/^(properties\/)?\d+$/'],
            'gsc_site' => ['nullable', 'string', 'max:191', 'regex:#^(https?://\S+/|sc-domain:\S+)$#'],
            'google_credentials' => ['nullable', 'string', 'max:20000'],
            'clear' => ['nullable', 'array'],
            'clear.*' => ['string', 'in:' . implode(',', MonitorSettings::SECRETS)],
        ];
        foreach (array_keys(MonitorSettings::FACT_FIELDS) as $field) {
            $rules['fact_' . $field] = ['nullable', 'string', 'max:191'];
        }
        foreach (array_merge(array_keys(MonitorSettings::ENGINES), ['judge']) as $engine) {
            $rules['model_' . $engine] = ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._\/:-]+$/'];
        }
        foreach (array_keys(MonitorSettings::ENGINES) as $engine) {
            $rules[$engine . '_key'] = ['nullable', 'string', 'max:500', 'regex:/^\S+$/'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'gsc_site.regex' => __('Use the property exactly as Search Console shows it: https://www.example.com/ (with the slash) or sc-domain:example.com.'),
            'ga4_property.regex' => __('The GA4 property ID is a number, e.g. 123456789 (Admin > Property details).'),
            'log_path.regex' => __('Give the full path of the access log on the server, starting with / (the file name contains "log", e.g. access.log*).'),
            'log_path.not_regex' => __('That path cannot be used for the access log.'),
        ];
    }

    /** On an error the form comes back filled in, but pasted keys are never put into the session. */
    protected function failedValidation(ValidatorContract $validator)
    {
        throw new HttpResponseException(redirect($this->getRedirectUrl())
            ->withInput(Arr::except($this->input(), MonitorSettings::SECRETS))
            ->withErrors($validator));
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $host = strtolower((string) parse_url((string) $this->input('base_url', ''), PHP_URL_HOST));
            if ($host !== '' && (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal'))) {
                $validator->errors()->add('base_url', __('Use the site\'s public address (a domain name), not an IP address or an internal host.'));
            }
            $json = trim((string) $this->input('google_credentials', ''));
            if ($json !== '') {
                $key = json_decode($json, true);
                if (!is_array($key) || ($key['type'] ?? '') !== 'service_account' || empty($key['client_email']) || empty($key['private_key'])) {
                    $validator->errors()->add('google_credentials', __('Paste the whole JSON key file of a Google service account.'));
                }
            }
        });
    }

    /** @return array<string, string|null> plain settings (not secrets), keys without the aeo_ prefix */
    public function settings(): array
    {
        $values = [
            'base_url' => rtrim(trim((string) $this->input('base_url', '')), '/'),
            'pages' => self::lines($this->input('pages')),
            'brand' => trim((string) $this->input('brand', '')),
            'alert_email' => trim((string) $this->input('alert_email', '')),
            'verified_claims' => self::lines($this->input('verified_claims')),
            'forbidden_texts' => self::lines($this->input('forbidden_texts')),
            'answers_enabled' => $this->boolean('answers_enabled') ? '1' : '0',
            'answer_engines' => implode(',', array_values(array_intersect(array_keys(MonitorSettings::ENGINES), (array) $this->input('answer_engines', [])))),
            'answers_frequency_days' => (string) (int) $this->input('answers_frequency_days'),
            'answers_budget' => (string) round((float) $this->input('answers_budget'), 2),
            'competitors' => self::lines($this->input('competitors')),
            'log_path' => trim((string) $this->input('log_path', '')),
            'ga4_property' => preg_replace('/\D/', '', (string) $this->input('ga4_property', '')),
            'gsc_site' => trim((string) $this->input('gsc_site', '')),
        ];
        foreach (array_keys(MonitorSettings::FACT_FIELDS) as $field) {
            $values['fact_' . $field] = trim((string) $this->input('fact_' . $field, ''));
        }
        foreach (array_merge(array_keys(MonitorSettings::ENGINES), ['judge']) as $engine) {
            $values['model_' . $engine] = trim((string) $this->input('model_' . $engine, ''));
        }

        return $values;
    }

    /** @return array<string, string> secrets typed in this time; a blank box keeps the stored one */
    public function newSecrets(): array
    {
        $secrets = [];
        foreach (MonitorSettings::SECRETS as $name) {
            $value = trim((string) $this->input($name, ''));
            if ($value !== '') {
                $secrets[$name] = $value;
            }
        }

        return $secrets;
    }

    /** @return list<string> */
    public function secretsToClear(): array
    {
        return array_values(array_intersect(MonitorSettings::SECRETS, (array) $this->input('clear', [])));
    }

    private static function lines(mixed $text): string
    {
        $lines = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $text) ?: []), fn ($l) => $l !== '');

        return implode("\n", array_unique($lines));
    }
}
