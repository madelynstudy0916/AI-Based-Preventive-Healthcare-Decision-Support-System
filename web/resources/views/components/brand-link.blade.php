@props(['href' => null, 'label' => 'CarePulse home'])
@php
    $destination = $href ?? (auth()->check()
        ? route(auth()->user()->role === 'admin' ? 'admin.dashboard' : 'home')
        : url('/'));
@endphp

<a class="site-brand" href="{{ $destination }}" aria-label="{{ $label }}">
    <img class="site-brand-image" src="{{ asset('images/carepulse-logo.png') }}" alt="CarePulse">
</a>
