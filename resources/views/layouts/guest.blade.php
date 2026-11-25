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
    <body class="font-sans text-ink antialiased bg-bg">
        {{-- Anchored near the top (not vertically centred), so an error message
             appearing above the form makes the card grow DOWNWARD instead of
             shifting the logo and fields up the page. --}}
        <div class="min-h-screen flex flex-col items-center justify-start px-4 pt-[10vh] sm:pt-[14vh] pb-12">
            <div class="w-full max-w-sm">
                <div class="flex flex-col items-center gap-2 mb-8">
                    @if ($logoUrl = \App\Support\MediaUrl::temporary(\App\Models\Setting::get('branding.logo_path')))
                        <img src="{{ $logoUrl }}" alt="" class="w-14 h-14 rounded-lg object-cover">
                    @else
                        <div class="w-14 h-14 rounded-lg bg-accent-soft text-accent-ink flex items-center justify-center text-2xl font-bold">
                            {{ Str::substr(\App\Models\Setting::get('branding.business_name', config('app.name')), 0, 1) }}
                        </div>
                    @endif
                    <div class="text-lg font-bold text-ink">{{ \App\Models\Setting::get('branding.business_name', config('app.name')) }}</div>
                    <div class="text-sm text-ink-muted">Welcome back</div>
                </div>

                <div class="bg-surface border border-line rounded-2xl shadow-sm px-7 py-8">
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
