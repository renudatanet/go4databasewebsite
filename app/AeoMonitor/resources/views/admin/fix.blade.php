@extends('aeo-monitor::admin.layout')
@section('screen-title', __('Fix'))
@section('screen')
@php $max = $field === 'title' ? 120 : 320; $ideal = $field === 'title' ? '30–60' : '120–160'; @endphp
<p><a href="{{ route('admin.aeo.issues', ['open' => $issue->id]) }}#issue-{{ $issue->id }}">← {{ __('Back to the problem') }}</a></p>
<h2>{{ $issue->title }}</h2>
<p class="g4a-lead">{{ $issue->details }}</p>

<div class="g4a-grid">
    <form method="post" action="{{ route('admin.aeo.fix.store', $issue) }}" class="g4a-card g4a-span-8 g4a-form">
        @csrf
        <input type="hidden" name="current" value="{{ $current }}">
        <div class="g4a-card-body">
            <p class="g4a-faint" style="margin:0 0 10px">{{ __('This changes') }}: <strong>{{ $target->label() }}</strong></p>
            <div class="form-group">
                <label>{{ __('Now') }}</label>
                <div class="g4a-answer" style="max-height:none">{{ $current !== '' ? $current : __('(empty)') }}</div>
            </div>
            <div class="form-group">
                <label for="g4a-value">{{ $field === 'title' ? __('New title') : __('New description') }}</label>
                <textarea id="g4a-value" name="value" class="form-control" rows="{{ $field === 'title' ? 2 : 4 }}" maxlength="{{ $max }}" required>{{ old('value', $current) }}</textarea>
                <p class="g4a-help"><span id="g4a-len">{{ mb_strlen(old('value', $current)) }}</span> {{ __('characters. Aim for :ideal; plain text, no HTML.', ['ideal' => $ideal]) }}</p>
            </div>
            <div class="g4a-actions">
                <button class="g4a-btn">{{ __('Save this text') }}</button>
                <a class="g4a-btn is-quiet" href="{{ route('admin.aeo.issues') }}">{{ __('Cancel') }}</a>
            </div>
        </div>
    </form>
    <div class="g4a-card g4a-span-4"><div class="g4a-card-body">
        <h3 style="font-size:15px;font-weight:700">{{ __('Why') }}</h3>
        <p>{{ $issue->why }}</p>
        <h3 style="font-size:15px;font-weight:700">{{ __('How') }}</h3>
        <p style="white-space:pre-line">{{ $issue->how }}</p>
        <p class="g4a-faint">{{ __('The old text is kept. Under "Fixes made" you can put it back while nobody has changed it since.') }}</p>
    </div></div>
</div>
@endsection
@section('screen-script')
<script>
(function () {
    var box = document.getElementById('g4a-value'), out = document.getElementById('g4a-len');
    if (box && out) { box.addEventListener('input', function () { out.textContent = box.value.length; }); }
})();
</script>
@endsection
