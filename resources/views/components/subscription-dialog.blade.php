@props([
    'panelName',
    'title',
    'customer',
    'packages',
    'action',
    'method' => 'POST',
    'open' => false,
    'chip' => null,
    'startLabel' => 'Starts',
    'startsOn' => null,
    'currentPackageId' => null,
    'packageId' => null,
    'collectionsPerMonth' => null,
    'maxClothes' => null,
    'collectionType' => 'scheduled',
    'submitLabel',
    'submitIcon' => 'check',
    'paidNote' => false,
])

@php
    // Shared two-panel pop-up for New / Edit / Renew subscription. The form
    // posts the same fields the old pop-ups did (subscription_package_id,
    // collections_per_month, max_clothes_per_cycle, collection_type); only
    // the controls changed: package cards, Set dates / Visit bundle tiles,
    // 1-4 buttons and a clothes stepper.
    $startsOn = ($startsOn ?? now())->copy()->startOfDay();
    $initials = collect(preg_split('/\s+/', trim((string) $customer->full_name)))
        ->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $tones = [
        ['bg-blue-50 dark:bg-blue-500/15', 'text-blue-900 dark:text-blue-200'],
        ['bg-emerald-50 dark:bg-emerald-500/15', 'text-emerald-900 dark:text-emerald-200'],
        ['bg-orange-50 dark:bg-orange-500/15', 'text-orange-900 dark:text-orange-200'],
        ['bg-violet-50 dark:bg-violet-500/15', 'text-violet-900 dark:text-violet-200'],
    ];
    $selectedPackage = old('subscription_package_id', $packageId);
    $selectedType = old('collection_type', $collectionType ?: 'scheduled');
    $fieldId = preg_replace('/[^a-z0-9]+/i', '_', $panelName);
@endphp

<div
    x-data="{
        open: @js((bool) $open),
        packages: {{ Js::from($packages->mapWithKeys(fn ($p) => [$p->id => [
            'count' => (int) $p->collections_per_month,
            'clothes' => (int) $p->max_clothes_per_cycle,
            'price' => number_format((float) $p->monthly_price, 2),
        ]])) }},
        pkg: @js($selectedPackage === null ? '' : (string) $selectedPackage),
        current: @js($currentPackageId === null ? null : (string) $currentPackageId),
        count: @js((int) old('collections_per_month', $collectionsPerMonth ?? 1)),
        clothes: @js((int) old('max_clothes_per_cycle', $maxClothes ?? 1)),
        type: @js($selectedType),
        start: @js($startsOn->toDateString()),
        pick(id) {
            this.pkg = String(id);
            const p = this.packages[id];
            if (p) { this.count = p.count; this.clothes = p.clothes; }
        },
        get price() { return this.packages[this.pkg]?.price ?? '—'; },
        get ends() {
            if (this.type === 'non_scheduled') return 'No expiry';
            const [y, m, d] = this.start.split('-').map(Number);
            const s = new Date(y, m - 1, d);
            const last = new Date(y, m + 1, 0).getDate();
            const span = new Date(y, m, Math.min(d, last));
            const days = Math.round((span - s) / 86400000);
            const step = Math.max(1, Math.floor(days / Math.max(1, this.count)));
            const end = new Date(y, m - 1, d + step * (Math.max(1, this.count) - 1));
            return end.toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
        },
    }"
    x-on:open-panel.window="$event.detail === '{{ $panelName }}' && (open = true)"
    x-on:close-panel.window="$event.detail === '{{ $panelName }}' && (open = false)"
    x-on:keydown.escape.window="open = false"
    data-subscription-dialog="{{ $panelName }}"
