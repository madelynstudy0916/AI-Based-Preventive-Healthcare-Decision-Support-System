<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Edit Admin" />
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated carepulse-admin admin-edit-page">
    <x-admin-navigation />
    <main class="admin-management admin-edit-layout">
        <x-page-header eyebrow="Admin Management" title="Edit Admin" description="Update this Admin’s name and email. Password changes use the existing password reset flow." />
        <div class="admin-edit-grid">
            <x-card class="admin-edit-summary">
                @php
                    $adminInitials = \Illuminate\Support\Str::of($admin->name)->squish()->explode(' ')
                        ->take(2)->map(fn ($part) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))->implode('');
                @endphp
                <div class="admin-edit-identity">
                    <span class="admin-edit-avatar" aria-hidden="true">{{ $adminInitials }}</span>
                    <div>
                        <h2>{{ $admin->name }}</h2>
                        <p>Administrator account</p>
                    </div>
                </div>
                <dl class="admin-management-readonly">
                    <div><dt>Role</dt><dd><x-badge>Admin</x-badge></dd></div>
                    <div><dt>Status</dt><dd><x-badge :tone="$admin->is_active ? 'success' : 'warning'">{{ $admin->is_active ? 'Active' : 'Inactive' }}</x-badge></dd></div>
                </dl>
            </x-card>
            @include('admin.admins.form', ['action' => route('admin.admins.update', $admin), 'method' => 'PATCH', 'admin' => $admin])
        </div>
    </main>
    <x-footer />
</body>
</html>
