@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'help' => null,
    'required' => false,
    'showPasswordToggle' => false,
])

@php($errorId = $name.'-error')
<div class="field">
    <label for="{{ $name }}">{{ $label }} @if ($required)<span aria-hidden="true">*</span><span class="sr-only"> (required)</span>@endif</label>
    @if ($showPasswordToggle && $type === 'password')
        <div class="password-input-wrap">
            <input
                id="{{ $name }}"
                name="{{ $name }}"
                type="{{ $type }}"
                value="{{ old($name, $value) }}"
                @required($required)
                @if ($help) aria-describedby="{{ $name }}-help {{ $errors->has($name) ? $errorId : '' }}" @elseif ($errors->has($name)) aria-describedby="{{ $errorId }}" @endif
                @if ($errors->has($name)) aria-invalid="true" @endif
                {{ $attributes }}
            >
            <button
                class="password-visibility-toggle"
                type="button"
                aria-label="Show {{ strtolower($label) }}"
                data-password-visibility-label="{{ strtolower($label) }}"
                aria-controls="{{ $name }}"
                aria-pressed="false"
                data-password-visibility-toggle
            >
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"></path>
                    <circle cx="12" cy="12" r="3"></circle>
                    <path class="password-eye-slash" d="m3 3 18 18"></path>
                </svg>
            </button>
        </div>
    @else
        <input
            id="{{ $name }}"
            name="{{ $name }}"
            type="{{ $type }}"
            value="{{ old($name, $value) }}"
            @required($required)
            @if ($help) aria-describedby="{{ $name }}-help {{ $errors->has($name) ? $errorId : '' }}" @elseif ($errors->has($name)) aria-describedby="{{ $errorId }}" @endif
            @if ($errors->has($name)) aria-invalid="true" @endif
            {{ $attributes }}
        >
    @endif
    @if ($help)<span class="field-help" id="{{ $name }}-help">{{ $help }}</span>@endif
    @error($name)<span class="field-error" id="{{ $errorId }}">{{ $message }}</span>@enderror
</div>
