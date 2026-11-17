<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="User Management" />
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <a class="skip-link" href="#main-content">Skip to content</a>
    <x-admin-navigation />
    <main id="main-content" class="admin-management admin-user-management">
        <header class="page-header admin-management-header">
            <div>
                <p class="eyebrow">Account Management</p>
                <h1>User Management</h1>
                <p>View registered user account information. This page is read-only.</p>
            </div>
        </header>

        <section class="admin-user-stats" aria-label="Registered user statistics">
            @foreach ([['Total Users', $statistics['total']], ['Active Users', $statistics['active']], ['Inactive Users', $statistics['inactive']]] as [$label, $value])
                <x-card as="article" class="admin-user-stat">
                    <h2>{{ $label }}</h2>
                    <p>{{ number_format($value) }}</p>
                </x-card>
            @endforeach
        </section>

        <x-card class="admin-user-list-card">
            <form method="GET" action="{{ route('admin.users.index') }}" class="admin-user-filters" aria-label="Search and filter registered users">
                <div class="admin-user-search">
                    <label for="search">Search by name or email</label>
                    <input id="search" name="search" type="search" maxlength="100" value="{{ $search }}" autocomplete="off" @if ($errors->has('search')) aria-invalid="true" aria-describedby="search-error" @endif>
                    @error('search')<span class="field-error" id="search-error">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label for="status">Account status</label>
                    <select id="status" name="status" @if ($errors->has('status')) aria-invalid="true" aria-describedby="status-error" @endif>
                        <option value="all" @selected($status === 'all')>All statuses</option>
                        <option value="active" @selected($status === 'active')>Active</option>
                        <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                    </select>
                    @error('status')<span class="field-error" id="status-error">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label for="verification">Email verification</label>
                    <select id="verification" name="verification" @if ($errors->has('verification')) aria-invalid="true" aria-describedby="verification-error" @endif>
                        <option value="all" @selected($verification === 'all')>All verification states</option>
                        <option value="verified" @selected($verification === 'verified')>Verified</option>
                        <option value="unverified" @selected($verification === 'unverified')>Unverified</option>
                    </select>
                    @error('verification')<span class="field-error" id="verification-error">{{ $message }}</span>@enderror
                </div>
                <div class="admin-user-filter-actions">
                    <button class="button" type="submit">Apply filters</button>
                    <a class="button-secondary" href="{{ route('admin.users.index') }}">Clear</a>
                </div>
            </form>
        </x-card>

        <x-card class="admin-user-results">
            @if ($users->isEmpty())
                <x-empty-state
                    id="users-empty-state"
                    title="No registered users found"
                    :description="$search !== '' || $status !== 'all' || $verification !== 'all' ? 'Try changing or clearing your search and filters.' : 'Registered user accounts will appear here.'"
                />
            @else
                <div class="table-wrap admin-user-table" role="region" tabindex="0" aria-label="Scrollable registered users table">
                    <table>
                        <caption class="sr-only">Registered user accounts. Health information is not shown.</caption>
                        <thead>
                            <tr>
                                <th scope="col">User ID</th>
                                <th scope="col">Name</th>
                                <th scope="col">Email</th>
                                <th scope="col">Verification Status</th>
                                <th scope="col">Account Status</th>
                                <th scope="col">Registration Date</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($users as $user)
                                <tr>
                                    <th scope="row">{{ $user->id }}</th>
                                    <td>{{ $user->name }}</td>
                                    <td>{{ $user->email }}</td>
                                    <td><x-badge :tone="$user->email_verified_at ? 'success' : 'warning'">{{ $user->email_verified_at ? 'Verified' : 'Unverified' }}</x-badge></td>
                                    <td><x-badge :tone="$user->is_active ? 'success' : 'warning'">{{ $user->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                                    <td><time datetime="{{ $user->created_at->toIso8601String() }}">{{ \App\Support\DisplayTime::format($user->created_at, 'j M Y') }}</time></td>
                                    <td><a class="admin-user-details-link" href="{{ route('admin.users.show', $user->id) }}">View Details<span class="sr-only"> for {{ $user->name }}</span></a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <nav class="admin-user-pagination" aria-label="User list pages">
                    {{ $users->links() }}
                </nav>
            @endif
        </x-card>
    </main>
    <x-footer />
</body>
</html>
