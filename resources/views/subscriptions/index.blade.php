<x-app-layout>
    <x-slot name="header">Subscriptions</x-slot>
    <x-slot name="headerActions">
        <a href="{{ route('collections.index') }}" class="inline-flex items-center gap-2 h-9 px-3 rounded-lg border border-white/40 text-sm font-semibold text-white hover:bg-white/15 transition-colors">Collections</a>
    </x-slot>

    @php
        $statusNames = ['active' => 'Active', 'paused' => 'Paused', 'cancelled' => 'Cancelled'];
        $statusTones = [
            'active' => 'bg-success-soft text-success',
            'paused' => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
            'cancelled' => 'bg-surface-2 text-ink-muted',
        ];
        $statusDots = ['active' => 'bg-success', 'paused' => 'bg-amber-500', 'cancelled' => 'bg-line-strong'];
        $tileStyle = [
            'active' => ['bg-success', 'border-success', 'collecting this cycle'],
            'paused' => ['bg-amber-500', 'border-amber-500', 'pickups on hold'],
            'ending' => ['bg-critical', 'border-critical', 'ready to renew'],
            'cancelled' => ['bg-line-strong', 'border-line-strong', 'ended or stopped'],
        ];
        $tileNames = \App\Http\Controllers\SubscriptionController::TILES;
        $tileLink = fn (?string $key) => route('subscriptions.index', array_filter([
            'status' => $key,
            'type' => $type,
            'q' => request('q') ?: null,
        ]));

        $rowInfo = function ($subscription) use ($cycles) {
            $cycle = $cycles->get($subscription->id);
            $visits = (int) ($cycle->collections_count ?? 0);
            $used = (int) ($cycle->collected_count ?? 0);
            $end = $subscription->end_date;
            $daysLeft = $end ? (int) today()->diffInDays($end, false) : null;
            $live = $subscription->status !== 'cancelled';
            $customer = $subscription->customer;

            return [
                'scheduled' => $subscription->collection_type === 'scheduled',
                'visits' => $visits,
                'used' => $used,
                'pct' => $visits ? (int) round($used / $visits * 100) : 0,
                'clothes' => $cycle ? $cycle->clothesCollected().' of '.$cycle->max_clothes_snapshot.' clothes' : null,
                'end' => $end,
                'left' => match (true) {
                    ! $live => 'Ended',
                    $daysLeft === null => 'Ends when the visits are used',
                    $daysLeft < 0 => 'Past its end date',
                    $daysLeft === 0 => 'Ends today',
                    default => $daysLeft.' '.str('day')->plural($daysLeft).' left',
                },
                'soon' => $subscription->status === 'active' && $daysLeft !== null && $daysLeft <= 7,
                'name' => $customer?->full_name ?? 'Deleted customer',
                'phone' => $customer?->phone,
                'initials' => collect(explode(' ', $customer?->full_name ?? '?'))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join(''),
                'avatar' => ['bg-accent', 'bg-success', 'bg-amber-600', 'bg-[#0b1e3f]', 'bg-violet-600'][($customer?->id ?? 0) % 5],
                'typeLabel' => $subscription->collection_type === 'scheduled'
                    ? 'Scheduled · '.$subscription->collections_per_month.'×/month'
                    : 'Anytime · '.$subscription->collections_per_month.' '.str('visit')->plural($subscription->collections_per_month),
            ];
        };
    @endphp

    <div
        x-data="{
            tones: {{ Js::from($statusTones) }},
            dots: {{ Js::from($statusDots) }},
            labels: {{ Js::from($statusNames) }},
            init() {
                window.Echo.private('subscriptions').listen('.subscription.status-changed', (e) => {
                    document.querySelectorAll('[data-subscription-status=\'' + e.subscriptionId + '\']').forEach((el) => {
                        el.className = 'inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full whitespace-nowrap ' + (this.tones[e.toStatus] || this.tones.cancelled);
                        el.innerHTML = '<span class=\'w-1.5 h-1.5 rounded-full ' + (this.dots[e.toStatus] || '') + '\'></span>';
                        el.append(this.labels[e.toStatus] || e.toStatus);
                    });
                });
            }
        }"
        class="space-y-4"
    >
        {{-- Filter tiles: click one to show only those, click it again to show all. --}}
        <div data-subscription-tiles class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
            @foreach ($tileNames as $key => $label)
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
                Showing <strong class="text-ink">{{ $tileNames[$status] }}</strong> only ·
                <a href="{{ $tileLink(null) }}" class="font-bold text-accent hover:underline">Show all</a>
            </p>
        @endif

        <section aria-label="Subscription list" class="bg-surface border border-line rounded-2xl overflow-hidden">
            <form method="GET" class="flex flex-wrap items-center gap-2.5 px-4 py-3.5 border-b border-line">
                @if ($status)
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif
                <label class="relative flex-[1_1_28rem] min-w-0">
                    <span class="sr-only">Search customer name</span>
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-ink-faint" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="Search customer name…" data-subscription-search
                        class="w-full h-10 pl-9 pr-3 bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-lg text-sm">
                </label>
                @if (request('q'))
                    <a href="{{ route('subscriptions.index', array_filter(['status' => $status, 'type' => $type])) }}" class="text-sm text-ink-muted hover:text-ink">Clear</a>
                @endif
                <span class="flex-1 hidden lg:block"></span>
                <label class="flex items-center gap-1.5 text-sm text-ink-muted">Type
                    <select name="type" onchange="this.form.submit()" data-subscription-type class="h-10 bg-surface border-line-strong text-ink rounded-lg text-sm font-semibold focus:border-accent focus:ring-accent">
                        <option value="">All plans</option>
                        <option value="scheduled" @selected($type === 'scheduled')>Scheduled pickups</option>
                        <option value="non_scheduled" @selected($type === 'non_scheduled')>Anytime (visit bundle)</option>
                    </select>
                </label>
            </form>

            {{-- Desktop table --}}
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-sm min-w-[58rem]">
                    <thead class="bg-surface-2">
                        <tr>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Customer</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Package</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">This cycle</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Status</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Period</th>
                            <th class="px-4 py-3"><span class="sr-only">Open</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($subscriptions as $subscription)
                            @php $row = $rowInfo($subscription); @endphp
                            <tr data-row="{{ $subscription->id }}" class="border-t border-line {{ $subscription->status === 'cancelled' ? 'opacity-65' : 'hover:bg-surface-2' }}">
                                <td class="px-4 py-3">
                                    <a href="{{ route('subscriptions.show', $subscription) }}" class="flex items-center gap-2.5 text-ink hover:text-accent-ink">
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
                                    <span class="block font-semibold text-ink">{{ $subscription->subscriptionPackage->name }}</span>
                                    <span data-plan-type class="inline-block mt-1 text-[11px] font-bold px-2 py-0.5 rounded-md {{ $row['scheduled'] ? 'bg-accent-soft text-accent-ink' : 'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-200' }}">{{ $row['typeLabel'] }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    @if ($row['visits'])
                                        <span class="flex items-center gap-2">
                                            <span class="w-24 h-1.5 rounded-full bg-surface-2 overflow-hidden"><span class="block h-full rounded-full {{ $row['used'] >= $row['visits'] ? 'bg-line-strong' : 'bg-accent' }}" style="width: {{ $row['pct'] }}%"></span></span>
                                            <span data-cycle-use class="text-[13px] font-semibold text-ink">{{ $row['used'] }} of {{ $row['visits'] }} visits</span>
                                        </span>
                                        <span class="block text-xs text-ink-muted mt-1">{{ $row['clothes'] }}</span>
                                    @else
                                        <span class="text-xs text-ink-faint">No cycle yet</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span data-subscription-status="{{ $subscription->id }}" class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full whitespace-nowrap {{ $statusTones[$subscription->status] ?? $statusTones['cancelled'] }}"><span class="w-1.5 h-1.5 rounded-full {{ $statusDots[$subscription->status] ?? '' }}"></span>{{ $statusNames[$subscription->status] ?? ucfirst($subscription->status) }}</span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="block text-[13px] text-ink">{{ $subscription->start_date->format('j M Y') }} → {{ $row['end']?->format('j M Y') ?? 'open' }}</span>
                                    <span data-days-left class="block text-xs font-semibold mt-0.5 {{ $row['soon'] ? 'text-critical' : 'text-ink-muted' }}">{{ $row['left'] }}</span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('subscriptions.show', $subscription) }}" aria-label="Open subscription" class="inline-flex w-9 h-9 rounded-lg border border-line-strong text-ink-muted items-center justify-center hover:bg-surface-2 hover:text-ink">
                                        <x-nav-icon name="arrow-right" class="w-4 h-4" />
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-10 text-center text-ink-faint text-sm">No subscriptions here.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Phone cards --}}
            <div class="md:hidden divide-y divide-line">
                @forelse ($subscriptions as $subscription)
                    @php $row = $rowInfo($subscription); @endphp
                    <a href="{{ route('subscriptions.show', $subscription) }}" class="block p-4">
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <span class="font-bold text-ink truncate">{{ $row['name'] }}</span>
                            <span data-subscription-status="{{ $subscription->id }}" class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full whitespace-nowrap {{ $statusTones[$subscription->status] ?? $statusTones['cancelled'] }}"><span class="w-1.5 h-1.5 rounded-full {{ $statusDots[$subscription->status] ?? '' }}"></span>{{ $statusNames[$subscription->status] ?? ucfirst($subscription->status) }}</span>
                        </div>
                        <div class="text-sm text-ink-muted">{{ $subscription->subscriptionPackage->name }} · {{ $row['typeLabel'] }}</div>
                        <div class="flex items-center justify-between text-xs mt-1">
                            <span class="text-ink-muted">{{ $row['visits'] ? $row['used'].' of '.$row['visits'].' visits' : 'No cycle yet' }}</span>
                            <span class="font-semibold {{ $row['soon'] ? 'text-critical' : 'text-ink-muted' }}">{{ $row['left'] }}</span>
                        </div>
                    </a>
                @empty
                    <div class="p-10 text-center text-ink-faint text-sm">No subscriptions here.</div>
                @endforelse
            </div>

            @if ($subscriptions->hasPages())
                <div class="px-4 py-3 border-t border-line">{{ $subscriptions->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
