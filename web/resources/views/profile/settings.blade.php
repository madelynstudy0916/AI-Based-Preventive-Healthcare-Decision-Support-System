<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $user->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title :title="$adminProfile ? 'Admin Profile' : 'Account Settings'" />
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated">
@if ($adminProfile)<x-admin-navigation />@else<x-app-navigation />@endif

<main class="profile-preferences profile-settings">
    <header class="page-header settings-page-header">
        <div class="eyebrow">{{ $adminProfile ? 'Administrator profile' : 'Account settings' }}</div>
        <h1>{{ $adminProfile ? 'Admin Profile' : 'Account Settings' }}</h1>
        <p>{{ $emailChangeAllowed ? 'Manage your account information, email address, and sign-in security.' : 'Manage your account information and sign-in security. Your email address is managed by Superadmin.' }}</p>
    </header>

    @if (session('status'))
        <p class="flash settings-global-status" role="status">{{ session('status') }}</p>
    @endif

    <div class="settings-stack">
        <section class="settings-card panel" aria-labelledby="account-information-heading">
            <div class="settings-card-header">
                <div>
                    <div class="settings-card-eyebrow">Your account</div>
                    <h2 id="account-information-heading">Account Information</h2>
                </div>
                <span class="settings-card-index" aria-hidden="true">01</span>
            </div>
            <p class="settings-card-description">The basic details connected to your CarePulse account.</p>

            <dl class="profile-details settings-details">
                <div>
                    <dt>Name</dt>
                    <dd>{{ $user->name }}</dd>
                </div>
                @if ($emailChangeAllowed)
                    <div>
                        <dt>Current email</dt>
                        <dd>{{ $user->email }}</dd>
                    </div>
                @endif
            </dl>
            <form class="settings-form settings-name-form" method="POST" action="{{ route($profileRoutePrefix.'name.update') }}">
                @csrf
                @method('PATCH')
                <div class="form-field">
                    <label for="profile-name">Name</label>
                    <input id="profile-name" name="name" type="text" value="{{ old('name', $user->name) }}" maxlength="255" required autocomplete="name" @if ($errors->getBag('nameUpdate')->has('name')) aria-invalid="true" @endif>
                    @error('name', 'nameUpdate')<span class="field-error" role="alert">{{ $message }}</span>@enderror
                </div>
                <button type="submit">Save name</button>
            </form>
        </section>

        <section class="settings-card panel" aria-labelledby="appearance-heading" data-theme-picker data-theme-update-url="{{ route($profileRoutePrefix.'theme.update') }}" data-current-theme="{{ $user->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
            <div class="settings-card-header">
                <div>
                    <div class="settings-card-eyebrow">Appearance</div>
                    <h2 id="appearance-heading">Theme</h2>
                </div>
                <span class="settings-card-index" aria-hidden="true">02</span>
            </div>
            <p class="settings-card-description">Choose how CarePulse looks. Your choice applies immediately and is saved to your account.</p>

            <fieldset class="theme-options" aria-describedby="theme-description" data-theme-options>
                <legend class="sr-only">Choose a CarePulse theme</legend>
                <p class="sr-only" id="theme-description">Select Light or Dark theme. The selected theme is saved automatically.</p>

                <label class="theme-option" data-theme-option-card>
                    <input type="radio" name="theme" value="light" @checked(($user->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE) === 'light') data-theme-option>
                    <span class="theme-option-preview theme-option-preview-light" aria-hidden="true">
                        <span class="theme-preview-toolbar"></span>
                        <span class="theme-preview-panel"><span></span><span></span><span></span></span>
                    </span>
                    <span class="theme-option-copy">
                        <span class="theme-option-title"><span aria-hidden="true">☀</span> Light</span>
                        <span class="theme-option-description">Soft white with green accents</span>
                    </span>
                    <span class="theme-option-check" aria-hidden="true">✓</span>
                </label>

                <label class="theme-option" data-theme-option-card>
                    <input type="radio" name="theme" value="dark" @checked(($user->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE) === 'dark') data-theme-option>
                    <span class="theme-option-preview theme-option-preview-dark" aria-hidden="true">
                        <span class="theme-preview-toolbar"></span>
                        <span class="theme-preview-panel"><span></span><span></span><span></span></span>
                    </span>
                    <span class="theme-option-copy">
                        <span class="theme-option-title"><span aria-hidden="true">☾</span> Dark</span>
                        <span class="theme-option-description">Deep navy with lime accents</span>
                    </span>
                    <span class="theme-option-check" aria-hidden="true">✓</span>
                </label>
            </fieldset>
            <p class="theme-feedback settings-theme-feedback" data-theme-feedback role="status" aria-live="polite" hidden></p>
        </section>

        <section class="settings-card panel" aria-labelledby="email-heading">
            <div class="settings-card-header">
                <div>
                    <div class="settings-card-eyebrow">Account access</div>
                    <h2 id="email-heading">{{ $emailChangeAllowed ? 'Change Email Address' : 'Email address' }}</h2>
                </div>
                <span class="settings-card-index" aria-hidden="true">03</span>
            </div>
            @if ($emailChangeAllowed)
                <p class="settings-card-description">Confirm your current password first. Your new address must be verified before you continue using CarePulse.</p>

                <div class="settings-flow">
                <div class="settings-step">
                    <div class="settings-step-marker" aria-hidden="true">1</div>
                    <div class="settings-step-content">
                        <h3>Confirm your password</h3>
                        <p class="settings-step-description">This is the password you use to sign in to CarePulse, not your email account password.</p>

                        <form class="settings-form" method="POST" action="{{ route($profileRoutePrefix.'email.confirm-password') }}">
                            @csrf

                            <div class="form-field">
                                <label for="email-change-password">Current CarePulse password</label>
                                <div class="password-input-wrap">
                                    <input
                                        id="email-change-password"
                                        name="password"
                                        type="password"
                                        required
                                        autocomplete="current-password"
                                        aria-describedby="email-password-description"
                                        @if ($errors->getBag('emailPassword')->has('password')) aria-invalid="true" @endif
                                    >
                                    <button
                                        class="password-visibility-toggle"
                                        type="button"
                                        aria-label="Show current CarePulse password"
                                        data-password-visibility-label="current CarePulse password"
                                        aria-controls="email-change-password"
                                        aria-pressed="false"
                                        data-password-visibility-toggle
                                    >
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"></path>
                                            <circle cx="12" cy="12" r="3"></circle>
                                            <path class="password-eye-slash" d="m3 3 18 18"></path>
                                        </svg>
                                    </button>
                                </div>
                                <span class="field-help" id="email-password-description">Confirmation unlocks email changes for five minutes.</span>
                                @error('password', 'emailPassword')
                                    <span class="field-error" role="alert">{{ $message }}</span>
                                @enderror
                            </div>

                            <button type="submit">{{ $emailChangeUnlocked ? 'Confirm password again' : 'Confirm password' }}</button>
                        </form>
                    </div>
                </div>

                <div class="settings-step settings-email-update {{ $emailChangeUnlocked ? 'is-unlocked' : 'is-locked' }}" aria-disabled="{{ $emailChangeUnlocked ? 'false' : 'true' }}">
                    <div class="settings-step-marker" aria-hidden="true">2</div>
                    <div class="settings-step-content">
                        <h3>Enter your new email</h3>

                        @if ($emailChangeUnlocked)
                            <p class="settings-success" role="status">
                                <span class="settings-success-icon" aria-hidden="true">✓</span>
                                Password confirmed. Email changes are unlocked for five minutes.
                            </p>
                        @else
                            <p class="settings-locked-message">
                                <span class="settings-lock-icon" aria-hidden="true">⌑</span>
                                This step is locked until your current password is confirmed.
                            </p>
                        @endif

                        <form class="settings-form" method="POST" action="{{ route($profileRoutePrefix.'email.update') }}">
                            @csrf
                            @method('PUT')

                            <div class="form-field">
                                <label for="email">New email address</label>
                                <input
                                    id="email"
                                    name="email"
                                    type="email"
                                    value="{{ old('email', $user->email) }}"
                                    maxlength="255"
                                    required
                                    autocomplete="email"
                                    aria-describedby="email-description"
                                    @disabled(! $emailChangeUnlocked)
                                >
                                @error('email', 'emailUpdate')
                                    <span class="field-error" role="alert">{{ $message }}</span>
                                @enderror
                                <span class="field-help" id="email-description">Check the address carefully and use an inbox you can access.</span>
                            </div>

                            <button type="submit" @disabled(! $emailChangeUnlocked)>Update email address</button>
                        </form>
                    </div>
                </div>
                </div>
            @else
                <p class="settings-card-description">Managed by Superadmin. Contact the Superadmin if your email address needs to be changed.</p>
                <dl class="profile-details settings-details">
                    <div>
                        <dt>Email address</dt>
                        <dd>{{ $user->email }}</dd>
                    </div>
                </dl>
            @endif
        </section>

        <section class="settings-card panel" aria-labelledby="password-heading">
            <div class="settings-card-header">
                <div>
                    <div class="settings-card-eyebrow">Sign-in security</div>
                    <h2 id="password-heading">Change Password</h2>
                </div>
                <span class="settings-card-index" aria-hidden="true">04</span>
            </div>
            <p class="settings-card-description">Choose a strong password you do not use elsewhere. Your current password is required to make this change.</p>

            @php($passwordUpdateErrors = $errors->getBag('passwordUpdate'))
            <form class="settings-form settings-password-form" method="POST" action="{{ route($passwordRouteName) }}" data-password-change-form>
                @csrf
                @method('PUT')

                <div
                    class="password-error-summary"
                    data-password-error-summary
                    data-focus-on-load="{{ $passwordUpdateErrors->any() ? 'true' : 'false' }}"
                    tabindex="-1"
                    role="region"
                    aria-labelledby="password-error-summary-title"
                    @if (! $passwordUpdateErrors->any()) hidden @endif
                >
                    <span class="password-error-summary-icon" aria-hidden="true">!</span>
                    <div class="password-error-summary-content">
                        <h3 id="password-error-summary-title">Please review your password</h3>
                        <ul data-password-error-summary-list>
                            @foreach (collect($passwordUpdateErrors->all())->unique() as $message)
                                <li
                                    data-password-server-error
                                    @if ($message === 'Your new password must be different from your current password.') data-password-reuse-error @endif
                                >{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>

                <div class="settings-flow">
                    <div class="settings-step">
                        <div class="settings-step-marker" aria-hidden="true">1</div>
                        <div class="settings-step-content">
                            <h3>Confirm your current password</h3>
                            <p class="settings-step-description">This is the password you currently use to sign in to CarePulse.</p>

                            <div class="form-field">
                                <label for="current_password">Current CarePulse password</label>
                                <div class="password-input-wrap">
                                    <input
                                        id="current_password"
                                        name="current_password"
                                        type="password"
                                        required
                                        autocomplete="current-password"
                                        data-current-password-for="new_password"
                                        @if ($errors->getBag('passwordUpdate')->has('current_password')) aria-invalid="true" aria-describedby="current-password-error" @endif
                                    >
                                    <button
                                        class="password-visibility-toggle"
                                        type="button"
                                        aria-label="Show current password"
                                        data-password-visibility-label="current password"
                                        aria-controls="current_password"
                                        aria-pressed="false"
                                        data-password-visibility-toggle
                                    >
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"></path>
                                            <circle cx="12" cy="12" r="3"></circle>
                                            <path class="password-eye-slash" d="m3 3 18 18"></path>
                                        </svg>
                                    </button>
                                </div>
                                @error('current_password', 'passwordUpdate')
                                    <span class="field-error" id="current-password-error" data-password-server-error role="alert">{{ $message }}</span>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <div class="settings-step">
                        <div class="settings-step-marker" aria-hidden="true">2</div>
                        <div class="settings-step-content">
                            <h3>Create your new password</h3>

                            <div class="settings-password-grid">
                                <div class="form-field">
                                    <label for="new_password">New password</label>
                                    <div class="password-input-wrap">
                                        <input
                                            id="new_password"
                                            name="password"
                                            type="password"
                                            required
                                            autocomplete="new-password"
                                            data-password-policy
                                            @if ($errors->getBag('passwordUpdate')->has('password')) aria-invalid="true" aria-describedby="password-error" @endif
                                        >
                                        <button
                                            class="password-visibility-toggle"
                                            type="button"
                                            aria-label="Show new password"
                                            data-password-visibility-label="new password"
                                            aria-controls="new_password"
                                            aria-pressed="false"
                                            data-password-visibility-toggle
                                        >
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"></path>
                                                <circle cx="12" cy="12" r="3"></circle>
                                                <path class="password-eye-slash" d="m3 3 18 18"></path>
                                            </svg>
                                        </button>
                                    </div>
                                    @error('password', 'passwordUpdate')
                                        <span
                                            class="field-error"
                                            id="password-error"
                                            data-password-server-error
                                            @if ($message === 'Your new password must be different from your current password.') data-password-reuse-error @endif
                                            role="alert"
                                        >{{ $message }}</span>
                                    @enderror
                                    <p
                                        class="password-validation-error"
                                        id="password-current-equality"
                                        data-password-equality-message-for="new_password"
                                        role="status"
                                        aria-live="polite"
                                        aria-atomic="true"
                                        hidden
                                    >Your new password must be different from your current password.</p>
                                </div>

                                <div class="form-field">
                                    <label for="password_confirmation">Confirm new password</label>
                                    <div class="password-input-wrap">
                                        <input
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            type="password"
                                            required
                                            autocomplete="new-password"
                                            data-password-confirmation-for="new_password"
                                            data-password-mismatch-message-id="password-confirmation-mismatch"
                                        >
                                        <button
                                            class="password-visibility-toggle"
                                            type="button"
                                            aria-label="Show confirm new password"
                                            data-password-visibility-label="confirm new password"
                                            aria-controls="password_confirmation"
                                            aria-pressed="false"
                                            data-password-visibility-toggle
                                        >
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"></path>
                                                <circle cx="12" cy="12" r="3"></circle>
                                                <path class="password-eye-slash" d="m3 3 18 18"></path>
                                            </svg>
                                        </button>
                                    </div>
                                    <p class="password-validation-error password-confirmation-message" id="password-confirmation-mismatch" role="status" aria-live="polite" aria-atomic="true" hidden>Your password confirmation does not match.</p>
                                </div>
                            </div>

                            <div class="password-policy settings-password-policy" data-password-checklist aria-label="Password requirements">
                                <p class="password-policy-title">Password requirements</p>
                                <div class="password-progress-track" role="progressbar" aria-label="Password requirements progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-password-progress>
                                    <div class="password-progress-fill" data-password-progress-fill></div>
                                </div>
                                <p class="password-progress-text" aria-live="polite" data-password-progress-text>0 of 5 requirements met — 0%</p>
                                <ul class="password-requirements">
                                    <li data-password-requirement="length" data-met="false"><span class="password-requirement-icon" data-password-requirement-icon aria-hidden="true">✕</span><span>At least 8 characters</span><span class="password-requirement-status" data-password-requirement-status>Not met</span></li>
                                    <li data-password-requirement="lowercase" data-met="false"><span class="password-requirement-icon" data-password-requirement-icon aria-hidden="true">✕</span><span>One lowercase letter</span><span class="password-requirement-status" data-password-requirement-status>Not met</span></li>
                                    <li data-password-requirement="uppercase" data-met="false"><span class="password-requirement-icon" data-password-requirement-icon aria-hidden="true">✕</span><span>One uppercase letter</span><span class="password-requirement-status" data-password-requirement-status>Not met</span></li>
                                    <li data-password-requirement="number" data-met="false"><span class="password-requirement-icon" data-password-requirement-icon aria-hidden="true">✕</span><span>One number</span><span class="password-requirement-status" data-password-requirement-status>Not met</span></li>
                                    <li data-password-requirement="special" data-met="false"><span class="password-requirement-icon" data-password-requirement-icon aria-hidden="true">✕</span><span>One ASCII symbol</span><span class="password-requirement-status" data-password-requirement-status>Not met</span></li>
                                </ul>
                            </div>

                            <div class="settings-form-actions">
                                <button type="submit">Change password</button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </section>
    </div>

    @unless ($adminProfile)
        <section class="settings-card panel settings-delete-account" aria-labelledby="delete-account-heading">
            <div class="settings-card-header">
                <div>
                    <div class="settings-card-eyebrow">Account management</div>
                    <h2 id="delete-account-heading">Delete Account</h2>
                </div>
                <span class="settings-card-index" aria-hidden="true">05</span>
            </div>
            <p class="settings-card-description">Permanently delete your CarePulse account and its associated personal health information.</p>

            <div class="settings-delete-warning" role="note" aria-labelledby="delete-warning-heading">
                <h3 id="delete-warning-heading">Permanent account removal</h3>
                <p>Your profile, health records, prediction history, recommendations, reports and other associated personal data will be permanently removed.</p>
            </div>

            <button class="settings-danger-button" type="button" data-account-delete-open aria-haspopup="dialog" aria-controls="account-delete-dialog">Delete My Account</button>
        </section>

        <dialog class="account-delete-dialog" id="account-delete-dialog" aria-labelledby="account-delete-title" aria-describedby="account-delete-warning" data-account-delete-dialog @if ($errors->getBag('accountDeletion')->any()) data-open-on-load @endif>
            <div class="account-delete-dialog-content">
                <header class="account-delete-dialog-header">
                    <span class="account-delete-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 3.5 21 20H3L12 3.5Z"></path>
                            <path d="M12 9v5"></path>
                            <path d="M12 17.5h.01"></path>
                        </svg>
                    </span>
                    <h2 id="account-delete-title">Delete your account?</h2>
                    <p class="account-delete-subtitle">This action is permanent and cannot be undone.</p>
                </header>
                <p id="account-delete-warning" class="account-delete-warning-message">Your account and associated personal health information will be deleted.</p>

                @error('account', 'accountDeletion')
                    <p class="field-error" role="alert">{{ $message }}</p>
                @enderror

                <form method="POST" action="{{ route('profile.settings.account.destroy') }}" data-account-delete-form>
                    @csrf
                    @method('DELETE')
                    <div class="form-field">
                        <label for="delete-account-password">Current CarePulse password</label>
                        <input id="delete-account-password" name="current_password" type="password" required autocomplete="current-password" data-account-delete-password @if ($errors->getBag('accountDeletion')->has('current_password')) aria-invalid="true" @endif>
                        @error('current_password', 'accountDeletion')<span class="field-error" role="alert">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-field">
                        <label for="delete-account-confirmation">Type <strong>DELETE</strong> to confirm</label>
                        <input id="delete-account-confirmation" name="confirmation" type="text" required autocomplete="off" autocapitalize="off" spellcheck="false" aria-describedby="delete-account-confirmation-help" data-account-delete-confirmation @if ($errors->getBag('accountDeletion')->has('confirmation')) aria-invalid="true" @endif>
                        <span class="field-help" id="delete-account-confirmation-help">Enter DELETE in uppercase.</span>
                        @error('confirmation', 'accountDeletion')<span class="field-error" role="alert">{{ $message }}</span>@enderror
                    </div>
                    <div class="account-delete-actions">
                        <button class="account-delete-cancel" type="button" data-account-delete-cancel>Cancel</button>
                        <button class="settings-danger-button" type="submit" disabled data-account-delete-submit data-loading-label="Deleting account">Delete Account</button>
                    </div>
                </form>
            </div>
        </dialog>
    @endunless
</main>
<x-footer />
</body>
</html>
