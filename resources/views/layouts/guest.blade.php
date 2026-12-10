<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laundry Manager') }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    @php
        $businessName = \App\Models\Setting::get('branding.business_name', config('app.name'));
        $logoUrl = \App\Support\MediaUrl::temporary(\App\Models\Setting::get('branding.logo_path'));
    @endphp
    <body class="font-sans text-ink antialiased bg-[#eef1f6] dark:bg-bg">
        {{-- Centred on the screen, and kept short so it fits without scrolling. --}}
        <div class="min-h-screen flex flex-col items-center justify-center px-4 py-6">
            <div class="w-full max-w-[25rem] overflow-hidden rounded-3xl bg-surface shadow-[0_20px_50px_rgba(11,30,63,0.14)]" data-guest-card>

                {{-- Navy top: logo, shop name, a line under it; soap bubbles and a
                     water line drawn behind, and a wavy edge into the form. --}}
                <div class="relative flex flex-col items-center overflow-hidden bg-[#0b1e3f] px-6 pt-6 pb-10 text-center text-white" data-guest-header>
                    <svg class="pointer-events-none absolute left-1/2 top-0 -ml-[200px]" width="400" height="150" viewBox="0 0 400 150" fill="none" aria-hidden="true">
                        <circle cx="44" cy="34" r="14" stroke="rgba(255,255,255,.12)" stroke-width="2"/>
                        <circle cx="78" cy="78" r="6" stroke="rgba(255,255,255,.12)" stroke-width="2"/>
                        <circle cx="22" cy="98" r="4" fill="rgba(255,255,255,.10)"/>
                        <circle cx="350" cy="30" r="9" stroke="rgba(255,255,255,.12)" stroke-width="2"/>
                        <circle cx="372" cy="80" r="17" stroke="rgba(255,255,255,.10)" stroke-width="2"/>
                        <circle cx="318" cy="66" r="4" fill="rgba(255,255,255,.12)"/>
                        <circle cx="300" cy="22" r="3" fill="rgba(255,255,255,.12)"/>
                        <path d="M0 112 C 60 98, 110 126, 200 114 S 330 98, 400 110 V150 H0 Z" fill="#1e3a6b" opacity=".55"/>
                    </svg>

                    @if ($logoUrl)
                        <img src="{{ $logoUrl }}" alt="" class="relative h-[52px] w-[52px] rounded-2xl bg-white object-cover shadow-[0_0_0_5px_rgba(255,255,255,0.12)]">
                    @else
                        <span class="relative flex h-[52px] w-[52px] items-center justify-center rounded-2xl bg-white text-[22px] font-extrabold text-[#0b1e3f] shadow-[0_0_0_5px_rgba(255,255,255,0.12)]">
                            {{ Str::substr($businessName, 0, 1) }}
                        </span>
                    @endif
                    <div class="relative mt-2.5 text-lg font-extrabold tracking-tight">{{ $businessName }}</div>
                    <div class="relative mt-0.5 text-[13px] text-[#9fb0cc]">{{ $subtitle ?? 'Welcome back' }}</div>

                    <svg class="pointer-events-none absolute inset-x-0 -bottom-px h-[26px] w-full" viewBox="0 0 400 26" preserveAspectRatio="none" aria-hidden="true">
                        <path d="M0 14 C 70 0, 130 26, 200 12 S 330 0, 400 14 V26 H0 Z" class="fill-surface"/>
                    </svg>
                </div>

                <div class="px-6 pt-3 pb-5">
                    {{ $slot }}
                </div>
            </div>
        </div>

        {{-- Alpine ships with Livewire (see resources/js/app.js), so guest pages
             need these too -- without them nothing interactive works here:
             the password show/hide eye, the live password checklist on the
             reset and "Choose a new password" screens, x-cloak. --}}
        @livewireScripts
    </body>
</html>
