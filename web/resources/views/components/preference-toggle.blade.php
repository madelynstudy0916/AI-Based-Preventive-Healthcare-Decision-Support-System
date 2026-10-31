@props(['name', 'label', 'value' => false, 'description'])

<div class="field">
    <input type="hidden" name="{{ $name }}" value="0">
    <div class="preference-toggle">
        <input
            id="{{ $name }}" name="{{ $name }}" type="checkbox" value="1"
            @checked(old($name, $value))
            aria-describedby="{{ $name }}-description{{ $errors->has($name) ? ' '.$name.'-error' : '' }}"
            @if ($errors->has($name)) aria-invalid="true" @endif
        >
        <div>
            <label for="{{ $name }}">{{ $label }}</label>
            <p class="field-help" id="{{ $name }}-description">{{ $description }}</p>
        </div>
    </div>
    @error($name)<p class="field-error" id="{{ $name }}-error" role="alert">{{ $message }}</p>@enderror
</div>
