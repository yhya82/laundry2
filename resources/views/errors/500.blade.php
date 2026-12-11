@extends('errors.layout')

@section('code', '500')
@section('title', 'Something went wrong')
@section('message', "Try again in a moment.")
@section('icon', 'M12 8v5M12 16.5v.5M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z')
@section('action')
    <a href="javascript:location.reload()" class="flex h-11 items-center justify-center rounded-xl bg-[#0b1e3f] text-[15px] font-extrabold text-white hover:bg-[#13294f] dark:bg-accent">Try again</a>
@endsection
