@props(['name' => 'arrow', 'size' => 24])
@php
    $paths = [
        'arrow' => 'M5 12h14m-6-6 6 6-6 6',
        'home' => 'M3 10.5 12 3l9 7.5M5 9v11h14V9M9 20v-6h6v6',
        'pulse' => 'M2 12h5l3-8 4 16 3-8h5',
        'heart' => 'M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8Z',
        'chart' => 'M4 3v17h17M8 15l4-5 4 3 5-7',
        'records' => 'M8 4h12v16H8zM4 8v12M11 8h6m-6 4h6m-6 4h3',
        'book' => 'M12 5v16m0-16C9 3 5 3 2 4v15c3-1 7-1 10 2 3-3 7-3 10-2V4c-3-1-7-1-10 1Z',
        'shield' => 'M12 3 3 7v5c0 5 9 9 9 9s9-4 9-9V7l-9-4Zm-4 9 3 3 5-6',
        'plus' => 'M12 5v14M5 12h14',
        'clock' => 'M12 8v5l3 2M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z',
        'mail' => 'M3 5h18v14H3zM3 6l9 7 9-7',
        'leaf' => 'M20 3C8 2 2 9 5 16c7 5 16-1 15-13ZM4 21 15 10',
        'check' => 'm5 12 4 4L19 6',
        'check-circle' => 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0ZM8 12l3 3 5-6',
        'x-circle' => 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0ZM9 9l6 6m0-6-6 6',
        'male' => 'M15 3h6v6m0-6-7 7M16 14a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z',
        'female' => 'M18 8a6 6 0 1 1-12 0 6 6 0 0 1 12 0ZM12 14v8m-4-3h8',
        'chevron-down' => 'm6 9 6 6 6-6',
        'settings' => 'M4 7h16M4 17h16M8 4v6m8 4v6',
        'users' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M16 3a4 4 0 0 1 0 8m6 10v-2a4 4 0 0 0-3-3.87M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z',
        'user-plus' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Zm7 1v6m-3-3h6',
        'message' => 'M21 11.5a8.5 8.5 0 0 1-8.5 8.5H3l1.8-4A8.5 8.5 0 1 1 21 11.5ZM8 10h8m-8 4h5',
        'calendar' => 'M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z',
    ];
@endphp
<svg {{ $attributes->class(['cp-icon']) }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="{{ $paths[$name] ?? $paths['arrow'] }}" /></svg>
