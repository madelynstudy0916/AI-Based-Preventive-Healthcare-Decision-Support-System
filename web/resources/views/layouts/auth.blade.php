<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}" @hasSection('auth-mode') class="auth-page-shell" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title :title="trim($__env->yieldContent('title', 'CarePulse'))" />
    @include('layouts.partials.assets')
</head>
<body>
    @hasSection('auth-mode')
        <main class="auth-page auth-page--@yield('auth-mode')" id="main-content" data-auth-page data-auth-mode="@yield('auth-mode')">
            <aside class="auth-brand-panel">
                <div class="auth-brand-copy">
                    <x-brand-link />
                    <p class="auth-brand-eyebrow">Preventive care, made personal</p>
                    <h2>A clearer picture of your health starts here.</h2>
                    <p>Bring your health information together and take your next step with confidence.</p>
                </div>
                <span class="auth-brand-orb auth-brand-orb--one" aria-hidden="true"></span>
                <span class="auth-brand-orb auth-brand-orb--two" aria-hidden="true"></span>
                <span class="auth-brand-orb auth-brand-orb--three" aria-hidden="true"></span>
                <svg class="auth-ecg-line" viewBox="0 0 640 100" fill="none" aria-hidden="true">
                    <path d="M0 54h155l28-1 20-30 25 58 26-75 29 62 18-14h68l16 1h255" />
                </svg>
                <p class="auth-brand-note">Thoughtful insights for a healthier you.</p>
            </aside>
            <section class="auth-content" aria-label="Account access">
                <div class="auth-form-frame auth-form-frame--@yield('auth-mode')">
                    @yield('content')
                </div>
            </section>
        </main>
    @else
        <main class="auth-shell card" id="main-content">
            <x-brand-link />
            @yield('content')
        </main>
    @endif
    <x-footer />
</body>
</html>
