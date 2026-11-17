<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Admin Management" />
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <a class="skip-link" href="#main-content">Skip to content</a>
    <x-admin-navigation />
    <main id="main-content" class="admin-management admin-user-management">
        <header class="page-header admin-management-header">
            <div>
                <p class="eyebrow">Account Management</p>
                <h1>Admin Management</h1>
                <p>Manage CarePulse administrator accounts and access.</p>
            </div>
            <a class="button" href="{{ route('admin.admins.create') }}">Create Admin</a>
        </header>

        @if (session('status'))<x-alert type="success">{{ session('status') }}</x-alert>@endif
        @if (session('error'))<x-alert type="error" role="alert">{{ session('error') }}</x-alert>@endif

        <section class="admin-user-stats" aria-label="Administrator account statistics">
            @foreach ([['Total Admins', $statistics['total']], ['Active Admins', $statistics['active']], ['Inactive Admins', $statistics['inactive']]] as [$label, $value])
                <x-card as="article" class="admin-user-stat">
                    <h2>{{ $label }}</h2>
                    <p>{{ number_format($value) }}</p>
                </x-card>
            @endforeach
        </section>

        <x-card class="admin-user-list-card">
            <form method="GET" action="{{ route('admin.admins.index') }}" class="admin-user-filters admin-admin-filters" aria-label="Search and filter administrator accounts">
                <div class="admin-user-search">
                    <label for="search">Search by name or email</label>
                    <input id="search" name="search" type="search" maxlength="100" value="{{ $search }}" autocomplete="off" @if ($errors->has('search')) aria-invalid="true" aria-describedby="search-error" @endif>
                    @error('search')<span class="field-error" id="search-error">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label for="status">Account Status</label>
                    <select id="status" name="status" @if ($errors->has('status')) aria-invalid="true" aria-describedby="status-error" @endif>
                        <option value="all" @selected($status === 'all')>All statuses</option>
                        <option value="active" @selected($status === 'active')>Active</option>
                        <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                    </select>
                    @error('status')<span class="field-error" id="status-error">{{ $message }}</span>@enderror
                </div>
                <div class="admin-user-filter-actions">
                    <button class="button" type="submit">Apply Filters</button>
                    <a class="button-secondary" href="{{ route('admin.admins.index') }}">Clear</a>
                </div>
            </form>
        </x-card>

        <x-card class="admin-user-results">
            <div class="table-wrap admin-user-table" role="region" tabindex="0" aria-label="Scrollable administrator accounts table">
                <table>
                    <caption class="sr-only">Administrator accounts and permitted account actions.</caption>
                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Email</th>
                            <th scope="col">Role</th>
                            <th scope="col">Account Status</th>
                            <th scope="col">Created Date</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if ($admins->isEmpty())
                            <tr>
                                <td colspan="6">
                                    <x-empty-state
                                        id="admins-empty-state"
                                        :title="$search !== '' || $status !== 'all' ? 'No administrator accounts match your search or filters' : 'No normal Admin accounts have been created yet.'"
                                        :description="$search !== '' || $status !== 'all' ? 'Try changing or clearing your search and filters.' : 'Create an Admin account to give another authorised administrator access to CarePulse.'"
                                    />
                                </td>
                            </tr>
                        @else
                            @foreach ($admins as $admin)
                                <tr>
                                    <th scope="row">{{ $admin->name }}</th>
                                    <td>{{ $admin->email }}</td>
                                    <td><x-badge :tone="$admin->isSuperAdmin() ? 'info' : 'neutral'">{{ $admin->isSuperAdmin() ? 'Super Admin' : 'Admin' }}</x-badge></td>
                                    <td><x-badge :tone="$admin->is_active ? 'success' : 'warning'">{{ $admin->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                                    <td><time datetime="{{ $admin->created_at->toIso8601String() }}">{{ \App\Support\DisplayTime::format($admin->created_at) }}</time></td>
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
                                <tr>
                                    <td colspan="6">
                                        <div class="empty-state">
                                            <h2>No normal Admin accounts have been created yet.</h2>
                                            <p>Create an Admin account to give another authorised administrator access to CarePulse.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endunless
                        @endif
                    </tbody>
                </table>
            </div>
        </x-card>
    </main>
    <x-footer />
    <x-confirmation-dialog />
</body>
</html>
