<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Create Admin" />
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <x-admin-navigation />
    <main class="admin-management">
        <x-page-header eyebrow="Admin Management" title="Create Admin" description="Create a normal Admin account. New accounts receive the existing password requirements." />
        @include('admin.admins.form', ['action' => route('admin.admins.store'), 'method' => 'POST', 'admin' => null])
    </main>
    <x-footer />
</body>
</html>
