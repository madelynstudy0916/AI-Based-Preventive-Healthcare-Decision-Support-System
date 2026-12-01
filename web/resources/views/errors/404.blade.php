@php
    $statusDigits = '404';
    $screenText = 'NOT FOUND';
    $heading = 'Page not found';
    $description = 'We couldn’t find this page. The link may be incorrect or the page may have been removed.';
    $actionLabel = 'Go to Home';
    $actionUrl = url('/');
@endphp
@include('errors.layout')
