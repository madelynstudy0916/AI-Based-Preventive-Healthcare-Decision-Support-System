@props(['href' => '/', 'label' => 'CarePulse home'])

<a class="site-brand" href="{{ $href }}" aria-label="{{ $label }}">
    <img class="site-brand-image" src="{{ asset('images/carepulse-logo.png') }}" alt="CarePulse">
</a>
