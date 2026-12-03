@props(['id', 'name', 'label', 'options', 'selected' => null, 'error' => null])

@php
    $labelId = $id . '-label';
    $errorId = $id . '-error';
    $iconTemplatesId = $id . '-icon-templates';
@endphp

<label id="{{ $labelId }}" for="{{ $id }}">{{ $label }} <span class="muted">(optional)</span></label>
<select id="{{ $id }}" name="{{ $name }}" @if ($error) aria-describedby="{{ $errorId }}" aria-invalid="true" @endif>
    <option value="">Not specified</option>
    @foreach ($options as $value => $optionLabel)
        <option value="{{ $value }}" data-option-icon="circle" @selected((string) $selected === (string) $value)>{{ $optionLabel }}</option>
    @endforeach
</select>
<div class="profile-preference-select" data-profile-preference-select data-health-context-select data-native-id="{{ $id }}" data-label-id="{{ $labelId }}" data-icon-templates="{{ $iconTemplatesId }}">
    <button class="profile-preference-select__trigger secondary" type="button" id="{{ $id }}-trigger" hidden>
        <span class="profile-preference-select__icon" data-selected-icon aria-hidden="true"></span>
        <span class="profile-preference-select__value" data-selected-label></span>
        <x-icon name="chevron-down" size="18" class="profile-preference-select__chevron" />
    </button>
    <div class="profile-preference-select__list" id="{{ $id }}-options" role="listbox" aria-labelledby="{{ $labelId }}" hidden></div>
    <div id="{{ $iconTemplatesId }}" hidden aria-hidden="true">
        <template data-preference-icon="check"><x-icon name="check" size="18" /></template>
    </div>
</div>
@if ($error)
    <p class="health-update-error" id="{{ $errorId }}" role="alert">{{ $error }}</p>
@endif
