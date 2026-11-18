<div id="error-{{ str_replace('.', '-', $field) }}" class="ae-field-error" data-error-for="{{ $field }}">
    @foreach ($errors->getMessages() as $errorKey => $messages)
        @if ($errorKey === $field || (($children ?? false) && str_starts_with($errorKey, $field.'.')))
            @foreach ($messages as $message)<p>{{ $message }}</p>@endforeach
        @endif
    @endforeach
</div>
