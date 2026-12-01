@php
    $statusDigits = '500';
    $screenText = 'SERVER ERROR';
    $heading = 'Something went wrong';
    $description = 'We couldn’t complete your request. Please try again later.';
    $actionLabel = 'Go to Home';
    $actionUrl = url('/');
@endphp
@include('errors.layout')
