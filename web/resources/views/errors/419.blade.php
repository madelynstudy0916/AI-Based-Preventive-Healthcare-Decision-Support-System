@php
    $statusDigits = '419';
    $screenText = 'PAGE EXPIRED';
    $heading = 'This page has expired';
    $description = 'Please reopen the page and try again. If you were completing a form, some information may need to be entered again.';
    $actionLabel = 'Reload Page';
    $actionUrl = url('/');
    $referer = request()->header('referer');
    $refererParts = is_string($referer) ? parse_url($referer) : false;

    if (is_array($refererParts)
        && isset($refererParts['scheme'], $refererParts['host'], $refererParts['path'])
        && strtolower($refererParts['scheme']) === strtolower(request()->getScheme())
        && strtolower($refererParts['host']) === strtolower(request()->getHost())
        && (! isset($refererParts['port']) || (int) $refererParts['port'] === request()->getPort())) {
        $actionUrl = url($refererParts['path'].(isset($refererParts['query']) ? '?'.$refererParts['query'] : ''));
    }
@endphp
@include('errors.layout')
