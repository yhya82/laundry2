<x-app-layout>
    <x-slot name="header">Collections</x-slot>
    <x-slot name="headerActions">
        @if ($customer)
            <a href="{{ route('customers.show', $customer) }}" data-back-to-profile class="inline-flex items-center gap-2 h-9 px-3 rounded-lg border border-white/40 text-sm font-semibold text-white hover:bg-white/15 transition-colors">
                <x-nav-icon name="arrow-right" class="w-3.5 h-3.5 rotate-180" />
                Back to profile
            </a>
        @endif
        <a href="{{ route('subscriptions.index') }}" class="inline-flex items-center gap-2 h-9 px-3 rounded-lg bg-white text-[#0b1e3f] text-sm font-bold hover:bg-white/90 transition-colors">Subscriptions</a>
    </x-slot>

    @php
        $statusNames = ['scheduled' => 'Scheduled', 'collected' => 'Collected', 'cancelled' => 'Cancelled', 'subscription_cancelled' => 'Sub. cancelled'];
        $statusTones = [
            'scheduled' => 'bg-accent-soft text-accent-ink',
            'collected' => 'bg-success-soft text-success',
            'cancelled' => 'bg-surface-2 text-ink-muted',
            'subscription_cancelled' => 'bg-critical-soft text-critical',
        ];
        $statusDots = ['scheduled' => 'bg-accent', 'collected' => 'bg-success', 'cancelled' => 'bg-line-strong', 'subscription_cancelled' => 'bg-critical'];
        $tileStyle = [
            'today' => ['bg-amber-500', 'border-amber-500', 'pickups for today'],
            'scheduled' => ['bg-accent', 'border-accent', 'still to collect'],
            'anytime' => ['bg-violet-600', 'border-violet-600', 'non-scheduled plans'],
            'collected' => ['bg-success', 'border-success', 'picked up'],
            'cancelled' => ['bg-line-strong', 'border-line-strong', 'skipped or cancelled'],
            'subscription_cancelled' => ['bg-critical', 'border-critical', 'plan ended early'],
        ];
        $avatarTones = ['bg-accent', 'bg-success', 'bg-amber-600', 'bg-[#0b1e3f]', 'bg-violet-600'];
        $tileLink = fn (?string $key) => route('collections.index', array_filter([
            'customer' => $customer?->id,
            'status' => $key,
            'q' => $search ?: null,
            'sort' => $sort !== 'date' ? $sort : null,
        ]));

        // Everything a row needs, worked out once and shared by the table and the phone cards.
        $rowInfo = function ($collection) {
            $date = $collection->scheduled_date;
            $cycle = $collection->subscriptionCycle;
            $siblings = $cycle
                ? $cycle->collections->sortBy(fn ($c) => [$c->scheduled_date === null ? 1 : 0, $c->scheduled_date?->timestamp ?? 0, $c->id])->values()
                : collect([$collection]);
            $resolved = $siblings->whereIn('status', ['collected', 'cancelled', 'subscription_cancelled'])->count();
            $days = $date ? (int) today()->diffInDays($date, false) : null;
            $when = match (true) {
                $date === null => 'Anytime',
                $days === 0 => 'Today',
                $days === 1 => 'Tomorrow',
                $days === -1 => 'Yesterday',
                $days > 1 => 'In '.$days.' days',
                default => abs($days).' days ago',
            };
            $note = match ($collection->status) {
                'collected' => 'Collected '.($collection->collected_at?->format('j M, H:i') ?? ''),
                'cancelled' => $collection->combinedInto
                    ? 'Skipped · combined into '.($collection->combinedInto->scheduled_date?->format('j M') ?? 'an anytime pickup')
                    : 'Cancelled '.($collection->cancelled_at?->format('j M') ?? ''),
                'subscription_cancelled' => 'Subscription cancelled',
                default => null,
            };
            $customer = $collection->subscription->customer;
            $live = $collection->status === 'scheduled';

            return [
                'date' => $date,
                'when' => $when,
                'today' => $live && $days === 0,
                'live' => $live,
                'paused' => $live && $collection->subscription->status !== 'active',
                'visit' => 'Visit '.($siblings->search(fn ($c) => $c->id === $collection->id) + 1).' of '.$siblings->count(),
                'pct' => $siblings->count() ? (int) round($resolved / $siblings->count() * 100) : 0,
                'note' => $note,
                'reason' => $collection->cancellation_reason,
                'name' => $customer?->full_name ?? 'Deleted customer',
                'phone' => $customer?->phone,
                'initials' => collect(explode(' ', $customer?->full_name ?? '?'))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join(''),
                'avatar' => ['bg-accent', 'bg-success', 'bg-amber-600', 'bg-[#0b1e3f]', 'bg-violet-600'][($customer?->id ?? 0) % 5],
                'badge' => match (true) {
                    $date === null && $live => 'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-200',
                    $live && $days === 0 => 'bg-amber-500 text-white',
                    $live => 'bg-accent-soft text-accent-ink',
                    default => 'bg-surface-2 text-ink-muted',
                },
            ];
        };
    @endphp

    <div
        x-data="{
            tones: {{ Js::from($statusTones) }},
            dots: {{ Js::from($statusDots) }},
            labels: {{ Js::from($statusNames) }},
            init() {
                window.Echo.private('collections').listen('.collection.status-changed', (e) => {
                    document.querySelectorAll('[data-collection-status=\'' + e.collectionId + '\']').forEach((el) => {
                        el.className = 'inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full whitespace-nowrap ' + (this.tones[e.toStatus] || this.tones.cancelled);
                        el.innerHTML = '<span class=\'w-1.5 h-1.5 rounded-full ' + (this.dots[e.toStatus] || '') + '\'></span>';
                        el.append(this.labels[e.toStatus] || e.toStatus);
                    });
                    if (e.toStatus !== 'scheduled') {
                        document.querySelectorAll('[data-collection-actions=\'' + e.collectionId + '\']').forEach((el) => {
                            el.innerHTML = '';
                        });
                    }
                });
            }
        }"
        class="space-y-4"
    >
        @if ($customer)
            <p data-customer-scope class="flex flex-wrap items-center gap-2 text-sm bg-accent-soft text-accent-ink rounded-xl px-4 py-2.5">
                <span>Only <strong>{{ $customer->full_name }}</strong>'s pickups</span>
                <a href="{{ route('collections.index') }}" class="font-bold hover:underline">Show everyone</a>
            </p>
        @endif

        {{-- Filter tiles: click one to show only those pickups, click it again to show all. --}}
        <div data-collection-tiles class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-2.5">
            @foreach ($controllerTiles = \App\Http\Controllers\CollectionController::TILES as $key => $label)
                @php
                    $on = $status === $key;
                    [$bar, $ring, $sub] = $tileStyle[$key];
                @endphp
                <a href="{{ $tileLink($on ? null : $key) }}" data-tile="{{ $key }}" @if ($on) aria-current="true" @endif
                    class="block rounded-2xl px-3.5 py-3 bg-surface transition-shadow {{ $on ? 'border-2 shadow-md '.$ring : 'border border-line hover:shadow-sm' }}">
                    <span class="block w-7 h-1.5 rounded-full mb-2 {{ $bar }}"></span>
                    <span class="block text-xs font-bold text-ink-muted">{{ $label }}</span>
                    <span class="block text-2xl font-extrabold text-ink leading-tight">{{ number_format($tiles[$key]) }}</span>
                    <span class="block text-xs text-ink-muted">{{ $sub }}</span>
                </a>
            @endforeach
        </div>

        @if ($status)
            <p data-status-filter class="text-sm text-ink-muted -mt-1">
                Showing <strong class="text-ink">{{ $controllerTiles[$status] }}</strong> only ·
                <a href="{{ $tileLink(null) }}" class="font-bold text-accent hover:underline">Show all</a>
            </p>
        @endif

        <section aria-label="Collection list" class="bg-surface border border-line rounded-2xl overflow-hidden">
            <form method="GET" class="flex flex-wrap items-center gap-2.5 px-4 py-3.5 border-b border-line">
                @if ($customer)
                    <input type="hidden" name="customer" value="{{ $customer->id }}">
                @endif
                @if ($status)
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif
                <label class="relative flex-[1_1_28rem] min-w-0">
                    <span class="sr-only">Search collections</span>
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-ink-faint" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                    <input type="search" name="q" value="{{ $search }}" placeholder="Search customer, phone or package…" data-collection-search
                        class="w-full h-10 pl-9 pr-3 bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-lg text-sm">
                </label>
                @if ($search !== '')
                    <a href="{{ route('collections.index', array_filter(['customer' => $customer?->id, 'status' => $status, 'sort' => $sort !== 'date' ? $sort : null])) }}" class="text-sm text-ink-muted hover:text-ink">Clear</a>
                @endif
                <span class="flex-1 hidden lg:block"></span>
                <label class="flex items-center gap-1.5 text-sm text-ink-muted">Sort
                    <select name="sort" onchange="this.form.submit()" data-collection-sort class="h-10 bg-surface border-line-strong text-ink rounded-lg text-sm font-semibold focus:border-accent focus:ring-accent">
                        <option value="date" @selected($sort === 'date')>Pickup date</option>
                        <option value="customer" @selected($sort === 'customer')>Customer A–Z</option>
                    </select>
                </label>
            </form>

            {{-- Desktop table --}}
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-sm min-w-[56rem]">
                    <thead class="bg-surface-2">
                        <tr>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Pickup</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Customer</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Package &amp; cycle</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Status</th>
                            <th class="text-right font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($collections as $collection)
                            @php $row = $rowInfo($collection); @endphp
                            <tr data-row="{{ $collection->id }}" class="border-t border-line {{ $row['today'] ? 'bg-amber-50 dark:bg-amber-950/30' : ($row['live'] ? 'hover:bg-surface-2' : 'opacity-70') }}">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        <span data-date-badge class="w-11 h-12 shrink-0 rounded-xl flex flex-col items-center justify-center leading-none {{ $row['badge'] }}">
                                            @if ($row['date'])
                                                <span class="text-base font-extrabold">{{ $row['date']->format('d') }}</span>
                                                <span class="text-[10px] font-bold uppercase mt-0.5">{{ $row['date']->format('M') }}</span>
                                            @else
                                                <span class="text-[11px] font-extrabold">Any</span>
                                                <span class="text-[10px] font-bold uppercase mt-0.5">time</span>
                                            @endif
                                        </span>
                                        <span>
                                            <span class="block font-bold text-ink">{{ $row['when'] }}</span>
                                            <span class="block text-xs text-ink-muted">{{ $row['date']?->format('D j M') ?? 'Customer brings it in' }}</span>
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <a href="{{ route('subscriptions.show', $collection->subscription) }}" class="flex items-center gap-2.5 text-ink hover:text-accent-ink">
                                        <span class="w-8 h-8 shrink-0 rounded-full text-white text-xs font-extrabold flex items-center justify-center {{ $row['avatar'] }}">{{ $row['initials'] }}</span>
                                        <span class="min-w-0">
                                            <span class="block font-bold truncate">{{ $row['name'] }}</span>
                                            @if ($row['phone'])
                                                <span class="block font-mono text-xs text-ink-muted">{{ $row['phone'] }}</span>
                                            @endif
                                        </span>
                                    </a>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="block font-semibold text-ink">{{ $collection->subscription->subscriptionPackage->name }}</span>
                                    <span class="flex items-center gap-2 mt-1">
                                        <span class="w-20 h-1.5 rounded-full bg-surface-2 overflow-hidden"><span class="block h-full bg-accent rounded-full" style="width: {{ $row['pct'] }}%"></span></span>
                                        <span data-visit class="text-xs text-ink-muted">{{ $row['visit'] }}</span>
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <span data-collection-status="{{ $collection->id }}" class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full whitespace-nowrap {{ $statusTones[$collection->status] ?? $statusTones['cancelled'] }}"><span class="w-1.5 h-1.5 rounded-full {{ $statusDots[$collection->status] ?? '' }}"></span>{{ $statusNames[$collection->status] ?? ucfirst($collection->status) }}</span>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap" data-collection-actions="{{ $collection->id }}">
                                    @if ($row['live'])
                                        @can('collections.manage')
                                            @if (! $row['paused'])
                                                <div class="inline-flex items-center gap-1.5">
                                                    <a href="{{ route('collections.collect', $collection) }}" data-collect class="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-lg bg-success text-white text-xs font-bold hover:opacity-90">
                                                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
                                                        Collect
                                                    </a>
                                                    <button type="button" data-skip @click="$dispatch('open-panel', 'cancel-{{ $collection->id }}')" class="inline-flex items-center h-9 px-3.5 rounded-lg border border-line-strong bg-surface text-ink text-xs font-bold hover:bg-surface-2">Skip</button>
                                                    <form method="POST" action="{{ route('collections.cancel', $collection) }}" onsubmit="return confirm('Cancel this collection outright? No order will be created.')">
                                                        @csrf
                                                        <button type="submit" title="Cancel pickup" aria-label="Cancel pickup" class="w-9 h-9 rounded-lg border border-red-200 dark:border-red-900 bg-surface text-critical flex items-center justify-center hover:bg-critical hover:text-white transition-colors">
                                                            <x-nav-icon name="x" class="w-4 h-4" />
                                                        </button>
                                                    </form>
                                                </div>
                                            @else
                                                <div class="inline-flex items-center gap-2" title="Subscription is paused">
                                                    <span data-paused class="text-xs font-bold px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200">Subscription paused</span>
                                                    <span class="inline-flex items-center h-9 px-3.5 rounded-lg bg-surface-2 text-ink-faint text-xs font-bold cursor-not-allowed">Collect</span>
                                                </div>
                                            @endif
                                        @endcan
                                    @elseif ($row['note'])
                                        <span class="text-xs text-ink-muted" @if ($row['reason']) title="{{ $row['reason'] }}" @endif>{{ $row['note'] }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-10 text-center text-ink-faint text-sm">No collections here.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Phone cards --}}
            <div class="md:hidden divide-y divide-line">
                @forelse ($collections as $collection)
                    @php $row = $rowInfo($collection); @endphp
                    <div class="p-4 {{ $row['today'] ? 'bg-amber-50 dark:bg-amber-950/30' : '' }}">
                        <div class="flex items-center gap-3">
                            <span class="w-11 h-12 shrink-0 rounded-xl flex flex-col items-center justify-center leading-none {{ $row['badge'] }}">
                                <span class="text-base font-extrabold">{{ $row['date']?->format('d') ?? 'Any' }}</span>
                                <span class="text-[10px] font-bold uppercase mt-0.5">{{ $row['date']?->format('M') ?? 'time' }}</span>
                            </span>
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('subscriptions.show', $collection->subscription) }}" class="block font-bold text-ink truncate">{{ $row['name'] }}</a>
                                <span class="block text-xs text-ink-muted">{{ $collection->subscription->subscriptionPackage->name }} · {{ $row['visit'] }} · {{ $row['when'] }}</span>
                            </div>
                            <span data-collection-status="{{ $collection->id }}" class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full whitespace-nowrap {{ $statusTones[$collection->status] ?? $statusTones['cancelled'] }}"><span class="w-1.5 h-1.5 rounded-full {{ $statusDots[$collection->status] ?? '' }}"></span>{{ $statusNames[$collection->status] ?? ucfirst($collection->status) }}</span>
                        </div>
                        <div data-collection-actions="{{ $collection->id }}">
                            @if ($row['live'])
                                @can('collections.manage')
                                    @if (! $row['paused'])
                                        <div class="flex gap-2 mt-3">
                                            <a href="{{ route('collections.collect', $collection) }}" class="flex-1 inline-flex items-center justify-center h-10 rounded-lg bg-success text-white text-sm font-bold">Collect</a>
                                            <button type="button" @click="$dispatch('open-panel', 'cancel-{{ $collection->id }}')" class="flex-1 h-10 rounded-lg border border-line-strong text-ink text-sm font-bold">Skip</button>
                                            <form method="POST" action="{{ route('collections.cancel', $collection) }}" onsubmit="return confirm('Cancel this collection outright? No order will be created.')">
                                                @csrf
                                                <button type="submit" aria-label="Cancel pickup" class="w-10 h-10 rounded-lg border border-red-200 dark:border-red-900 text-critical flex items-center justify-center">
                                                    <x-nav-icon name="x" class="w-4 h-4" />
                                                </button>
                                            </form>
                                        </div>
                                    @else
                                        <p class="mt-3 text-xs font-bold text-amber-800 dark:text-amber-200">Subscription paused · resume it to collect</p>
                                    @endif
                                @endcan
                            @elseif ($row['note'])
                                <p class="mt-2 text-xs text-ink-muted">{{ $row['note'] }}</p>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="p-10 text-center text-ink-faint text-sm">No collections here.</div>
                @endforelse
            </div>

            @if ($collections->hasPages())
                <div class="px-4 py-3 border-t border-line">{{ $collections->links() }}</div>
            @endif
        </section>
    </div>

    @can('collections.manage')
        @foreach ($collections as $collection)
            @if ($collection->status === 'scheduled' && $collection->subscription->status === 'active')
                @php
                    $row = $rowInfo($collection);
                    $combineOptions = $collection->subscription->collections()
                        ->where('status', 'scheduled')
                        ->where('id', '!=', $collection->id)
                        ->when($collection->subscription_cycle_id, fn ($q) => $q->where('subscription_cycle_id', $collection->subscription_cycle_id))
                        ->orderByRaw('scheduled_date IS NULL, scheduled_date')
                        ->get();
                @endphp
                @include('collections._skip-panel', ['who' => $row['name'], 'line' => $collection->subscription->subscriptionPackage->name.' · '.$row['visit'].' · '.$row['when']])
            @endif
        @endforeach
    @endcan
</x-app-layout>
