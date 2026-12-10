{{-- One problem: closed it reads as a line; open it says what, why, how, where. --}}
@php
    $confirm = (int) config('aeo-monitor.confirm_after_runs');
    $adminUrl = null;
    if ($issue->admin_route && \Illuminate\Support\Facades\Route::has($issue->admin_route)) {
        try { $adminUrl = route($issue->admin_route, $issue->admin_params ?? []); } catch (\Throwable $e) { $adminUrl = null; }
    }
    $pageUrl = $issue->page ? rtrim(app(\App\AeoMonitor\Support\MonitorSettings::class)->baseUrl(), '/') . $issue->page : null;
@endphp
<details class="g4a-issue" id="issue-{{ $issue->id }}" @if($expanded ?? false) open @endif>
    <summary>
        <span class="g4a-sev is-{{ $issue->severity }}">{{ $issue->severityEnum()->label() }}</span>
        <span class="g4a-issue-title">{{ $issue->title }}</span>
        <span class="g4a-issue-page" title="{{ $issue->page ?? 'Whole site' }}">{{ $issue->page ?? 'whole site' }}</span>
    </summary>
    <div class="g4a-issue-body">
        <section><h4>What we found</h4><p>{{ $issue->details }}</p></section>
        <section><h4>Why it matters</h4><p>{{ $issue->why }}</p></section>
        <section><h4>How to fix it</h4><p>{{ $issue->how }}</p></section>
        <div class="g4a-issue-foot">
            <div class="g4a-actions">
                @if($fixable ?? false)
                    <a class="g4a-btn is-small" href="{{ route('admin.aeo.fix', $issue) }}">{{ __('Fix it here') }}</a>
                @endif
                @if($adminUrl)
                    <a class="g4a-btn is-small is-quiet" href="{{ $adminUrl }}">{{ __('Edit in admin') }}</a>
                @endif
                @if($pageUrl)
                    <a class="g4a-btn is-small is-quiet" href="{{ $pageUrl }}" target="_blank" rel="noopener">{{ __('Open page') }}</a>
                @endif
                <span class="g4a-faint">
                    {{ __('First seen') }} {{ optional($issue->first_seen_at)->format('j M Y') }}
                    · {{ trans_choice('{1}seen in 1 run|[2,*]seen in :count runs in a row', $issue->streak, ['count' => $issue->streak]) }}
                    @if($issue->reopened) · {{ __('came back :n×', ['n' => $issue->reopened]) }}@endif
                    @if($issue->status === 'open' && $issue->severity !== 'critical' && $issue->streak < $confirm) · {{ __('counts once seen in :n runs', ['n' => $confirm]) }}@endif
                    @if($issue->resolved_at && $issue->status === 'resolved') · {{ __('resolved') }} {{ $issue->resolved_at->format('j M Y') }}@endif
                </span>
            </div>
            @if($issue->status === 'open')
                @if($issue->isMuted())
                    <form method="post" action="{{ route('admin.aeo.issues.unmute', $issue) }}" class="g4a-mute">
                        @csrf
                        <span class="g4a-faint">{{ __('Muted:') }} {{ $issue->muted_reason }}</span>
                        <button class="g4a-btn is-small is-quiet">{{ __('Unmute') }}</button>
                    </form>
                @else
                    <form method="post" action="{{ route('admin.aeo.issues.mute', $issue) }}" class="g4a-mute">
                        @csrf
                        <input name="reason" required minlength="3" maxlength="255" placeholder="{{ __('Why it is fine as it is') }}" aria-label="{{ __('Reason for muting') }}">
                        <button class="g4a-btn is-small is-quiet">{{ __('Mute') }}</button>
                    </form>
                @endif
            @endif
        </div>
    </div>
</details>
