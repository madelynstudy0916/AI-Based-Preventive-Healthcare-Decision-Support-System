@props(['type' => 'info', 'role' => 'status'])

<div {{ $attributes->class(['alert', 'alert-'.$type]) }} role="{{ $role }}">
    <span class="alert-label">{{ match ($type) {
        'success' => 'Success',
        'warning' => 'Warning',
        'error' => 'Error',
        default => 'Information',
    } }}:</span>
    {{ $slot }}
</div>
