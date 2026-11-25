{{--
    A user's initials on a colour picked from their id, so the same person
    always gets the same colour on every page.
--}}
@props(['user', 'size' => 'md'])
@php
    $palette = [
        'bg-sky-500/15 text-sky-600 ring-sky-500/30',
        'bg-violet-500/15 text-violet-600 ring-violet-500/30',
        'bg-emerald-500/15 text-emerald-600 ring-emerald-500/30',
        'bg-amber-500/15 text-amber-600 ring-amber-500/30',
        'bg-rose-500/15 text-rose-600 ring-rose-500/30',
        'bg-teal-500/15 text-teal-600 ring-teal-500/30',
        'bg-indigo-500/15 text-indigo-600 ring-indigo-500/30',
        'bg-orange-500/15 text-orange-600 ring-orange-500/30',
    ];
    $colour = $palette[$user->id % count($palette)];
    $words = preg_split('/\s+/', trim($user->name)) ?: [''];
    $initials = Str::upper(Str::substr($words[0], 0, 1).(count($words) > 1 ? Str::substr(end($words), 0, 1) : ''));
    $sizes = ['sm' => 'w-8 h-8 text-xs', 'md' => 'w-10 h-10 text-sm', 'lg' => 'w-16 h-16 text-xl'];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex flex-none items-center justify-center rounded-full font-bold ring-1 '.$colour.' '.($sizes[$size] ?? $sizes['md'])]) }} aria-hidden="true">{{ $initials }}</span>
