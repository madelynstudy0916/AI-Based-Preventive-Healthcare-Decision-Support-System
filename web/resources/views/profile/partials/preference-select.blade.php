@php
    $errorId = $name . '-error';
    $labelId = $name . '-label';
    $describedBy = $error ? $errorId : null;
@endphp
<div class="profile-preference-label-row">
    <label id="{{ $labelId }}" for="{{ $name }}">{{ $label }}</label>
    @if (! empty($infoGuide))
        <button class="preference-info-button" type="button" aria-label="More information about {{ strtolower($label) }}" aria-haspopup="dialog" aria-controls="food-pattern-guide" data-preference-guide-open="{{ $infoGuide }}">
            <x-icon name="info" size="16" />
        </button>
    @endif
</div>
<select id="{{ $name }}" name="{{ $name }}" data-profile-preference-native aria-describedby="{{ $describedBy }}" @if ($error) aria-invalid="true" @endif>
    @foreach ($options as $value => $optionLabel)
        <option value="{{ $value }}" data-option-icon="{{ $icons[$value] ?? 'circle' }}" @selected($selected === $value)>{{ $optionLabel }}</option>
    @endforeach
</select>
<div class="profile-preference-select" data-profile-preference-select data-native-id="{{ $name }}" data-label-id="{{ $labelId }}" data-icon-templates="{{ $name }}-icon-templates">
    <button class="profile-preference-select__trigger secondary" type="button" id="{{ $name }}-trigger" hidden>
        <span class="profile-preference-select__icon" data-selected-icon></span>
        <span class="profile-preference-select__value" data-selected-label></span>
        <x-icon name="chevron-down" size="18" class="profile-preference-select__chevron" />
    </button>
    <div class="profile-preference-select__list" id="{{ $name }}-options" role="listbox" aria-labelledby="{{ $labelId }}" hidden></div>
    <div id="{{ $name }}-icon-templates" hidden aria-hidden="true">
        @foreach (collect($icons)->unique()->values() as $icon)
            <template data-preference-icon="{{ $icon }}"><x-icon :name="$icon" size="20" /></template>
        @endforeach
        <template data-preference-icon="check"><x-icon name="check" size="18" /></template>
    </div>
</div>
@if ($error)
    <p class="field-error" id="{{ $errorId }}">{{ $error }}</p>
@endif
