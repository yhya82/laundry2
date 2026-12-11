<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name', 'Laundry Manager') }}</title>
    {{-- Kept free of database calls (no branding settings) so it still
         renders when the error itself came from the database. --}}
    @vite(['resources/css/app.css'])
</head>
<body class="font-sans text-ink antialiased bg-[#eef1f6] dark:bg-bg">
    <div class="flex min-h-screen flex-col items-center justify-center px-4 py-6">
        <div class="w-full max-w-[25rem] overflow-hidden rounded-3xl bg-surface shadow-[0_20px_50px_rgba(11,30,63,0.14)]" data-error-card>
            <div class="relative flex flex-col items-center overflow-hidden bg-[#0b1e3f] px-6 pt-7 pb-11 text-center text-white">
                <svg class="pointer-events-none absolute left-1/2 top-0 -ml-[200px]" width="400" height="150" viewBox="0 0 400 150" fill="none" aria-hidden="true">
                    <circle cx="44" cy="34" r="14" stroke="rgba(255,255,255,.12)" stroke-width="2"/>
                    <circle cx="78" cy="78" r="6" stroke="rgba(255,255,255,.12)" stroke-width="2"/>
                    <circle cx="350" cy="30" r="9" stroke="rgba(255,255,255,.12)" stroke-width="2"/>
                    <circle cx="372" cy="80" r="17" stroke="rgba(255,255,255,.10)" stroke-width="2"/>
                    <path d="M0 112 C 60 98, 110 126, 200 114 S 330 98, 400 110 V150 H0 Z" fill="#1e3a6b" opacity=".55"/>
                </svg>
                <span class="relative flex h-14 w-14 items-center justify-center rounded-2xl bg-white text-[#0b1e3f] shadow-[0_0_0_5px_rgba(255,255,255,0.12)]">
                    <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="@yield('icon')"/></svg>
                </span>
                <div class="relative mt-3 font-mono text-sm font-bold tracking-widest text-[#9fb0cc]">@yield('code')</div>
                <svg class="pointer-events-none absolute inset-x-0 -bottom-px h-[26px] w-full" viewBox="0 0 400 26" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M0 14 C 70 0, 130 26, 200 12 S 330 0, 400 14 V26 H0 Z" class="fill-surface"/>
                </svg>
            </div>

            <div class="px-6 pt-3 pb-6 text-center">
                <h1 class="text-xl font-extrabold text-ink">@yield('title')</h1>
                <p class="mt-1 text-sm text-ink-muted">@yield('message')</p>
                <div class="mt-5 grid gap-2">
                    @yield('action')
                    <a href="javascript:history.back()" class="text-sm font-semibold text-ink-muted hover:text-ink">Go back</a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
