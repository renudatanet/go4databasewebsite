@extends('backend.admin-master')
@section('site-title')
    {{ __('AEO Monitor') }}@hasSection('screen-title') · @yield('screen-title')@endif
@endsection
@section('style')
    @include('aeo-monitor::admin.partials.style')
@endsection
@section('content')
@php
    $screens = [
        'admin.aeo.overview' => 'Overview',
        'admin.aeo.issues' => 'Problems',
        'admin.aeo.changes' => 'Changes',
        'admin.aeo.fixes' => 'Fixes made',
        'admin.aeo.answers' => 'AI answers',
        'admin.aeo.questions' => 'Questions',
        'admin.aeo.signals' => 'Signals',
        'admin.aeo.settings' => 'Settings',
    ];
    $redCount = \App\AeoMonitor\Models\Issue::counting((int) config('aeo-monitor.confirm_after_runs'))->where('severity', 'critical')->count();
@endphp
<div class="col-12 g4a">
    <nav class="g4a-nav" aria-label="AEO Monitor screens">
        @foreach($screens as $route => $name)
            @php $active = request()->routeIs($route, $route . '.*') || ($route === 'admin.aeo.issues' && request()->routeIs('admin.aeo.fix')); @endphp
            <a href="{{ route($route) }}" class="{{ $active ? 'is-active' : '' }}" @if($active) aria-current="page" @endif>
                {{ $name }}
                @if($route === 'admin.aeo.issues' && $redCount > 0)<span class="g4a-count" title="{{ $redCount }} critical">{{ $redCount }}</span>@endif
            </a>
        @endforeach
    </nav>

    @include('backend.partials.message')
    @if($errors->any())
        <div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    @yield('screen')
</div>
@endsection
@section('script')
    @yield('screen-script')
@endsection
