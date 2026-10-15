@props(['caption' => null])

<div class="table-wrap" role="region" tabindex="0" aria-label="{{ $caption ?? 'Scrollable table' }}">
    <table {{ $attributes }}>
        @if ($caption)<caption>{{ $caption }}</caption>@endif
        {{ $slot }}
    </table>
</div>
