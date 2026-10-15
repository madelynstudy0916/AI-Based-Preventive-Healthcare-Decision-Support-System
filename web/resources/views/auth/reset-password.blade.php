@extends('layouts.auth')

@section('title', 'Choose a new password')

@section('content')
    <h1>Choose a new password</h1>
    <p>Use a new password to regain access to your CarePulse account.</p>
    @if ($errors->any())
        <x-alert type="error" role="alert">{{ $errors->first() }}</x-alert>
    @endif
    <form method="POST" action="{{ route('password.store') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field name="email" label="Email" type="email" :value="old('email', $email)" required autocomplete="email" />
        <x-field name="password" label="New password" type="password" required autocomplete="new-password" />
        <x-field name="password_confirmation" label="Confirm new password" type="password" required autocomplete="new-password" />
        <button type="submit">Reset password</button>
    </form>
@endsection
