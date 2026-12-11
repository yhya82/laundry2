@extends('errors.layout')

@section('code', '419')
@section('title', 'Page expired')
@section('message', "It was open too long. Sign in again.")
@section('icon', 'M12 7v5l3 2M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z')
@section('action')
    <a href="{{ url('/login') }}" class="flex h-11 items-center justify-center rounded-xl bg-[#0b1e3f] text-[15px] font-extrabold text-white hover:bg-[#13294f] dark:bg-accent">Sign in</a>
@endsection
