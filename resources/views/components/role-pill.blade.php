{{-- A role name in its own colour: Admin violet, Laundry sky, any other role amber. --}}
@props(['role'])
@php
    $name = is_string($role) ? $role : $role->name;
    $colour = match ($name) {
        'Admin' => 'bg-violet-500/10 text-violet-600 ring-violet-500/25',
        'Laundry' => 'bg-sky-500/10 text-sky-600 ring-sky-500/25',
        default => 'bg-amber-500/10 text-amber-600 ring-amber-500/25',
    };
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 font-mono text-xs font-semibold px-2 py-0.5 rounded-full ring-1 '.$colour]) }}>
    @if ($name === 'Admin')
        <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.04A11.96 11.96 0 0 1 3.6 6 12 12 0 0 0 3 9.75c0 5.59 3.82 10.29 9 11.62 5.18-1.33 9-6.03 9-11.62 0-1.31-.21-2.57-.6-3.75h-.15c-3.2 0-6.1-1.25-8.25-3.29Z" /></svg>
    @endif
    {{ $name }}
</span>
