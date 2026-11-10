<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Admin Management" />
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <x-admin-navigation />
    <main class="admin-management">
        <header class="page-header admin-management-header">
            <div><p class="eyebrow">Super Admin tools</p><h1>Admin Management</h1><p>Manage CarePulse administrator accounts and access.</p></div>
            <a class="button" href="{{ route('admin.admins.create') }}">Create Admin</a>
        </header>
        @if (session('status'))<x-alert type="success">{{ session('status') }}</x-alert>@endif
        @if (session('error'))<x-alert type="error" role="alert">{{ session('error') }}</x-alert>@endif
        <x-card>
            <div class="table-wrap" role="region" tabindex="0" aria-label="Scrollable administrator accounts table">
                <table>
                    <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col">Created</th><th scope="col">Actions</th></tr></thead>
                    <tbody>
                    @foreach ($admins as $admin)
                        <tr>
                            <th scope="row">{{ $admin->name }}</th>
                            <td>{{ $admin->email }}</td>
                            <td><x-badge :tone="$admin->isSuperAdmin() ? 'info' : 'neutral'">{{ $admin->isSuperAdmin() ? 'Super Admin' : 'Admin' }}</x-badge></td>
                            <td><x-badge :tone="$admin->is_active ? 'success' : 'warning'">{{ $admin->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                            <td>{{ \App\Support\DisplayTime::format($admin->created_at) }}</td>
                            <td>
                                @if ($admin->role === \App\Models\User::ROLE_ADMIN)
                                    <div class="admin-management-actions">
                                        <a class="button" href="{{ route('admin.admins.edit', $admin) }}">Edit</a>
                                        <form method="POST" action="{{ route($admin->is_active ? 'admin.admins.deactivate' : 'admin.admins.reactivate', $admin) }}" data-confirm-action data-confirm-title="{{ $admin->is_active ? 'Deactivate this admin?' : 'Reactivate this admin?' }}" data-confirm-message="{{ $admin->is_active ? 'This admin will no longer be able to access the CarePulse administration area until reactivated.' : 'This admin will regain access to the CarePulse administration area.' }}" data-confirm-label="{{ $admin->is_active ? 'Deactivate' : 'Reactivate' }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="button-secondary" type="submit">{{ $admin->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.admins.destroy', $admin) }}" data-confirm-action data-confirm-title="Permanently delete this admin?" data-confirm-message="This will permanently remove the admin account and they will no longer be able to access CarePulse. This action cannot be undone." data-confirm-label="Delete admin" data-confirm-danger>
                                            @csrf
                                            @method('DELETE')
                                            <button class="danger" type="submit">Delete</button>
                                        </form>
                                    </div>
                                @else
                                    <span class="admin-management-muted">Protected account</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    @unless ($hasNormalAdmins)
                        <tr><td colspan="6"><div class="empty-state"><h2>No normal Admin accounts have been created yet.</h2><p>Create an Admin account to give another authorised administrator access to CarePulse.</p></div></td></tr>
                    @endunless
                    </tbody>
                </table>
            </div>
        </x-card>
    </main>
    <x-footer />
    <x-confirmation-dialog />
</body>
</html>
