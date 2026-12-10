@extends('aeo-monitor::admin.layout')
@section('screen-title', __('Overview'))
@section('screen')
@php
    $dialColor = $score >= 85 ? '#3d7a1e' : ($score >= 60 ? '#d5a33a' : '#b3412d');
    $latestRates = $answers['run'] ? collect($answers['trend'])->last()['rates'] ?? [] : [];
    $mentionRate = $latestRates ? round(array_sum($latestRates) / count($latestRates) * 100) : null;
@endphp
<div class="g4a-actions" style="justify-content:space-between;margin-bottom:14px">
    <div>
        <h2>{{ __('AI search health') }}</h2>
        <p class="g4a-lead" style="margin:0">
            {{ __('Checks every page that matters for AI answers (ChatGPT, Perplexity, Gemini, Claude, Google AI) and tells you what to fix, why, and how.') }}
        </p>
    </div>
    <form method="post" action="{{ route('admin.aeo.run') }}">
        @csrf
        <button class="g4a-btn" @if($running) disabled @endif>{{ $running ? __('Checking…') : __('Check the site now') }}</button>
    </form>
</div>

@if(!$last)
    <div class="g4a-card"><div class="g4a-empty">
        <strong>{{ __('No check has run yet') }}</strong>
        {{ __('Press "Check the site now". After that it runs by itself every morning.') }}
        @if($lastAny && $lastAny->status === 'failed')
            <p class="g4a-faint" style="margin-top:8px">{{ __('The last attempt failed:') }} {{ $lastAny->error }}</p>
        @endif
    </div></div>
@else
<div class="g4a-kpis">
    <div class="g4a-kpi">
        <div class="g4a-kpi-label">{{ __('Score') }}</div>
        <div class="g4a-score">
            <div class="g4a-dial" style="--v:{{ $score }};--dial:{{ $dialColor }}" role="img" aria-label="{{ __('Score :s out of 100', ['s' => $score]) }}"><span>{{ $score }}</span></div>
            <div style="flex:1;min-width:0">
                <div class="g4a-kpi-foot">{{ __('out of 100') }}</div>
                @include('aeo-monitor::admin.partials.spark', ['values' => $runs->pluck('score')->all(), 'max' => 100, 'label' => __('Score over the last runs'), 'color' => $dialColor])
            </div>
        </div>
    </div>
    <div class="g4a-kpi {{ $open['critical'] ? 'is-crit' : 'is-good' }}">
        <div class="g4a-kpi-label">{{ __('Critical problems') }}</div>
        <div class="g4a-kpi-value">{{ $open['critical'] }}</div>
        <div class="g4a-kpi-foot">{{ $open['warning'] }} {{ __('warnings') }} · {{ $open['info'] }} {{ __('notes') }}</div>
    </div>
    <div class="g4a-kpi">
        <div class="g4a-kpi-label">{{ __('Since the last check') }}</div>
        <div class="g4a-kpi-value">{{ $last->new_issues }} <small class="g4a-faint">{{ __('new') }}</small> · {{ $last->resolved_issues }} <small class="g4a-faint">{{ __('fixed') }}</small></div>
        <div class="g4a-kpi-foot">{{ $last->changes }} {{ __('page changes') }} · {{ $last->pages_checked }} {{ __('pages read') }}</div>
    </div>
    <div class="g4a-kpi">
        <div class="g4a-kpi-label">{{ __('AI assistants mention us') }}</div>
        <div class="g4a-kpi-value">{{ $mentionRate === null ? '—' : $mentionRate . '%' }}</div>
        <div class="g4a-kpi-foot">
            @if($answers['run']) {{ __('of answers on') }} {{ $answers['run']->started_at->format('j M') }} @else <a href="{{ route('admin.aeo.settings') }}#answers">{{ __('Set up AI answers') }}</a> @endif
        </div>
    </div>
</div>
<p class="g4a-faint" style="margin:-6px 0 16px">
    {{ __('Last checked') }} {{ $last->finished_at?->diffForHumans() }} ({{ $last->trigger }}).
    {{ __('Warnings and notes count once seen in two checks in a row, so one slow page does not raise an alarm.') }}
</p>

<div class="g4a-grid">
    <div class="g4a-card g4a-span-8">
        <div class="g4a-card-head"><h3>{{ __('Fix these first') }}</h3><a href="{{ route('admin.aeo.issues') }}">{{ __('All problems') }} →</a></div>
        <div class="g4a-card-body">
            @forelse($newest as $issue)
                @include('aeo-monitor::admin.partials.issue', ['issue' => $issue, 'fixable' => $fixable[$issue->id] ?? false])
            @empty
                <div class="g4a-empty"><strong>{{ __('Nothing to fix') }}</strong>{{ __('Every check passed.') }}</div>
            @endforelse
        </div>
    </div>
    <div class="g4a-span-4" style="display:flex;flex-direction:column;gap:16px">
        <div class="g4a-card">
            <div class="g4a-card-head"><h3>{{ __('Changed on the site') }}</h3><a href="{{ route('admin.aeo.changes') }}">{{ __('All') }} →</a></div>
            <div class="g4a-card-body">
                @forelse($changes as $change)
                    <div style="margin-bottom:8px">
                        <span class="g4a-mono">{{ $change->path }}</span> <span class="g4a-pill">{{ $change->field }}</span>
                    </div>
                @empty
                    <p class="g4a-muted" style="margin:0">{{ __('No changes since the check before.') }}</p>
                @endforelse
            </div>
        </div>
        <div class="g4a-card">
            <div class="g4a-card-head"><h3>{{ __('Is AI finding us') }}</h3><a href="{{ route('admin.aeo.signals') }}">{{ __('Signals') }} →</a></div>
            <div class="g4a-card-body">
                @foreach($signals['tiles'] as $tile)
                    <div style="display:flex;justify-content:space-between;gap:8px;margin-bottom:6px">
                        <span>{{ $tile['label'] }}</span>
                        <strong class="num">@if($tile['empty'])<span class="g4a-faint">{{ __('not set up') }}</span>@else{{ number_format($tile['week']) }}@if($tile['drop']) <span class="g4a-sev is-warning">{{ __('down') }}</span>@endif @endif</strong>
                    </div>
                @endforeach
                <p class="g4a-faint" style="margin:6px 0 0">{{ __('Last 7 days.') }}</p>
            </div>
        </div>
        @if($answers['alerts'])
        <div class="g4a-card">
            <div class="g4a-card-head"><h3>{{ __('AI answers: what moved') }}</h3><a href="{{ route('admin.aeo.answers') }}">{{ __('Answers') }} →</a></div>
            <div class="g4a-card-body">
                @foreach(array_slice($answers['alerts'], 0, 5) as $alert)
                    <div class="g4a-alert is-{{ $alert['level'] }}">{{ $alert['text'] }}</div>
                @endforeach
            </div>
        </div>
        @endif
    </div>
</div>
@endif
@endsection
