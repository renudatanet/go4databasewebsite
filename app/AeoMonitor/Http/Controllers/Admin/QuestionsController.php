<?php

namespace App\AeoMonitor\Http\Controllers\Admin;

use App\AeoMonitor\Http\Requests\QuestionRequest;
use App\AeoMonitor\Models\Question;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** The questions asked of the AI assistants. Max per config, so a round's cost stays bounded. */
final class QuestionsController
{
    public function index(): View
    {
        return view('aeo-monitor::admin.questions', [
            'questions' => Question::orderBy('sort')->orderBy('id')->get(),
            'max' => (int) config('aeo-monitor.answers.max_questions'),
        ]);
    }

    public function store(QuestionRequest $request): RedirectResponse
    {
        $values = $request->values();
        if ($values['active'] && Question::where('active', true)->count() >= (int) config('aeo-monitor.answers.max_questions')) {
            return back()->withInput()->withErrors(['question' => __('Up to :n questions can be active. Switch one off first.', ['n' => config('aeo-monitor.answers.max_questions')])]);
        }
        Question::create($values);

        return back()->with(['msg' => e(__('Question added. It is asked in the next round.')), 'type' => 'success']);
    }

    public function update(QuestionRequest $request, Question $question): RedirectResponse
    {
        $values = $request->values();
        if ($values['active'] && !$question->active && Question::where('active', true)->count() >= (int) config('aeo-monitor.answers.max_questions')) {
            return back()->withErrors(['question' => __('Up to :n questions can be active. Switch one off first.', ['n' => config('aeo-monitor.answers.max_questions')])]);
        }
        $question->update($values);

        return back()->with(['msg' => e(__('Question saved.')), 'type' => 'success']);
    }

    public function destroy(Question $question): RedirectResponse
    {
        if ($question->answers()->exists()) {
            $question->update(['active' => false]);

            return back()->with(['msg' => e(__('This question has past answers, so it was switched off instead of deleted (its history stays).')), 'type' => 'info']);
        }
        $question->delete();

        return back()->with(['msg' => e(__('Question deleted.')), 'type' => 'success']);
    }
}
