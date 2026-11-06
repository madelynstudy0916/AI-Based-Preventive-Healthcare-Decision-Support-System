@props(['title' => 'CarePulse'])

@php
    $pageTitle = trim(preg_replace('/\s*\|\s*CarePulse$/i', '', (string) $title));
@endphp

<title>{{ $pageTitle === '' || strcasecmp($pageTitle, 'CarePulse') === 0 ? 'CarePulse' : $pageTitle.' | CarePulse' }}</title>
