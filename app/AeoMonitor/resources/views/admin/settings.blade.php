@extends('aeo-monitor::admin.layout')
@section('screen-title', __('Settings'))
@section('screen')
@php $s = $settings; $engines = \App\AeoMonitor\Support\MonitorSettings::ENGINES; $selected = $s->selectedEngines(); @endphp
<h2>{{ __('Settings') }}</h2>
<p class="g4a-lead">{{ __('API keys are stored encrypted and never shown again. Leave a key box empty to keep the saved key.') }}</p>

<form method="post" action="{{ route('admin.aeo.settings.update') }}" class="g4a-form" autocomplete="off">
    @csrf

    <fieldset>
        <legend>{{ __('What to check') }}</legend>
        <div class="form-row">
            <div class="col-md-6 form-group">
                <label for="base_url">{{ __('Site address') }}</label>
                <input id="base_url" name="base_url" class="form-control" value="{{ old('base_url', $s->get('base_url')) }}" placeholder="{{ config('app.url') }}">
                <p class="g4a-help">{{ __('Empty = this site (:u). The live site is checked as visitors and AI crawlers see it.', ['u' => config('app.url')]) }}</p>
            </div>
            <div class="col-md-3 form-group">
                <label for="brand">{{ __('Brand name') }}</label>
                <input id="brand" name="brand" class="form-control" value="{{ old('brand', $s->get('brand')) }}" placeholder="Go4Database">
            </div>
            <div class="col-md-3 form-group">
                <label for="alert_email">{{ __('Email new critical problems to') }}</label>
                <input id="alert_email" type="email" name="alert_email" class="form-control" value="{{ old('alert_email', $s->get('alert_email')) }}">
                <p class="g4a-help">{{ __('Empty = no emails.') }}</p>
            </div>
        </div>
        <div class="form-group">
            <label for="pages">{{ __('Pages checked every run') }}</label>
            <textarea id="pages" name="pages" class="form-control" rows="7">{{ old('pages', $s->pagesText()) }}</textarea>
            <p class="g4a-help">{{ __('One per line. The newest blog post and one list page are added from the sitemaps each run, and every sitemap and llms.txt link is checked.') }}</p>
        </div>
    </fieldset>

    <fieldset>
        <legend>{{ __('Company facts (confirmed)') }}</legend>
        <p class="g4a-help" style="margin-bottom:12px">{{ __('Fill in only facts you have confirmed. The monitor then flags any page or AI answer that says something different. Empty fields are not checked.') }}</p>
        <div class="form-row">
            @foreach(\App\AeoMonitor\Support\MonitorSettings::FACT_FIELDS as $field => $label)
                <div class="col-md-3 form-group">
                    <label for="fact_{{ $field }}">{{ __($label) }}</label>
                    <input id="fact_{{ $field }}" name="fact_{{ $field }}" class="form-control" value="{{ old('fact_' . $field, $s->get('fact_' . $field)) }}">
                </div>
            @endforeach
        </div>
        <div class="form-row">
            <div class="col-md-6 form-group">
                <label for="verified_claims">{{ __('Claims we can prove') }}</label>
                <textarea id="verified_claims" name="verified_claims" class="form-control" rows="4" placeholder="ISO 27001">{{ old('verified_claims', implode("\n", $s->verifiedClaims())) }}</textarea>
                <p class="g4a-help">{{ __('One per line, e.g. "ISO 27001", "SOC 2". Claims on the site not listed here are flagged, because AI repeats them and an unprovable one hurts trust.') }}</p>
            </div>
            <div class="col-md-6 form-group">
                <label for="forbidden_texts">{{ __('Old or wrong facts that must not appear') }}</label>
                <textarea id="forbidden_texts" name="forbidden_texts" class="form-control" rows="4">{{ old('forbidden_texts', implode("\n", $s->forbiddenTexts())) }}</textarea>
                <p class="g4a-help">{{ __('One per line, e.g. an old phone number or address.') }}</p>
            </div>
        </div>
    </fieldset>

    <fieldset id="answers">
        <legend>{{ __('AI answers') }}</legend>
        <div class="form-group">
            <label><input type="checkbox" name="answers_enabled" value="1" @checked(old('answers_enabled', $s->answersEnabled()))> {{ __('Ask the AI assistants the tracked questions') }}</label>
            <p class="g4a-help">{{ __('Off by default. Only the questions are sent, never customer data. Each assistant needs its own API key, from that company\'s developer site.') }}</p>
        </div>
        @foreach($engines as $engine => $label)
            <div class="form-group">
                <label style="display:flex;gap:8px;align-items:center">
                    <input type="checkbox" name="answer_engines[]" value="{{ $engine }}" @checked(in_array($engine, old('answer_engines', $selected), true))> {{ $label }}
                </label>
                <div class="g4a-key">
                    <input type="password" name="{{ $engine }}_key" class="form-control" placeholder="{{ $s->hasSecret($engine . '_key') ? __('Saved — type to replace') : __('API key') }}" autocomplete="new-password" aria-label="{{ $label }} {{ __('API key') }}">
                    @if($s->hasSecret($engine . '_key'))
                        <span class="g4a-sev is-good">{{ __('key saved') }}</span>
                        <label class="g4a-faint" style="font-weight:400"><input type="checkbox" name="clear[]" value="{{ $engine }}_key"> {{ __('remove key') }}</label>
                    @endif
                    <input name="model_{{ $engine }}" class="form-control" style="max-width:220px" value="{{ old('model_' . $engine, $s->get('model_' . $engine)) }}" placeholder="{{ $defaultModels[$engine] }}" aria-label="{{ $label }} {{ __('model') }}">
                </div>
            </div>
        @endforeach
        <div class="form-row">
            <div class="col-md-3 form-group">
                <label for="answers_frequency_days">{{ __('Ask every (days)') }}</label>
                <input id="answers_frequency_days" type="number" min="1" max="90" name="answers_frequency_days" class="form-control" value="{{ old('answers_frequency_days', $s->answersFrequencyDays()) }}">
            </div>
            <div class="col-md-3 form-group">
                <label for="answers_budget">{{ __('Monthly budget (USD)') }}</label>
                <input id="answers_budget" type="number" min="0" max="1000" step="0.01" name="answers_budget" class="form-control" value="{{ old('answers_budget', $s->monthlyBudget()) }}">
                <p class="g4a-help">{{ __('A round stops before it would go over.') }}@if($estimate > 0) {{ __('One round now ≈ $:e.', ['e' => number_format($estimate, 2)]) }}@endif</p>
            </div>
            <div class="col-md-3 form-group">
                <label for="model_judge">{{ __('Judge model (Claude)') }}</label>
                <input id="model_judge" name="model_judge" class="form-control" value="{{ old('model_judge', $s->get('model_judge')) }}" placeholder="{{ $defaultModels['judge'] }}">
                <p class="g4a-help">{{ __('With an Anthropic key, Claude checks each answer\'s facts against the confirmed facts above. Without it, only mentions and links are counted.') }}</p>
            </div>
            <div class="col-md-3 form-group">
                <label for="competitors">{{ __('Competitors') }}</label>
                <textarea id="competitors" name="competitors" class="form-control" rows="4">{{ old('competitors', implode("\n", $s->competitors())) }}</textarea>
            </div>
        </div>
    </fieldset>

    <fieldset id="signals">
        <legend>{{ __('Signals') }}</legend>
        <div class="form-group">
            <label for="log_path">{{ __('Server access log') }}</label>
            <input id="log_path" name="log_path" class="form-control" value="{{ old('log_path', $s->get('log_path')) }}" placeholder="{{ $logHint }}">
            <p class="g4a-help">{{ __('Full path; * is allowed (e.g. access.log*). Only the date and user agent of each line are read, to count AI crawlers. The site user must be able to read it.') }}</p>
        </div>
        <div class="form-row">
            <div class="col-md-4 form-group">
                <label for="ga4_property">{{ __('GA4 property ID') }}</label>
                <input id="ga4_property" name="ga4_property" class="form-control" value="{{ old('ga4_property', $s->get('ga4_property')) }}" placeholder="123456789">
            </div>
            <div class="col-md-4 form-group">
                <label for="gsc_site">{{ __('Search Console property') }}</label>
                <input id="gsc_site" name="gsc_site" class="form-control" value="{{ old('gsc_site', $s->get('gsc_site')) }}" placeholder="https://www.go4database.com/">
            </div>
        </div>
        <div class="form-group">
            <label for="google_credentials">{{ __('Google service account key (JSON)') }}</label>
            <textarea id="google_credentials" name="google_credentials" class="form-control" rows="3" placeholder="{{ $s->hasSecret('google_credentials') ? __('Saved — paste a new key to replace it') : '{"type": "service_account", ...}' }}"></textarea>
            @if($s->hasSecret('google_credentials'))
                <label class="g4a-faint" style="font-weight:400"><input type="checkbox" name="clear[]" value="google_credentials"> {{ __('remove the saved key') }}</label>
            @endif
            <p class="g4a-help">{{ __('Create a service account in Google Cloud, download its JSON key, then add its email as a Viewer in GA4 (Property access) and as a Restricted user in Search Console. Read-only access only.') }}</p>
        </div>
    </fieldset>

    <button class="g4a-btn">{{ __('Save settings') }}</button>
</form>
@endsection
