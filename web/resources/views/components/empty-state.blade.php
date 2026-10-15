@props(['title', 'description' => null])

<section {{ $attributes->class(['empty-state']) }} aria-labelledby="{{ $attributes->get('id', 'empty-state-title') }}">
    <h2 id="{{ $attributes->get('id', 'empty-state-title') }}">{{ $title }}</h2>
    @if ($description)<p>{{ $description }}</p>@endif
    {{ $slot }}
</section>
