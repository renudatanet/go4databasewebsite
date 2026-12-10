@extends('aeo-monitor::admin.layout')
@section('screen-title', __('Questions'))
@section('screen')
<h2>{{ __('Questions asked to AI assistants') }}</h2>
<p class="g4a-lead">{{ __('Write them the way a buyer would ask. Mix questions that name us (to check facts) with ones that do not (to see if we come up at all). Up to :n can be active; each costs a few cents per assistant per round.', ['n' => $max]) }}</p>

<div class="g4a-card g4a-table-wrap" style="margin-bottom:16px">
    <table>
        <thead><tr><th style="width:70px">{{ __('Order') }}</th><th>{{ __('Question') }}</th><th style="width:160px">{{ __('Topic') }}</th><th style="width:80px">{{ __('Active') }}</th><th style="width:170px"></th></tr></thead>
        <tbody>
        @forelse($questions as $q)
            <tr>
                <td><input form="q{{ $q->id }}" type="number" name="sort" value="{{ $q->sort }}" min="0" max="9999" class="form-control form-control-sm" aria-label="{{ __('Order') }}"></td>
                <td><input form="q{{ $q->id }}" name="question" value="{{ $q->question }}" maxlength="500" required class="form-control form-control-sm" aria-label="{{ __('Question') }}"></td>
                <td><input form="q{{ $q->id }}" name="topic" value="{{ $q->topic }}" maxlength="60" class="form-control form-control-sm" aria-label="{{ __('Topic') }}"></td>
                <td><input form="q{{ $q->id }}" type="checkbox" name="active" value="1" @checked($q->active) aria-label="{{ __('Active') }}"></td>
                <td class="g4a-actions">
                    <form id="q{{ $q->id }}" method="post" action="{{ route('admin.aeo.questions.update', $q) }}">@csrf @method('PUT')<button class="g4a-btn is-small is-quiet">{{ __('Save') }}</button></form>
                    <form method="post" action="{{ route('admin.aeo.questions.destroy', $q) }}" onsubmit="return confirm('{{ __('Delete this question?') }}')">@csrf @method('DELETE')<button class="g4a-btn is-small is-danger">{{ __('Delete') }}</button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="g4a-empty"><strong>{{ __('No questions') }}</strong>{{ __('Add one below.') }}</div></td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<form method="post" action="{{ route('admin.aeo.questions.store') }}" class="g4a-card g4a-form">
    @csrf
    <div class="g4a-card-body">
        <h3 style="font-size:15px;font-weight:700">{{ __('Add a question') }}</h3>
        <div class="form-row">
            <div class="col-md-7 form-group"><label for="nq">{{ __('Question') }}</label><input id="nq" name="question" value="{{ old('question') }}" maxlength="500" required class="form-control" placeholder="{{ __('e.g. What is the best email list provider for dentists?') }}"></div>
            <div class="col-md-3 form-group"><label for="nt">{{ __('Topic') }}</label><input id="nt" name="topic" value="{{ old('topic') }}" maxlength="60" class="form-control" placeholder="{{ __('e.g. Lists') }}"></div>
            <div class="col-md-2 form-group"><label for="ns">{{ __('Order') }}</label><input id="ns" type="number" name="sort" value="{{ old('sort', ($questions->max('sort') ?? 0) + 1) }}" min="0" max="9999" class="form-control"></div>
        </div>
        <input type="hidden" name="active" value="1">
        <button class="g4a-btn">{{ __('Add question') }}</button>
    </div>
</form>
@endsection
