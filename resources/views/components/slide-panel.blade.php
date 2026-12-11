@props(['name', 'title', 'errorFields' => [], 'open' => null, 'wide' => false, 'subtitle' => null, 'icon' => null])

<div
    x-data="{ open: @js($open ?? collect($errorFields)->contains(fn ($f) => $errors->has($f))) }"
    x-on:open-panel.window="$event.detail === '{{ $name }}' && (open = true)"
    x-on:close-panel.window="$event.detail === '{{ $name }}' && (open = false)"
    x-on:keydown.escape.window="open = false"
>
    <div
        x-show="open" x-cloak
        class="fixed inset-0 z-40 bg-[#0b1e3f]/40 backdrop-blur-[2px]"
        x-transition.opacity
        @click="open = false"
    ></div>

    <div
        x-show="open" x-cloak
        role="dialog" aria-modal="true" aria-label="{{ $title }}"
        class="fixed inset-y-0 right-0 z-50 w-full {{ $wide ? 'sm:w-[35rem]' : 'sm:w-96' }} bg-surface shadow-2xl flex flex-col"
        x-transition:enter="transition ease-out duration-300"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-200"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        data-slide-panel="{{ $name }}"
    >
        <div class="flex flex-none items-center gap-3 bg-[#0b1e3f] px-5 py-4 text-white">
            @if ($icon)
                <span class="flex h-10 w-10 flex-none items-center justify-center rounded-xl bg-white/10"><x-nav-icon :name="$icon" class="h-5 w-5" /></span>
            @endif
            <div class="min-w-0 flex-1">
                <h3 class="truncate text-base font-extrabold">{{ $title }}</h3>
                @if ($subtitle)
                    <p class="truncate text-sm text-[#c7d2e5]">{{ $subtitle }}</p>
                @endif
            </div>
            <button type="button" @click="open = false" class="flex h-8 w-8 flex-none items-center justify-center rounded-lg bg-white/10 hover:bg-white/20" aria-label="Close">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
        </div>
        <div class="flex-1 overflow-y-auto p-5">
            {{ $slot }}
        </div>
        @isset($footer)
            <div class="flex flex-none gap-2 border-t border-line bg-surface px-5 py-4">
                {{ $footer }}
            </div>
        @endisset
    </div>
</div>
