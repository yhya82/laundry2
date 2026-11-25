{{-- Active (green, with a live dot) or Inactive (grey). --}}
@props(['active'])
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 font-mono text-xs font-semibold px-2 py-0.5 rounded-full ring-1 '.($active ? 'bg-emerald-500/10 text-emerald-600 ring-emerald-500/25' : 'bg-slate-500/10 text-slate-500 ring-slate-500/25')]) }}>
    <span class="relative flex w-1.5 h-1.5">
        @if ($active)
            <span class="absolute inline-flex h-full w-full rounded-full bg-emerald-500 opacity-60 animate-ping"></span>
        @endif
        <span class="relative inline-flex w-1.5 h-1.5 rounded-full {{ $active ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
    </span>
    {{ $active ? 'Active' : 'Inactive' }}
</span>
