@extends('creopse::account.layout')

@section('title', __('creopse::auth.password_reset'))

@section('content')
    @if($done)
        <p>{{ __('creopse::auth.password_reset_done') }}</p>
        <a href="{{ url('/') }}">{{ __('creopse::auth.back_to_site') }}</a>
    @else
        <form method="post" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            @foreach($errors->all() as $error)
                <p class="error" role="alert">{{ $error }}</p>
            @endforeach

            <label>
                {{ __('creopse::auth.email_address') }}
                <input type="email" name="email" required autocomplete="username" value="{{ old('email', $email) }}">
            </label>
            <label>
                {{ __('creopse::auth.new_password') }}
                <input type="password" name="password" required minlength="8" autocomplete="new-password">
            </label>
            <label>
                {{ __('creopse::auth.confirm_password') }}
                <input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password">
            </label>
            <button type="submit">{{ __('creopse::auth.reset_password') }}</button>
        </form>
    @endif
@endsection
