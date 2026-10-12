<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create account | {{ config('app.name', 'Laravel') }}</title>
    <style>
        body { margin: 0; padding: 32px 16px; background: #f2f7f4; color: #18332d; font-family: system-ui, sans-serif; }
        main { max-width: 440px; margin: 8vh auto; padding: 28px; border: 1px solid #dce9e2; border-radius: 16px; background: #fff; }
        h1 { margin: 0 0 8px; } p { color: #62766e; line-height: 1.5; }
        label { display: block; margin: 18px 0 6px; font-weight: 650; }
        input { width: 100%; box-sizing: border-box; height: 44px; padding: 0 10px; border: 1px solid #cbdad2; border-radius: 8px; font: inherit; }
        button { margin-top: 22px; width: 100%; height: 46px; border: 0; border-radius: 8px; background: #18704f; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        a { color: #18704f; } .error { color: #a33f3f; font-size: .9rem; }
    </style>
</head>
<body>
<main>
    <h1>Create your account</h1>
    <p>Your account uses the system's shared Laravel user identity.</p>
    @if ($errors->any())
        <p class="error" role="alert">{{ $errors->first() }}</p>
    @endif
    <form method="POST" action="{{ route('register.store') }}">
        @csrf
        <label for="name">Name</label>
        <input id="name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" required autofocus>
        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required>
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required>
        <label for="password_confirmation">Confirm password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        <button type="submit">Create account</button>
    </form>
    <p>Already registered? <a href="{{ route('login') }}">Sign in</a>.</p>
</main>
</body>
</html>
