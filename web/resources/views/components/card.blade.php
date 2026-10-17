@props(['as' => 'section'])

<{{ $as }} {{ $attributes->class(['card']) }}>
    {{ $slot }}
</{{ $as }}>
