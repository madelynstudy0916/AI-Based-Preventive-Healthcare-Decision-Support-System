@props(['id', 'label', 'kind'])

@php($inputId = $id.'-'.\Illuminate\Support\Str::uuid())

<div class="carepulse-measurement-upload">
    <label class="carepulse-measurement-upload__dropzone" for="{{ $inputId }}">
        <svg class="carepulse-measurement-upload__icon" viewBox="0 0 64 64" fill="none" aria-hidden="true">
            <path d="M32 42V12m0 0L20 24m12-12 12 12M12 38v13a5 5 0 0 0 5 5h30a5 5 0 0 0 5-5V38" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <span class="carepulse-measurement-upload__label">{{ $label }}</span>
        <span class="carepulse-measurement-upload__browse">Choose image</span>
        <input
            id="{{ $inputId }}"
            class="carepulse-measurement-upload__input"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            capture="environment"
            aria-describedby="{{ $inputId }}-restrictions {{ $inputId }}-status"
            @if ($kind === 'blood-pressure') data-bp-ocr-file @else data-oximeter-file @endif
        >
    </label>
    <div class="carepulse-measurement-upload__filename-bar">
        <span class="carepulse-measurement-upload__filename" aria-live="polite" data-measurement-upload-filename>No image selected</span>
        <button
            class="carepulse-measurement-upload__remove danger"
            type="button"
            aria-label="Remove selected image"
            title="Remove selected image"
            disabled
            data-measurement-upload-remove
        >
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M4 7h16M9 7V4h6v3m3 0-1 13H7L6 7m4 4v5m4-5v5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </button>
    </div>
    <img
        class="carepulse-measurement-upload__preview"
        alt="{{ $kind === 'blood-pressure' ? 'Preview of selected blood-pressure monitor image' : 'Preview of selected heart-rate monitor image' }}"
        hidden
        @if ($kind === 'blood-pressure') data-bp-ocr-preview @else data-oximeter-preview @endif
    >
    <p class="carepulse-measurement-upload__restrictions"     id="{{ $inputId }}-restrictions">
        JPEG, PNG or WEBP. Maximum file size: 2 MB. Scanning does not save a measurement.
    </p>
    <p
        class="carepulse-measurement-upload__status"
        id="{{ $inputId }}-status"
        role="status"
        aria-live="polite"
        aria-atomic="true"
        @if ($kind === 'blood-pressure') data-bp-ocr-status @else data-oximeter-status @endif
    ></p>
</div>
