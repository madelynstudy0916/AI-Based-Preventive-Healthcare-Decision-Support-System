@props(['eyebrow' => null, 'title', 'description' => null, 'action' => null])

<header class="page-header">
    <div>
        @if ($eyebrow)<p class="eyebrow">{{ $eyebrow }}</p>@endif
        <h1>{{ $title }}</h1>
        @if ($description)<p>{{ $description }}</p>@endif
    </div>
    @if ($action)<div class="page-header-action">{{ $action }}</div>@endif
</header>