>
    <div
        x-show="open" x-cloak
        class="fixed inset-0 z-40 flex items-center justify-center bg-[#0b1e3f]/50 p-4 backdrop-blur-sm"
        x-transition.opacity
        @click.self="open = false"
    >
        <div
            role="dialog" aria-modal="true" aria-label="{{ $title }}"
            class="flex max-h-[calc(100vh-2rem)] w-full max-w-[820px] flex-col overflow-hidden rounded-3xl bg-surface shadow-2xl sm:flex-row"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
        >
            {{-- Navy side: who, when, how much --}}
            <aside class="relative flex flex-none flex-col gap-4 overflow-hidden bg-[#0b1e3f] px-5 py-5 text-white sm:w-[250px] sm:py-6">
                <svg class="pointer-events-none absolute bottom-0 left-0 opacity-15" width="250" height="140" viewBox="0 0 250 140" fill="none" aria-hidden="true"><circle cx="40" cy="100" r="30" stroke="#fff" stroke-width="1.5"/><circle cx="200" cy="70" r="16" stroke="#fff" stroke-width="1.5"/><circle cx="150" cy="120" r="8" stroke="#fff" stroke-width="1.5"/></svg>
                <div class="flex items-center gap-3 sm:block">
                    <span class="flex h-14 w-14 flex-none items-center justify-center rounded-full bg-white text-lg font-extrabold text-[#0b1e3f] ring-[5px] ring-white/10">{{ $initials ?: '?' }}</span>
                    <div class="sm:mt-4">
                        <h2 class="text-lg font-extrabold leading-tight">{{ $title }}</h2>
                        <p class="mt-0.5 text-sm text-[#c7d2e5]">{{ $customer->full_name }}</p>
                    </div>
                </div>
                @if ($chip)
                    <span class="self-start rounded-full bg-white/15 px-2.5 py-1 text-xs font-bold">{{ $chip }}</span>
                @endif
                <div class="relative grid gap-2">
                    <div class="flex justify-between rounded-xl bg-white/10 px-3 py-2.5 text-sm"><span class="text-[#9fb0cc]">{{ $startLabel }}</span><strong>{{ $startsOn->isToday() ? 'Today' : $startsOn->format('j M') }}</strong></div>
                    <div class="flex justify-between rounded-xl bg-white/10 px-3 py-2.5 text-sm"><span class="text-[#9fb0cc]">Ends</span><strong x-text="ends" data-ends></strong></div>
                </div>
                <div class="relative sm:mt-auto">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-[#9fb0cc]">Price</div>
                    <div class="mt-0.5 font-mono text-2xl font-bold">GMD <span x-text="price"></span></div>
                </div>
            </aside>

            {{-- Form side --}}
            <div class="flex min-w-0 flex-1 flex-col overflow-y-auto">
                <div class="flex justify-end px-3 pt-3">
                    <button type="button" @click="open = false" class="flex h-9 w-9 items-center justify-center rounded-xl border border-line text-ink-muted hover:text-ink" aria-label="Close">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                    </button>
                </div>

                <form method="POST" action="{{ $action }}" class="grid gap-4 px-5 pb-5">
                    @csrf
                    @if (strtoupper($method) !== 'POST')
                        @method($method)
                    @endif
                    {{ $slot }}
                    <input type="hidden" name="subscription_package_id" :value="pkg" value="{{ $selectedPackage }}">

                    {{-- Package cards --}}
                    <div>
                        <div class="grid grid-cols-2 gap-2 pt-1.5 sm:grid-cols-3">
                            @foreach ($packages as $i => $package)
                                @php [$bg, $ink] = $tones[$loop->index % count($tones)]; @endphp
                                <button
                                    type="button"
                                    @click="pick('{{ $package->id }}')"
                                    :aria-pressed="pkg === '{{ $package->id }}' ? 'true' : 'false'"
                                    :class="pkg === '{{ $package->id }}' ? 'border-[#0b1e3f] shadow-md dark:border-accent' : 'border-transparent'"
                                    class="relative rounded-2xl border-2 p-3 text-left {{ $bg }} {{ $ink }}"
                                    data-package-card="{{ $package->id }}"
                                >
                                    <span x-show="current === '{{ $package->id }}'" class="absolute -top-2.5 right-2.5 rounded-full bg-[#0b1e3f] px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wide text-white">Current</span>
                                    <span class="flex items-center justify-between gap-1">
                                        <span class="truncate text-[15px] font-extrabold">{{ $package->name }}</span>
                                        <svg x-show="pkg === '{{ $package->id }}'" class="h-4 w-4 flex-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" aria-hidden="true"><path d="M5 12l5 5 9-10"/></svg>
                                    </span>
                                    <span class="mt-1 block font-mono text-[13px] font-bold">GMD {{ number_format((float) $package->monthly_price, 2) }}</span>
                                </button>
                            @endforeach
                        </div>
                        @if ($paidNote)
                            <p x-show="current && pkg !== current" x-cloak class="mt-2 text-xs font-semibold text-accent">What's already paid counts toward the new price.</p>
                        @endif
                        <p x-show="pkg === ''" class="mt-2 text-xs text-ink-faint">Pick a package.</p>
                        <x-input-error :messages="$errors->get('subscription_package_id')" class="mt-1.5" />
                    </div>

                    {{-- Set dates / Visit bundle --}}
                    <div>
                        <div class="grid grid-cols-2 gap-2.5">
                            @foreach ([
                                'scheduled' => ['Set dates', 'We collect on fixed days', 'bg-blue-50 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300', 'M5 5h14v15H5zM5 9h14M9 3v4M15 3v4'],
                                'non_scheduled' => ['Visit bundle', 'Use visits any time', 'bg-orange-50 text-orange-700 dark:bg-orange-500/15 dark:text-orange-300', 'M4 8h16v3a2 2 0 0 0 0 4v3H4v-3a2 2 0 0 0 0-4zM14 8v10'],
                            ] as $value => [$label, $help, $tone, $icon])
                                <label
                                    :class="type === '{{ $value }}' ? 'border-[#0b1e3f] dark:border-accent' : 'border-line'"
                                    class="flex cursor-pointer items-center gap-2.5 rounded-2xl border-2 bg-surface p-3"
                                >
                                    <input type="radio" name="collection_type" value="{{ $value }}" x-model="type" class="sr-only" @checked($selectedType === $value)>
                                    <span class="flex h-10 w-10 flex-none items-center justify-center rounded-xl {{ $tone }}">
                                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block text-[15px] font-extrabold text-ink">{{ $label }}</span>
                                        <span class="block text-xs text-ink-muted">{{ $help }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        <x-input-error :messages="$errors->get('collection_type')" class="mt-1.5" />
                    </div>

                    {{-- Pickups / visits and clothes --}}
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="grid gap-1.5">
                            <span class="text-[13px] font-bold text-ink-muted" x-text="type === 'non_scheduled' ? 'Visits' : 'Pickups'">Pickups</span>
                            <input type="hidden" name="collections_per_month" :value="count" value="{{ old('collections_per_month', $collectionsPerMonth) }}">
                            <div class="flex gap-1.5">
                                @foreach ([1, 2, 3, 4] as $n)
                                    <button
                                        type="button" @click="count = {{ $n }}"
                                        :aria-pressed="count === {{ $n }} ? 'true' : 'false'"
                                        :class="count === {{ $n }} ? 'border-[#0b1e3f] bg-[#0b1e3f] text-white dark:border-accent dark:bg-accent' : 'border-line bg-surface text-ink'"
                                        class="h-11 flex-1 rounded-xl border-2 font-mono text-[15px] font-bold"
                                    >{{ $n }}</button>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('collections_per_month')" />
                        </div>
                        <div class="grid gap-1.5">
                            <label for="{{ $fieldId }}_clothes" class="text-[13px] font-bold text-ink-muted">Max clothes</label>
                            <div class="flex h-11 items-center overflow-hidden rounded-xl border border-line-strong">
                                <button type="button" @click="clothes = Math.max(1, clothes - 5)" class="h-11 w-11 text-lg font-bold text-ink hover:bg-surface-2" aria-label="Fewer">−</button>
                                <input id="{{ $fieldId }}_clothes" name="max_clothes_per_cycle" type="number" min="1" x-model.number="clothes" value="{{ old('max_clothes_per_cycle', $maxClothes) }}" required
                                    class="h-full min-w-0 flex-1 border-0 bg-transparent text-center font-mono text-[15px] font-bold text-ink focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                                <button type="button" @click="clothes = (Number(clothes) || 0) + 5" class="h-11 w-11 text-lg font-bold text-ink hover:bg-surface-2" aria-label="More">+</button>
                            </div>
                            <x-input-error :messages="$errors->get('max_clothes_per_cycle')" />
                        </div>
                    </div>

                    <div class="mt-1 flex gap-2">
                        <button type="button" @click="open = false" class="h-12 flex-1 rounded-xl border border-line-strong bg-surface text-[15px] font-bold text-ink hover:bg-surface-2">Cancel</button>
                        <button type="submit" :disabled="pkg === ''" class="flex h-12 flex-[2] items-center justify-center gap-2 rounded-xl bg-[#0b1e3f] text-[15px] font-extrabold text-white hover:bg-[#13294f] disabled:opacity-50 dark:bg-accent">
                            <svg class="h-[17px] w-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                                @if ($submitIcon === 'renew')
                                    <path d="M4 12a8 8 0 0 1 14-5l2 2M20 12a8 8 0 0 1-14 5l-2-2M20 4v5h-5M4 20v-5h5"/>
                                @elseif ($submitIcon === 'plus')
                                    <path d="M12 5v14M5 12h14"/>
                                @else
                                    <path d="M5 12l5 5 9-10"/>
                                @endif
                            </svg>
                            {{ $submitLabel }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
