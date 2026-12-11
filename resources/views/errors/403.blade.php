@extends('errors.layout')

@section('code', '403')
@section('title', 'No access')
@section('message', "Your role can't open this page.")
@section('icon', 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6zM9 12h6')
@section('action')
    <a href="{{ url('/dashboard') }}" class="flex h-11 items-center justify-center rounded-xl bg-[#0b1e3f] text-[15px] font-extrabold text-white hover:bg-[#13294f] dark:bg-accent">Go to dashboard</a>
@endsection
