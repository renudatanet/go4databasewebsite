@extends('aeo-monitor::admin.layout')
@section('screen-title', __('AI answers'))
@section('screen')
@php $names = \App\AeoMonitor\Support\MonitorSettings::ENGINES; @endphp
<div class="g4a-actions" style="justify-content:space-between;margin-bottom:14px">
    <div>
        <h2>{{ __('What AI assistants say') }}</h2>
        <p class="g4a-lead" style="margin:0">{{ __('The tracked questions are asked to each assistant (with web search on). For each answer: do they mention us, link to us, get our facts right, and who they name before us.') }}</p>
    </div>
    <div class="g4a-actions">
        <a class="g4a-btn is-quiet" href="{{ route('admin.aeo.questions') }}">{{ __('Edit questions') }}</a>
        @if($run)<a class="g4a-btn is-quiet" href="{{ route('admin.aeo.answers.export') }}">{{ __('Export CSV') }}</a>@endif
        <form method="post" action="{{ route('admin.aeo.answers.run') }}" onsubmit="return confirm('{{ __('Ask all questions now? Estimated cost about $:c.', ['c' => number_format($estimate, 2)]) }}')">
            @csrf
            <button class="g4a-btn" @if(!$enabled || !$activeEngines || $runningRun) disabled @endif>{{ $runningRun ? __('Asking…') : __('Ask now') }}</button>
        </form>
    </div>
</div>

@if(!$enabled || !$activeEngines)
    <div class="g4a-card" style="margin-bottom:16px"><div class="g4a-empty">
        <strong>{{ __('AI answers are not set up yet') }}</strong>
        {{ __('Add at least one API key (OpenAI, Perplexity, Google Gemini or Anthropic) and switch AI answers on in Settings. Nothing is sent anywhere until you do. Only the questions are sent, never customer data.') }}
        <p style="margin-top:10px"><a class="g4a-btn" href="{{ route('admin.aeo.settings') }}#answers">{{ __('Open Settings') }}</a></p>
    </div></div>
@endif

<div class="g4a-kpis">
    <div class="g4a-kpi"><div class="g4a-kpi-label">{{ __('Last round') }}</div><div class="g4a-kpi-value" style="font-size:20px">{{ $run ? $run->started_at->format('j M Y') : '—' }}</div><div class="g4a-kpi-foot">@if($run){{ $run->answers }} {{ __('answers') }}@if($run->status === 'stopped') · {{ __('stopped at budget') }}@endif @else {{ __('none yet') }} @endif</div></div>
    <div class="g4a-kpi"><div class="g4a-kpi-label">{{ __('Mention us') }}</div><div class="g4a-kpi-value">{{ $run && $run->answers ? round($run->mentioned / $run->answers * 100) . '%' : '—' }}</div><div class="g4a-kpi-foot">{{ __('of answers') }}</div></div>
    <div class="g4a-kpi"><div class="g4a-kpi-label">{{ __('Link to us') }}</div><div class="g4a-kpi-value">{{ $run && $run->answers ? round($run->linked / $run->answers * 100) . '%' : '—' }}</div><div class="g4a-kpi-foot">{{ __('cite go4database.com') }}</div></div>
    <div class="g4a-kpi"><div class="g4a-kpi-label">{{ __('Spent this month') }}</div><div class="g4a-kpi-value">${{ number_format($spent, 2) }}</div><div class="g4a-kpi-foot">{{ __('of $:b budget', ['b' => number_format($budget, 2)]) }}@if($estimate > 0) · {{ __('a round ≈ $:e', ['e' => number_format($estimate, 2)]) }}@endif</div></div>
</div>

@if($alerts)
<div class="g4a-card" style="margin-bottom:16px">
    <div class="g4a-card-head"><h3>{{ __('Since the round before') }}</h3></div>
    <div class="g4a-card-body">
        @foreach(array_slice($alerts, 0, 6) as $alert)<div class="g4a-alert is-{{ $alert['level'] }}">{{ $alert['text'] }}</div>@endforeach
        @if(count($alerts) > 6)
            <details><summary class="g4a-faint" style="cursor:pointer;margin-top:6px">{{ __(':n more', ['n' => count($alerts) - 6]) }}</summary>
                @foreach(array_slice($alerts, 6) as $alert)<div class="g4a-alert is-{{ $alert['level'] }}">{{ $alert['text'] }}</div>@endforeach
            </details>
        @endif
    </div>
</div>
@endif

@if($run)
<div class="g4a-card g4a-table-wrap" style="margin-bottom:16px">
    <table class="g4a-grid-answers">
        <thead><tr><th>{{ __('Question') }}</th>@foreach($engines as $engine)<th style="text-align:center">{{ $names[$engine] ?? $engine }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach($questions as $question)
            @continue(!isset($grid[$question->id]))
            <tr>
                <td class="g4a-text">{{ $question->question }} @if($question->topic)<span class="g4a-pill">{{ $question->topic }}</span>@endif</td>
                @foreach($engines as $engine)
                    @php $a = $grid[$question->id][$engine] ?? null; @endphp
                    <td>
                        @if(!$a)
                            <span class="g4a-faint">—</span>
                        @elseif($a->error)
                            <a href="{{ route('admin.aeo.answers.show', $a) }}" class="g4a-sev is-info" title="{{ $a->error }}">{{ __('error') }}</a>
                        @else
                            <a href="{{ route('admin.aeo.answers.show', $a) }}" class="g4a-cell" title="{{ __('Mentioned: :m · Linked: :l · Facts: :f', ['m' => $a->mentioned ? 'yes' : 'no', 'l' => $a->linked ? 'yes' : 'no', 'f' => $a->facts]) }}">
                                <span class="g4a-dot {{ $a->mentioned ? 'is-on' : '' }}"></span>
                                <span class="g4a-dot {{ $a->linked ? 'is-on' : '' }}"></span>
                                <span class="g4a-dot {{ $a->facts === 'yes' ? 'is-on' : ($a->facts === 'no' ? 'is-bad' : ($a->facts === 'partly' ? 'is-mid' : '')) }}"></span>
                                @if($a->position)<small class="g4a-faint">#{{ $a->position }}</small>@endif
                            </a>
                        @endif
                    </td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<p class="g4a-faint">{{ __('Dots: mentioned · linked · facts right (green yes, amber partly, red wrong, grey not checked). #n = where we came among the companies named. Click a cell to read the answer.') }}</p>

@if(count($trend) > 1)
<div class="g4a-card">
    <div class="g4a-card-head"><h3>{{ __('Mention rate by assistant') }}</h3></div>
    <div class="g4a-card-body g4a-table-wrap">
        <table>
            <thead><tr><th>{{ __('Assistant') }}</th><th style="width:50%">{{ __('Trend') }}</th><th class="n">{{ __('Latest') }}</th></tr></thead>
            <tbody>
            @foreach($engines as $engine)
                @php $series = array_map(fn ($t) => isset($t['rates'][$engine]) ? $t['rates'][$engine] * 100 : null, $trend); @endphp
                <tr><td>{{ $names[$engine] ?? $engine }}</td><td>@include('aeo-monitor::admin.partials.spark', ['values' => $series, 'max' => 100])</td><td class="n">{{ end($series) === null ? '—' : round(end($series)) . '%' }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endif
@endsection
