@extends('layouts.auth')

@section('title', 'Sign in')
@section('auth-mode', 'login')

@section('content')
    <h1>Sign in</h1>
    <p>Sign in to view your health records and submit an estimate.</p>
    @if ($errors->any())
        <x-alert type="error" role="alert">{{ $errors->first() }}</x-alert>
    @endif
    <form method="POST" action="{{ route('login.store') }}">
        @csrf
        <x-field name="email" label="Email" type="email" :value="old('email')" required autocomplete="email" autofocus />
        <x-field name="password" label="Password" type="password" required autocomplete="current-password" :show-password-toggle="true" />
        <p><a href="{{ route('password.request') }}" data-auth-transition-link>Forgot your password?</a></p>
        <label class="remember-row" for="remember">
            <input id="remember" name="remember" type="checkbox" value="1">
            Remember me
        </label>
        <button type="submit">Sign in</button>
    </form>
    <p>New here? <a href="{{ route('register') }}" data-auth-transition-link>Create an account</a>.</p>
@endsection
