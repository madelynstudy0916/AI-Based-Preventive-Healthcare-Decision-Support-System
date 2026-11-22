<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="User Account Details" />
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <a class="skip-link" href="#main-content">Skip to content</a>
    <x-admin-navigation />
    <main id="main-content" class="admin-management admin-user-management admin-user-details-page">
        <header class="page-header admin-management-header">
            <div>
                <p class="eyebrow">Account Management</p>
                <h1>User Account Details</h1>
                <p>Basic registered user account information.</p>
            </div>
            <a class="button-secondary admin-user-back-link" href="{{ route('admin.users.index') }}"><span aria-hidden="true">←</span> Back to User Management</a>
        </header>

        @if (session('status'))<x-alert type="success">{{ session('status') }}</x-alert>@endif

        @php
            $userInitials = \Illuminate\Support\Str::of($account->name)->squish()->explode(' ')
                ->take(2)->map(fn ($part) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))->implode('');
        @endphp
        <x-card class="admin-user-detail-card" aria-labelledby="user-profile-heading">
            <header class="admin-user-account-summary">
                <div class="admin-user-profile-identity">
                    <span class="admin-user-profile-avatar" aria-hidden="true">{{ $userInitials }}</span>
                    <div>
                        <h2 id="user-profile-heading">{{ $account->name }}</h2>
                        <p>Registered user <span aria-hidden="true">·</span> User ID {{ $account->id }}</p>
                    </div>
                </div>
            </header>
            <dl class="admin-user-details">
                <div><dt>Email Address</dt><dd>{{ $account->email }}</dd></div>
                <div><dt>Registration Date</dt><dd><time datetime="{{ $account->created_at->toIso8601String() }}">{{ \App\Support\DisplayTime::format($account->created_at) }}</time></dd></div>
                <div><dt>Account Status</dt><dd><x-badge :tone="$account->is_active ? 'success' : 'neutral'">{{ $account->is_active ? 'Active' : 'Inactive' }}</x-badge></dd></div>
                <div><dt>Email Verification Status</dt><dd><x-badge :tone="$account->email_verified_at ? 'success' : 'warning'">{{ $account->email_verified_at ? 'Verified' : 'Unverified' }}</x-badge></dd></div>
            </dl>
        </x-card>

        @if (auth()->user()?->isSuperAdmin())
            <x-card as="section" class="admin-user-actions-panel" aria-labelledby="user-actions-heading">
                <div>
                    <h2 id="user-actions-heading">Account Actions</h2>
                    <p>Manage whether this user can access CarePulse.</p>
                </div>
                <div class="admin-management-actions" aria-label="User account actions">
                    @if ($account->is_active)
                        <form method="POST" action="{{ route('admin.users.deactivate', $account->id) }}" data-confirm-action data-confirm-title="Deactivate this user?" data-confirm-message="This user will no longer be able to access CarePulse until their account is reactivated. Their existing health records and assessment results will be preserved." data-confirm-label="Deactivate Account" data-confirm-danger>
                            @csrf
                            @method('PATCH')
                            <button class="danger" type="submit">Deactivate Account</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.users.reactivate', $account->id) }}" data-confirm-action data-confirm-title="Reactivate this user?" data-confirm-message="This user will be able to sign in again using their existing credentials, subject to the normal email verification requirements." data-confirm-label="Reactivate Account">
                            @csrf
                            @method('PATCH')
                            <button class="button-secondary" type="submit">Reactivate Account</button>
                        </form>
                    @endif
                </div>
            </x-card>
            <x-confirmation-dialog />
        @endif
    </main>
    <x-footer />
</body>
</html>
