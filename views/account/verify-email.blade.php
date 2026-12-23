@extends('creopse::account.layout')

@section('title', $title)

@section('content')
    <p>{{ $text }}</p>
    <a href="{{ url('/') }}">{{ __('creopse::auth.back_to_site') }}</a>
@endsection
