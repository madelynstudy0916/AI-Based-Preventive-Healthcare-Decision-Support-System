@props(['label' => 'Time', 'minuteStep' => 1])

<div class="cp-time-picker" data-time-picker data-time-label="{{ $label }}" data-minute-step="{{ $minuteStep }}">
    {{ $slot }}
</div>
