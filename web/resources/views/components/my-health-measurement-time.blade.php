@props(['measurement', 'compact' => false])
@php
    $timestamp = $measurement->measured_at ?? $measurement->created_at;
    $label = $measurement->measured_at ? 'Measured' : 'Added';
    $rawTimestamp = $measurement->getRawOriginal($measurement->measured_at ? 'measured_at' : 'created_at');
    $dateOnly = is_string($rawTimestamp) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $rawTimestamp) === 1;
@endphp
<p class="muted measurement-timestamp">
    @if ($timestamp)
        <time datetime="{{ $dateOnly ? $rawTimestamp : $timestamp->format('c') }}">{{ $label }} {{ \App\Support\DisplayTime::format($timestamp, $dateOnly ? 'j M Y' : ($compact ? 'g:i a' : 'j M Y, g:i a')) }}@unless ($dateOnly) MYT @endunless</time>
        @if ($dateOnly && $compact)<span> · Time not recorded</span>@endif
    @else
        Time not recorded
    @endif
</p>
