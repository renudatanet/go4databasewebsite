@extends('aeo-monitor::admin.layout')
@section('screen-title', __('Problems'))
@section('screen')
<h2>{{ __('Problems') }}</h2>
<p class="g4a-lead">{{ __('Open one to see what was found, why it matters for AI answers, and how to fix it. "Fix it here" appears only for page titles and descriptions, which can be changed safely from here (and undone). Everything else links to the admin screen where it is edited.') }}</p>

<nav class="g4a-tabs" aria-label="{{ __('Status') }}">
    @foreach(\App\AeoMonitor\Http\Controllers\Admin\IssuesController::STATUSES as $key => $label)
        <a href="{{ route('admin.aeo.issues', ['status' => $key]) }}" class="{{ $status === $key ? 'is-active' : '' }}">
            {{ __($label) }}@isset($counts[$key]) ({{ $counts[$key] }})@endisset
        </a>
    @endforeach
</nav>

<form method="get" class="g4a-toolbar">
    <input type="hidden" name="status" value="{{ $status }}">
    <select name="severity" aria-label="{{ __('Severity') }}" onchange="this.form.submit()">
        <option value="">{{ __('Any severity') }}</option>
        @foreach(['critical' => 'Critical', 'warning' => 'Warning', 'info' => 'Note'] as $key => $label)
            <option value="{{ $key }}" @selected($severity === $key)>{{ __($label) }}</option>
        @endforeach
    </select>
    <select name="check" aria-label="{{ __('Check') }}" onchange="this.form.submit()">
        <option value="">{{ __('Any check') }}</option>
        @foreach($checks as $key)
            <option value="{{ $key }}" @selected($check === $key)>{{ $key }}</option>
        @endforeach
    </select>
    <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Search title or page') }}" aria-label="{{ __('Search') }}">
    <button class="g4a-btn is-quiet">{{ __('Filter') }}</button>
</form>

@if($status === 'watching')
    <p class="g4a-faint">{{ __('Seen once so far. They count (and appear under Open) if the next check sees them again; most disappear by themselves.') }}</p>
@endif

@forelse($issues as $issue)
    @include('aeo-monitor::admin.partials.issue', ['issue' => $issue, 'fixable' => $fixable[$issue->id] ?? false, 'expanded' => request('open') == $issue->id])
@empty
    <div class="g4a-card"><div class="g4a-empty"><strong>{{ __('Nothing here') }}</strong>{{ $status === 'open' ? __('No open problems. Well done.') : __('No problems with this status.') }}</div></div>
@endforelse

{{ $issues->links() }}
@endsection
