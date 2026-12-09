{{--
    A small summary tile (customer profile's Orders / Payments tabs): coloured
    icon square, label, value and a one-line note. tone: blue | amber |
    critical | success | navy. highlight tints the whole tile in its tone --
    used when the tile is flagging something (money owed, refunds).
--}}
@props(['label', 'value', 'sub' => null, 'icon' => 'chart', 'tone' => 'blue', 'highlight' => false])

@php
    $tones = [
        'blue' => ['icon' => 'bg-accent-soft text-accent-ink', 'tile' => 'border-accent-soft bg-accent-soft', 'value' => 'text-accent-ink'],
        'amber' => ['icon' => 'bg-amber-100 text-amber-700', 'tile' => 'border-amber-200 bg-amber-50 dark:border-line dark:bg-surface', 'value' => 'text-amber-700'],
        'critical' => ['icon' => 'bg-critical-soft text-critical', 'tile' => 'border-red-200 bg-red-50 dark:border-critical dark:bg-critical-soft', 'value' => 'text-critical'],
        'success' => ['icon' => 'bg-success-soft text-success', 'tile' => 'border-success-soft bg-success-soft', 'value' => 'text-success'],
        'navy' => ['icon' => 'bg-[#0b1e3f] text-white', 'tile' => 'border-line bg-surface', 'value' => 'text-ink'],
    ];
    $t = $tones[$tone] ?? $tones['blue'];
@endphp

<div {{ $attributes->merge(['class' => 'flex items-center gap-3 rounded-2xl border px-4 py-3.5 shadow-sm min-w-0 '.($highlight ? $t['tile'] : 'border-line bg-surface')]) }}>
    <span class="w-10 h-10 rounded-xl flex items-center justify-center flex-none {{ $highlight && $tone !== 'navy' ? 'bg-surface '.explode(' ', $t['icon'])[1] : $t['icon'] }}">
        <x-nav-icon :name="$icon" class="w-5 h-5" />
    </span>
    <div class="min-w-0">
        <div class="text-xs font-bold {{ $highlight ? $t['value'] : 'text-ink-muted' }}">{{ $label }}</div>
        <div class="text-xl font-extrabold tabular-nums truncate {{ $highlight ? $t['value'] : 'text-ink' }}">{{ $value }}</div>
        @if ($sub)
            <div class="text-xs text-ink-muted truncate">{{ $sub }}</div>
        @endif
    </div>
</div>
