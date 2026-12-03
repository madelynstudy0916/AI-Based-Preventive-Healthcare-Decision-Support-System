@php
    $statusDigits = '403';
    $screenText = 'ACCESS DENIED';
    $heading = 'Access denied';
    $description = 'You don’t have permission to access this page.';
    $actionLabel = 'Return to Dashboard';
    $user = request()->user();
    $actionUrl = $user?->isAdmin() && \Illuminate\Support\Facades\Route::has('admin.dashboard')
        ? route('admin.dashboard')
        : ($user && \Illuminate\Support\Facades\Route::has('home') ? route('home') : url('/'));
@endphp
@include('errors.layout')
