@php
    $_rfParts = explode('.', $field);
    $_rfName = array_shift($_rfParts);
    foreach ($_rfParts as $_rfPart) { $_rfName .= '['.$_rfPart.']'; }
    $_rfId = 'rf-'.str_replace('.', '-', $field);
    $_rfValue = old($field, data_get($answers ?? [], $field, ''));
    $_rfValue = is_scalar($_rfValue) ? (string) $_rfValue : '';
@endphp
<div @class(['assessment-question', 'assessment-question-invalid' => $errors->has($field)]) data-rf-field="{{ $field }}">
    <label id="{{ $_rfId }}-label" for="{{ $_rfId }}"><span>{{ $label }}</span>@if ($required ?? true)<span class="assessment-required">Required</span>@endif</label>
    @if (($kind ?? 'select') === 'select')
        <select id="{{ $_rfId }}" name="{{ $_rfName }}" aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}" aria-describedby="{{ $_rfId }}-help {{ $_rfId }}-error" data-rf-select data-rf-known="{{ ($known ?? true) ? '1' : '0' }}" @if ($required ?? true) required @endif>
            <option value="">Choose an answer</option>
            @foreach ($options as $_rfOption => $_rfText)<option value="{{ $_rfOption }}" @selected($_rfValue === (string) $_rfOption)>{{ $_rfText }}</option>@endforeach
        </select>
    @else
        <input id="{{ $_rfId }}" name="{{ $_rfName }}" type="number" value="{{ $_rfValue }}" min="{{ $min }}" max="{{ $max }}" step="{{ $step ?? 1 }}" inputmode="{{ ($step ?? 1) === 1 ? 'numeric' : 'decimal' }}" aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}" aria-describedby="{{ $_rfId }}-help {{ $_rfId }}-error" @if ($required ?? true) required @endif>
    @endif
    <p class="assessment-help" id="{{ $_rfId }}-help">{{ $help ?? '' }}</p>
    <p class="assessment-field-error" id="{{ $_rfId }}-error" data-rf-error @if (! $errors->has($field)) hidden @endif>@error($field){{ $message }}@enderror</p>
</div>
