<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Edit Admin" />
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <x-admin-navigation />
    <main class="admin-management">
        <x-page-header eyebrow="Admin Management" title="Edit Admin" description="Update this Admin’s name and email. Password changes use the existing password reset flow." />
        <dl class="admin-management-readonly">
            <div><dt>Role</dt><dd><x-badge>Admin</x-badge></dd></div>
            <div><dt>Status</dt><dd><x-badge :tone="$admin->is_active ? 'success' : 'warning'">{{ $admin->is_active ? 'Active' : 'Inactive' }}</x-badge></dd></div>
        </dl>
        @include('admin.admins.form', ['action' => route('admin.admins.update', $admin), 'method' => 'PATCH', 'admin' => $admin])
    </main>
    <x-footer />
</body>
</html>
