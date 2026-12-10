@extends('aeo-monitor::admin.layout')
@section('screen-title', __('Fixes made'))
@section('screen')
<h2>{{ __('Fixes made from here') }}</h2>
<p class="g4a-lead">{{ __('Every text changed through "Fix it here", with the text it replaced. Undo puts the old text back, as long as nobody has changed it since.') }}</p>
<div class="g4a-card g4a-table-wrap">
    <table>
        <thead><tr><th>{{ __('When') }}</th><th>{{ __('What') }}</th><th>{{ __('Before') }}</th><th>{{ __('After') }}</th><th></th></tr></thead>
        <tbody>
        @forelse($fixes as $fix)
            <tr>
                <td class="g4a-faint" style="white-space:nowrap">{{ $fix->applied_at?->format('j M Y H:i') }}</td>
                <td class="g4a-text">{{ $fix->label }}</td>
                <td class="g4a-text g4a-muted">{{ $fix->old_value !== null && $fix->old_value !== '' ? $fix->old_value : __('(empty)') }}</td>
                <td class="g4a-text">{{ $fix->new_value }}</td>
                <td style="white-space:nowrap">
                    @if($fix->isUndone())
                        <span class="g4a-pill">{{ __('Undone') }} {{ $fix->undone_at->format('j M') }}</span>
                    @else
                        <form method="post" action="{{ route('admin.aeo.fixes.undo', $fix) }}" onsubmit="return confirm('{{ __('Put the old text back?') }}')">
                            @csrf
                            <button class="g4a-btn is-small is-quiet">{{ __('Undo') }}</button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="g4a-empty"><strong>{{ __('No fixes yet') }}</strong>{{ __('Fixes made from the Problems screen show up here.') }}</div></td></tr>
        @endforelse
        </tbody>
    </table>
</div>
{{ $fixes->links() }}
@endsection
