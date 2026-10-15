@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'help' => null,
    'required' => false,
])

@php($errorId = $name.'-error')
<div class="field">
    <label for="{{ $name }}">{{ $label }} @if ($required)<span aria-hidden="true">*</span><span class="sr-only"> (required)</span>@endif</label>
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
    @if ($help)<span class="field-help" id="{{ $name }}-help">{{ $help }}</span>@endif
    @error($name)<span class="field-error" id="{{ $errorId }}">{{ $message }}</span>@enderror
</div>
