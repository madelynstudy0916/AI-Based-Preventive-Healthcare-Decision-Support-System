@props(['id', 'title'])

<dialog id="{{ $id }}" class="cp-dialog" aria-labelledby="{{ $id }}-title" {{ $attributes }}>
    <div class="dialog-content">
        <h2 id="{{ $id }}-title">{{ $title }}</h2>
        {{ $slot }}
        <form method="dialog"><button type="submit" class="button-secondary">Close</button></form>
    </div>
</dialog>
