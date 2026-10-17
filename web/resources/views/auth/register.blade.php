@extends('layouts.auth')

@section('title', 'Create account')

@section('content')
    <h1>Create your account</h1>
    <p>Your account uses the system's shared Laravel user identity.</p>
    @if ($errors->any())
        <x-alert type="error" role="alert">{{ $errors->first() }}</x-alert>
    @endif
    <form method="POST" action="{{ route('register.store') }}">
        @csrf
        <x-field name="name" label="Name" :value="old('name')" required autocomplete="name" autofocus />
        <x-field name="email" label="Email" type="email" :value="old('email')" required autocomplete="email" />
        <x-field name="password" label="Password" type="password" required autocomplete="new-password" />
        <x-field name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" />
        <button type="submit">Create account</button>
    </form>
    <p>Already registered? <a href="{{ route('login') }}">Sign in</a>.</p>
@endsection
