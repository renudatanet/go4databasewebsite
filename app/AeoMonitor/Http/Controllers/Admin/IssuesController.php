<?php

namespace App\AeoMonitor\Http\Controllers\Admin;

use App\AeoMonitor\Fixes\FixService;
use App\AeoMonitor\Http\Requests\MuteIssueRequest;
use App\AeoMonitor\Models\Issue;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Every problem found: what, why it matters, how to fix it, where. */
final class IssuesController
{
    public const STATUSES = ['open' => 'Open', 'watching' => 'Being confirmed', 'muted' => 'Muted', 'resolved' => 'Resolved'];

    public function index(Request $request, FixService $fixes): View
    {
        $text = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : ''; // arrays (?q[]=) are ignored
        $status = array_key_exists($text('status'), self::STATUSES) ? $text('status') : 'open';
        $severity = in_array($text('severity'), ['critical', 'warning', 'info'], true) ? $text('severity') : null;
        $check = $text('check') !== '' ? $text('check') : null;
        $search = $text('q');
        $confirm = (int) config('aeo-monitor.confirm_after_runs');

        $query = match ($status) {
            'open' => Issue::counting($confirm),
            'watching' => Issue::where('status', 'open')->whereNull('muted_at')->where('severity', '!=', 'critical')->where('streak', '<', $confirm),
            'muted' => Issue::where('status', 'open')->whereNotNull('muted_at'),
            'resolved' => Issue::where('status', 'resolved'),
        };
        $query->when($severity, fn ($q) => $q->where('severity', $severity))
            ->when($check, fn ($q) => $q->where('check_key', $check))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('title', 'like', '%' . addcslashes($search, '%_\\') . '%')->orWhere('page', 'like', '%' . addcslashes($search, '%_\\') . '%')));

        $issues = ($status === 'resolved' ? $query->latest('resolved_at') : $query->ordered())->paginate(40)->withQueryString();

        return view('aeo-monitor::admin.issues', [
            'issues' => $issues,
            'status' => $status,
            'severity' => $severity,
            'check' => $check,
            'search' => $search,
            'checks' => Issue::query()->distinct()->orderBy('check_key')->pluck('check_key'),
            'fixable' => $issues->getCollection()->mapWithKeys(fn (Issue $i) => [$i->id => $fixes->targetFor($i) !== null]),
            'counts' => [
                'open' => Issue::counting($confirm)->count(),
                'watching' => Issue::where('status', 'open')->whereNull('muted_at')->where('severity', '!=', 'critical')->where('streak', '<', $confirm)->count(),
                'muted' => Issue::where('status', 'open')->whereNotNull('muted_at')->count(),
            ],
        ]);
    }

    public function mute(MuteIssueRequest $request, Issue $issue): RedirectResponse
    {
        $issue->update(['muted_at' => now(), 'muted_reason' => (string) $request->validated('reason'), 'muted_by' => auth('admin')->id()]);

        return back()->with(['msg' => e(__('Muted. It no longer counts in the score; unmute it any time.')), 'type' => 'success']);
    }

    public function unmute(Issue $issue): RedirectResponse
    {
        $issue->update(['muted_at' => null, 'muted_reason' => null, 'muted_by' => null]);

        return back()->with(['msg' => e(__('Unmuted.')), 'type' => 'success']);
    }
}
