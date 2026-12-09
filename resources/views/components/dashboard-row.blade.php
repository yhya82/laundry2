{{--
    A dashboard row's header: coloured icon, title, one-line description and
    a rule running to the edge. tone: blue | navy | amber | critical | success.
    Also used for the customer profile's rows.
--}}
@props(['title', 'subtitle' => null, 'icon' => 'chart', 'tone' => 'blue', 'id' => null])

@php
    $toneClass = [
        'blue' => 'bg-accent text-white',
        'navy' => 'bg-[#0b1e3f] text-white',
        'amber' => 'bg-amber-600 text-white',
        'critical' => 'bg-critical text-white',
        'success' => 'bg-success text-white',
    ][$tone] ?? 'bg-accent text-white';
@endphp

<div class="flex items-center gap-2.5 pt-1" data-dashboard-row>
    <span class="w-7 h-7 rounded-lg flex items-center justify-center flex-none {{ $toneClass }}">
        <x-nav-icon :name="$icon" class="w-4 h-4" />
    </span>
    <h2 @if ($id) id="{{ $id }}" @endif class="text-lg font-extrabold text-ink">{{ $title }}</h2>
    @if ($subtitle)
        <span class="hidden sm:inline text-sm text-ink-muted">{{ $subtitle }}</span>
    @endif
    <span class="flex-1 h-px bg-line" aria-hidden="true"></span>
</div>
