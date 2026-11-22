<x-card class="admin-management-form-card">
    @if ($admin)
        <header class="admin-edit-form-heading">
            <h2>Account Information</h2>
            <p>Update the administrator’s basic account details.</p>
        </header>
    @endif
    <form class="admin-management-form" method="POST" action="{{ $action }}">
        @csrf
        @if ($method !== 'POST')@method($method)@endif
        <x-field name="name" label="Name" :value="$admin?->name" required autocomplete="name" />
        <x-field name="email" label="Email" type="email" :value="$admin?->email" required autocomplete="email" />
        @if (! $admin)
            <x-field name="password" label="Password" type="password" required autocomplete="new-password" data-password-policy :show-password-toggle="true" />
            @include('components.password-requirements')
            <x-field name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" data-password-confirmation-for="password" data-password-mismatch-message-id="password-confirmation-mismatch" :show-password-toggle="true" />
            <p class="field-error password-confirmation-message" id="password-confirmation-mismatch" role="status" aria-live="polite" hidden>Your password confirmation does not match.</p>
        @endif
        <div class="admin-management-actions">
            <button type="submit">{{ $admin ? 'Save changes' : 'Create Admin' }}</button>
            <a class="button secondary" href="{{ route('admin.admins.index') }}">Cancel</a>
        </div>
    </form>
</x-card>
