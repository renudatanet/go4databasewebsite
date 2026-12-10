@extends('aeo-monitor::admin.layout')
@section('screen-title', __('Answer'))
@section('screen')
@php
    $brand = app(\App\AeoMonitor\Support\MonitorSettings::class)->brand();
    $text = e((string) $answer->answer);
    $text = preg_replace('/(' . preg_quote(e($brand), '/') . ')/iu', '<mark class="g4a-hit">$1</mark>', $text);
@endphp
<p><a href="{{ route('admin.aeo.answers') }}">← {{ __('All answers') }}</a></p>
<h2>{{ $answer->question->question ?? __('(deleted question)') }}</h2>
<p class="g4a-lead">
    {{ \App\AeoMonitor\Support\MonitorSettings::ENGINES[$answer->engine] ?? $answer->engine }} · <span class="g4a-mono">{{ $answer->model }}</span> · {{ $answer->created_at?->format('j M Y H:i') }}
    @if($answer->judged_by) · {{ __('judged by') }} {{ $answer->judged_by }}@endif
</p>
@if($answer->error)
    <div class="alert alert-warning">{{ $answer->error }}</div>
@else
<div class="g4a-kpis">
    <div class="g4a-kpi {{ $answer->mentioned ? 'is-good' : 'is-crit' }}"><div class="g4a-kpi-label">{{ __('Mentions us') }}</div><div class="g4a-kpi-value">{{ $answer->mentioned ? __('Yes') : __('No') }}</div></div>
    <div class="g4a-kpi {{ $answer->linked ? 'is-good' : '' }}"><div class="g4a-kpi-label">{{ __('Links to us') }}</div><div class="g4a-kpi-value">{{ $answer->linked ? __('Yes') : __('No') }}</div></div>
    <div class="g4a-kpi {{ $answer->facts === 'yes' ? 'is-good' : ($answer->facts === 'no' ? 'is-crit' : ($answer->facts === 'partly' ? 'is-warn' : '')) }}"><div class="g4a-kpi-label">{{ __('Facts about us') }}</div><div class="g4a-kpi-value" style="font-size:20px">{{ ['yes' => 'Right', 'partly' => 'Partly wrong', 'no' => 'Wrong', 'na' => 'Not about us', 'unchecked' => 'Not checked'][$answer->facts] ?? $answer->facts }}</div></div>
    <div class="g4a-kpi"><div class="g4a-kpi-label">{{ __('Our place') }}</div><div class="g4a-kpi-value">{{ $answer->position ? '#' . $answer->position : '—' }}</div><div class="g4a-kpi-foot">{{ implode(', ', (array) $answer->competitors) ?: __('no competitors named') }}</div></div>
</div>
@if($answer->wrong_facts)
    <div class="g4a-alert is-warning"><div><strong>{{ __('What it got wrong:') }}</strong> {{ $answer->wrong_facts }}</div></div>
@endif
<div class="g4a-grid">
    <div class="g4a-card g4a-span-8"><div class="g4a-card-head"><h3>{{ __('The answer') }}</h3></div><div class="g4a-card-body"><div class="g4a-answer">{!! $text !!}</div></div></div>
    <div class="g4a-card g4a-span-4"><div class="g4a-card-head"><h3>{{ __('Sources it cited') }}</h3></div><div class="g4a-card-body">
        @forelse((array) $answer->citations as $c)
            @php $url = is_array($c) ? ($c['url'] ?? '') : (string) $c; $title = is_array($c) ? ($c['title'] ?? $url) : $url; @endphp
            <div style="margin-bottom:8px;overflow-wrap:anywhere">
                @if(preg_match('#^https?://#i', $url))<a href="{{ $url }}" target="_blank" rel="noopener nofollow">{{ $title ?: $url }}</a>@else{{ $title }}@endif
            </div>
        @empty
            <p class="g4a-muted" style="margin:0">{{ __('No sources listed.') }}</p>
        @endforelse
    </div></div>
</div>
@endif
@endsection
