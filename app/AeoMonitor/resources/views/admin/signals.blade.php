@extends('aeo-monitor::admin.layout')
@section('screen-title', __('Signals'))
@section('screen')
<div class="g4a-actions" style="justify-content:space-between;margin-bottom:14px">
    <div>
        <h2>{{ __('Is AI finding us') }}</h2>
        <p class="g4a-lead" style="margin:0">{{ __('Visits from AI crawlers (from the server log), visits people make from AI assistants (GA4), and Google search clicks (Search Console). Collected every morning; each source is optional.') }}</p>
    </div>
    <form method="post" action="{{ route('admin.aeo.signals.collect') }}">@csrf<button class="g4a-btn is-quiet" @if(!array_filter($configured)) disabled @endif>{{ __('Collect now') }}</button></form>
</div>

<div class="g4a-kpis">
    @foreach($tiles as $tile)
        <div class="g4a-kpi {{ $tile['drop'] ? 'is-warn' : '' }}" title="{{ $tile['help'] }}">
            <div class="g4a-kpi-label">{{ $tile['label'] }}</div>
            @if($tile['empty'])
                <div class="g4a-kpi-value g4a-faint" style="font-size:18px">{{ __('No data yet') }}</div>
                <div class="g4a-kpi-foot">{{ $tile['help'] }}</div>
            @else
                <div class="g4a-kpi-value">{{ number_format($tile['week']) }}</div>
                <div class="g4a-kpi-foot">
                    {{ __('last 7 days · week before :p', ['p' => number_format($tile['previous'])]) }}
                    @if($tile['drop']) · <strong style="color:var(--warn)">{{ __('down more than :r%', ['r' => (int) (config('aeo-monitor.signals.drop_warning_ratio') * 100)]) }}</strong>@endif
                </div>
                @include('aeo-monitor::admin.partials.spark', ['values' => $tile['weeks'], 'label' => __('Last 8 weeks')])
            @endif
        </div>
    @endforeach
</div>

<div class="g4a-grid">
    <div class="g4a-span-8">
        @forelse($rows as $title => $list)
            <div class="g4a-card g4a-table-wrap" style="margin-bottom:16px">
                <div class="g4a-card-head"><h3>{{ $title }}</h3></div>
                <div class="g4a-card-body">
                <table>
                    <thead><tr><th>{{ __('Name') }}</th><th class="n">{{ __('Last 7 days') }}</th><th class="n">{{ __('Week before') }}</th></tr></thead>
                    <tbody>
                    @foreach($list as $row)
                        <tr><td>{{ $row['name'] }}</td><td class="n">{{ number_format($row['week']) }}</td><td class="n g4a-muted">{{ number_format($row['previous']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            </div>
        @empty
            <div class="g4a-card"><div class="g4a-empty"><strong>{{ __('No signals yet') }}</strong>{{ __('Set up at least one source in Settings > Signals, then press "Collect now".') }}</div></div>
        @endforelse
    </div>
    <div class="g4a-card g4a-span-4" style="align-self:start">
        <div class="g4a-card-head"><h3>{{ __('Sources') }}</h3><a href="{{ route('admin.aeo.settings') }}#signals">{{ __('Settings') }} →</a></div>
        <div class="g4a-card-body">
            @foreach(['crawler' => 'Server access log', 'ga4' => 'Google Analytics 4', 'gsc' => 'Search Console'] as $key => $label)
                <div style="margin-bottom:10px">
                    <strong>{{ $label }}</strong>
                    @if(!$configured[$key])
                        <span class="g4a-pill">{{ __('not set up') }}</span>
                    @elseif(isset($status[$key]))
                        <span class="g4a-sev {{ $status[$key]['ok'] ? 'is-good' : 'is-critical' }}">{{ $status[$key]['ok'] ? __('working') : __('failing') }}</span>
                        <div class="g4a-faint">{{ $status[$key]['message'] }} ({{ $status[$key]['at'] }})</div>
                    @else
                        <span class="g4a-pill">{{ __('not collected yet') }}</span>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
