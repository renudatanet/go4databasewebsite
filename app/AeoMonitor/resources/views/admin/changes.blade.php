@extends('aeo-monitor::admin.layout')
@section('screen-title', __('Changes'))
@section('screen')
<h2>{{ __('What changed on the site') }}</h2>
<p class="g4a-lead">{{ __('Each check compares what AI systems read on every page (title, description, canonical, robots, H1, structured data, share image) and robots.txt / llms.txt with the check before. A change here is not a problem by itself; it tells you what to look at when the score moves.') }}</p>
<form method="get" class="g4a-toolbar">
    <input type="search" name="path" value="{{ $path }}" placeholder="{{ __('Page, e.g. /pricing') }}" aria-label="{{ __('Page') }}">
    <button class="g4a-btn is-quiet">{{ __('Filter') }}</button>
</form>
<div class="g4a-card g4a-table-wrap">
    <table>
        <thead><tr><th>{{ __('When') }}</th><th>{{ __('Page') }}</th><th>{{ __('What') }}</th><th>{{ __('Before') }}</th><th>{{ __('After') }}</th></tr></thead>
        <tbody>
        @forelse($changes as $change)
            <tr>
                <td class="g4a-faint" style="white-space:nowrap">{{ $change->created_at?->format('j M Y H:i') }}</td>
                <td class="g4a-path">{{ $change->path }}</td>
                <td><span class="g4a-pill">{{ $change->field }}</span></td>
                <td class="g4a-text g4a-muted">{{ \Illuminate\Support\Str::limit((string) $change->old_value, 300) ?: '—' }}</td>
                <td class="g4a-text">{{ \Illuminate\Support\Str::limit((string) $change->new_value, 300) ?: '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="g4a-empty"><strong>{{ __('No changes recorded') }}</strong>{{ __('The first check records how every page looks; changes appear from the second check on.') }}</div></td></tr>
        @endforelse
        </tbody>
    </table>
</div>
{{ $changes->links() }}
@endsection
