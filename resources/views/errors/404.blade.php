@extends('errors.layout')

@section('code', '404')
@section('title', 'Page not found')
@section('message', "It may have moved or been deleted.")
@section('icon', 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM20 20l-4-4M9 9l4 4M13 9l-4 4')
@section('action')
    <a href="{{ url('/dashboard') }}" class="flex h-11 items-center justify-center rounded-xl bg-[#0b1e3f] text-[15px] font-extrabold text-white hover:bg-[#13294f] dark:bg-accent">Go to dashboard</a>
@endsection
