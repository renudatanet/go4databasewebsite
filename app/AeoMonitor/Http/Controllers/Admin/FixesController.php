<?php

namespace App\AeoMonitor\Http\Controllers\Admin;

use App\AeoMonitor\Fixes\FixException;
use App\AeoMonitor\Fixes\FixService;
use App\AeoMonitor\Http\Requests\ApplyFixRequest;
use App\AeoMonitor\Models\Fix;
use App\AeoMonitor\Models\Issue;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** One-click fixes for meta titles and descriptions: shown first, kept, undoable. */
final class FixesController
{
    public function __construct(private FixService $fixes)
    {
    }

    public function create(Issue $issue): View|RedirectResponse
    {
        $target = $this->fixes->targetFor($issue);
        if ($target === null) {
            return redirect()->route('admin.aeo.issues')->with(['msg' => e(__('This problem has no one-click fix. Use the "Edit in admin" link instead.')), 'type' => 'warning']);
        }

        return view('aeo-monitor::admin.fix', [
            'issue' => $issue,
            'target' => $target,
            'field' => $issue->fix_context['field'] ?? 'title',
            'current' => (string) $target->read(),
        ]);
    }

    public function store(ApplyFixRequest $request, Issue $issue): RedirectResponse
    {
        try {
            $fix = $this->fixes->apply($issue, (string) $request->validated('value'), (string) ($request->validated('current') ?? ''), auth('admin')->id());
        } catch (FixException $e) {
            return back()->withInput()->withErrors(['value' => $e->getMessage()]);
        }

        return redirect()->route('admin.aeo.fixes')->with([
            'msg' => e(__('Saved: :label. The next check confirms it; you can undo it below.', ['label' => $fix->label])),
            'type' => 'success',
        ]);
    }

    public function index(): View
    {
        return view('aeo-monitor::admin.fixes', [
            'fixes' => Fix::latest('applied_at')->paginate(30),
        ]);
    }

    public function undo(Fix $fix): RedirectResponse
    {
        try {
            $this->fixes->undo($fix, auth('admin')->id());
        } catch (FixException $e) {
            return back()->with(['msg' => e($e->getMessage()), 'type' => 'danger']);
        }

        return back()->with(['msg' => e(__('Undone: the old text is back.')), 'type' => 'success']);
    }
}
