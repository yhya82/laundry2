<x-app-layout>
    {{-- No Terminal button in the top bar here: the welcome card's "New order" does that. --}}
    <x-slot name="header">Dashboard</x-slot>

    {{--
        Welcome card (design option B): time-of-day greeting, role, date,
        how many orders are ready to hand over, and two quick actions --
        New order (Terminal) and Collect a payment (opens the Outstanding
        Balance card's pop-up via the 'open-collect' event).
    --}}
    @php
        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
        $roleName = auth()->user()->getRoleNames()->first();
        $readyToHandOver = auth()->user()->can('orders.view') ? (int) ($queueCounts['completed'] ?? 0) : null;
    @endphp
    {{-- Navy top strip, the same colour as the top bar (and the Laundry Queue card's strip). --}}
    <section aria-label="Welcome" data-welcome-card class="bg-surface border border-line border-t-4 border-t-[#0b1e3f] dark:border-t-accent rounded-2xl px-6 py-5 mb-5 shadow-sm flex flex-wrap items-center gap-5">
        <span class="relative w-14 h-14 rounded-full bg-accent text-white flex items-center justify-center text-xl font-extrabold flex-none shadow-sm">
            {{ Str::upper(Str::substr(auth()->user()->name, 0, 1)) }}
            <span class="absolute right-0 bottom-0 w-3.5 h-3.5 rounded-full bg-success border-[3px] border-surface" aria-hidden="true"></span>
        </span>
        <div class="flex-[1_1_18rem] min-w-0">
            <h2 class="text-xl font-extrabold text-ink">{{ $greeting }}, {{ auth()->user()->name }}</h2>
            <p class="mt-1 text-sm text-ink-muted">
                @if ($roleName)
                    <span class="inline-block px-2 py-px mr-1.5 rounded-full bg-accent-soft text-accent-ink text-xs font-bold">{{ $roleName }}</span>
                @endif
                {{ now()->format('l, j F Y') }}
                @if ($readyToHandOver !== null)
                    · <strong class="text-ink">{{ $readyToHandOver }}</strong> {{ Str::plural('order', $readyToHandOver) }} ready to hand over
                @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2.5">
            @can('terminal.use')
                <a href="{{ route('orders.create') }}" wire:navigate class="inline-flex items-center gap-2 h-11 px-4 rounded-lg bg-accent text-white text-sm font-bold shadow-sm hover:opacity-90 transition-opacity">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
                    New order
                </a>
            @endcan
            @can('payments.manage')
                <button type="button" x-data x-on:click="Livewire.dispatch('open-collect')" data-welcome-collect class="inline-flex items-center gap-2 h-11 px-4 rounded-lg border border-line-strong bg-surface text-sm font-bold text-ink hover:bg-surface-2 transition-colors">
                    <x-nav-icon name="wallet" class="w-4 h-4 text-critical" />
                    Collect a payment
                </button>
            @endcan
        </div>
    </section>

    {{--
        queueStages and pendingStages are deliberately separate: 'collection'
        belongs in the Laundry Queue card (it's the pipeline's final stage)
        but was never part of pendingStages. 'completed' now isn't either --
        it means processing is done, not that the order is fully resolved
        (still needs a pickup/collection action), but it read as
        contradictory sitting under "Pending Orders" once processing had
        actually finished, so pendingStages stops at 'wash' -- matches
        DashboardController's own $pendingOrders query, or the live counter
        here would drift out of sync with a fresh page load.
        workStages = everything still in the shop (not yet collected): the
        queue card's "in progress" count, share bar and "busiest" tag.
        Comments can't go inside the x-data attribute itself -- a double
        quote in one breaks the HTML attribute early and leaks raw JS onto
        the page as visible text.
    --}}
    <div
        class="flex flex-col gap-5"
        x-data="{
            period: @js($revenueTrendPeriod),
            revenue: @js($revenueSeriesByPeriod?->map(fn ($series) => ['orders' => round($series->last()['orders'] ?? 0, 2), 'subscriptions' => round($series->last()['subscriptions'] ?? 0, 2)])),
            revenueTotal(p) { return this.revenue ? this.revenue[p].orders + this.revenue[p].subscriptions : 0; },
            gmd(n) { return 'GMD ' + parseFloat(n).toLocaleString(undefined, {minimumFractionDigits: 0, maximumFractionDigits: 0}); },
            pendingOrders: @js($pendingOrders),
            queueCounts: @js((object) $queueCounts),
            pendingStages: @js(array_values(array_diff(array_keys(\App\Models\Order::STAGE_SEQUENCE), ['completed']))),
            queueStages: @js([...array_keys(\App\Models\Order::STAGE_SEQUENCE), 'collection']),
            workStages: @js(array_keys(\App\Models\Order::STAGE_SEQUENCE)),
            count(stage) { return this.queueCounts ? (this.queueCounts[stage] ?? 0) : 0; },
            inProgress() { return this.workStages.reduce((sum, s) => sum + this.count(s), 0); },
            share(stage) { const total = this.inProgress(); return total > 0 ? Math.round(this.count(stage) / total * 100) : 0; },
            busiest() {
                let best = null;
                this.workStages.forEach((s) => { if (this.count(s) > 0 && (best === null || this.count(s) > this.count(best))) best = s; });
                return best;
            },
            init() {
                // Private channels: only join the ones this user may see (their
                // tiles are null otherwise), so no refused subscriptions.
                if (this.queueCounts !== null || this.pendingOrders !== null) window.Echo.private('orders').listen('.order.status-changed', (e) => {
                    if (this.queueCounts === null) return;

                    if (e.fromStatus && this.queueStages.includes(e.fromStatus)) {
                        this.queueCounts[e.fromStatus] = Math.max(0, (this.queueCounts[e.fromStatus] ?? 0) - 1);
                    }
                    if (this.queueStages.includes(e.toStatus)) {
                        this.queueCounts[e.toStatus] = (this.queueCounts[e.toStatus] ?? 0) + 1;
                    }

                    if (this.pendingOrders !== null) {
                        const wasPending = e.fromStatus === null || this.pendingStages.includes(e.fromStatus);
                        const isPending = this.pendingStages.includes(e.toStatus);
                        if (!wasPending && isPending) this.pendingOrders++;
                        if (wasPending && !isPending) this.pendingOrders = Math.max(0, this.pendingOrders - 1);
                    }
                });

                if (this.revenue !== null) window.Echo.private('dashboard').listen('.payment.received', (e) => {
                    // Tile, chart total and legend all read this one object, so they stay equal.
                    const kind = e.kind === 'subscriptions' ? 'subscriptions' : 'orders';
                    ['day', 'month', 'year'].forEach((p) => {
                        if (p === 'day' && !e.isToday) return;
                        this.revenue[p][kind] = parseFloat(this.revenue[p][kind]) + parseFloat(e.amount);
                    });
                    window.dispatchEvent(new CustomEvent('dashboard-payment', { detail: { ...e, kind } }));
                });
            }
        }"
    >
        {{-- ── Row 1: Laundry ─────────────────────────────────────────── --}}
        @if (auth()->user()->can('orders.view') || auth()->user()->can('payments.view'))
            <x-dashboard-row title="Laundry" subtitle="Orders in the shop and money owed" icon="washer" tone="blue" id="row-laundry" />

            <div class="flex flex-wrap gap-5 items-stretch">
                @can('orders.view')
                    @php
                        // Each stage's look. Wash is the busy middle stage, so it
                        // gets the solid colour when it's the busiest.
                        $stageMeta = [
                            'received' => ['label' => 'Received', 'icon' => 'box', 'tile' => 'bg-accent-soft', 'num' => 'text-accent-ink', 'bar' => 'bg-sky-400'],
                            'wash' => ['label' => 'Wash', 'icon' => 'washer', 'tile' => 'bg-accent-soft', 'num' => 'text-accent-ink', 'bar' => 'bg-accent'],
                            'completed' => ['label' => 'Completed', 'icon' => 'check', 'tile' => 'bg-success-soft', 'num' => 'text-success', 'bar' => 'bg-success'],
                            'collection' => ['label' => 'Collected', 'icon' => 'truck', 'tile' => 'bg-surface-2 border border-dashed border-line-strong', 'num' => 'text-ink-muted', 'bar' => ''],
                        ];
                    @endphp
                    <section aria-labelledby="lq-title" data-laundry-queue class="flex-[1_1_34rem] min-w-0 bg-surface border border-line border-b-4 border-b-[#0b1e3f] dark:border-b-accent rounded-2xl p-5 shadow-sm flex flex-col gap-4">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <span class="w-9 h-9 rounded-xl bg-accent-soft text-accent flex items-center justify-center flex-none">
                                <x-nav-icon name="clipboard" class="w-4.5 h-4.5" />
                            </span>
                            <h3 id="lq-title" class="font-mono text-[14px] uppercase tracking-wide text-ink font-bold">Laundry Queue</h3>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-success-soft text-success text-xs font-bold">
                                <span class="w-1.5 h-1.5 rounded-full bg-success animate-pulse" aria-hidden="true"></span>Live
                            </span>
                            <span class="flex-1"></span>
                            <span class="text-sm text-ink-muted"><strong class="text-xl text-ink tabular-nums" x-text="inProgress()"></strong> in progress</span>
                        </div>

                        <div class="flex items-stretch">
                            @foreach ([...array_keys(\App\Models\Order::STAGE_SEQUENCE), 'collection'] as $stage)
                                @php $meta = $stageMeta[$stage] ?? ['label' => ucfirst($stage), 'icon' => 'box', 'tile' => 'bg-surface-2', 'num' => 'text-ink', 'bar' => '']; @endphp
                                @if (! $loop->first)
                                    <span class="w-5 flex items-center justify-center text-ink-faint flex-none" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5"><polyline points="9 6 15 12 9 18" /></svg>
                                    </span>
                                @endif
                                <a
                                    href="{{ route('orders.index', ['status' => $stage]) }}"
                                    data-queue-stage="{{ $stage }}"
                                    class="flex-1 min-w-0 rounded-xl p-3 flex flex-col gap-2 transition hover:-translate-y-0.5 hover:shadow-md"
                                    :class="busiest() === '{{ $stage }}' ? 'bg-accent text-white shadow-md' : '{{ $meta['tile'] }}'"
                                >
                                    <span class="w-8 h-8 rounded-full flex items-center justify-center" :class="busiest() === '{{ $stage }}' ? 'bg-white/20 text-white' : 'bg-surface {{ $meta['num'] }}'">
                                        <x-nav-icon :name="$meta['icon']" class="w-4 h-4" />
                                    </span>
                                    <span class="font-mono text-2xl font-bold leading-none tabular-nums" :class="busiest() === '{{ $stage }}' ? 'text-white' : '{{ $meta['num'] }}'" x-text="count('{{ $stage }}')"></span>
                                    <span class="text-xs sm:text-sm font-bold truncate" :class="busiest() === '{{ $stage }}' ? 'text-white' : 'text-ink-muted'">
                                        {{ $meta['label'] }}<span class="font-medium" x-show="busiest() === '{{ $stage }}'"> · busiest</span>
                                    </span>
                                </a>
                            @endforeach
                        </div>

                        {{-- Share of the work still in the shop. --}}
                        <div>
                            <div class="flex h-2 rounded-full overflow-hidden gap-0.5 bg-surface-2" aria-hidden="true">
                                @foreach (array_keys(\App\Models\Order::STAGE_SEQUENCE) as $stage)
                                    <div class="{{ $stageMeta[$stage]['bar'] ?? 'bg-accent' }} transition-all" :style="'width: ' + share('{{ $stage }}') + '%'"></div>
                                @endforeach
                            </div>
                            <div class="flex flex-wrap justify-between gap-2 mt-1.5 text-xs text-ink-muted">
                                <span x-text="inProgress() === 0 ? 'Nothing in the shop right now.' : (busiest() ? share(busiest()) + '% of the work in progress is in ' + ({ received: 'Received', wash: 'Wash', completed: 'Completed' }[busiest()] ?? busiest()) + '.' : '')"></span>
                                <span><span x-text="count('completed')"></span> ready to hand over</span>
                            </div>
                        </div>
                    </section>
                @endcan

                @can('payments.view')
                    <div class="flex-[0_1_13rem] min-w-[12rem]">
                        <livewire:dashboard-collect />
                    </div>
                @endcan
            </div>
        @endif

        {{-- ── Row 2: At a glance ─────────────────────────────────────── --}}
        @if ($todayRevenue !== null || $activeSubs !== null || $pendingOrders !== null || $monthExpenses !== null || $damageSnapshot !== null)
            <x-dashboard-row title="At a glance" subtitle="Revenue, subscriptions, orders and expenses" icon="chart" tone="navy" id="row-glance" />
        @endif

        @if ($todayRevenue !== null || $activeSubs !== null || $pendingOrders !== null || $monthExpenses !== null)
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                @if ($todayRevenue !== null)
                    <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow" data-revenue-tile>
                        <div class="flex items-center justify-between mb-3 gap-2">
                            <span class="w-10 h-10 rounded-xl bg-accent-soft text-accent flex items-center justify-center flex-none">
                                <x-nav-icon name="wallet" class="w-5 h-5" />
                            </span>
                            {{-- Same period as the revenue chart: changing one changes both. --}}
                            <div class="flex gap-0.5 bg-surface-2 rounded-full p-0.5 flex-none" role="group" aria-label="Revenue period">
                                @foreach (['day' => 'Day', 'month' => 'Mo', 'year' => 'Yr'] as $key => $short)
                                    <button type="button" @click="period = '{{ $key }}'" :aria-pressed="period === '{{ $key }}'" class="px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold uppercase" :class="period === '{{ $key }}' ? 'bg-accent text-white' : 'text-ink-faint hover:text-ink'">{{ $short }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div class="font-mono text-xs uppercase tracking-wide text-ink-faint truncate mb-1" x-text="({ day: 'Today\x27s Revenue', month: 'Revenue (Month)', year: 'Revenue (Year)' })[period]"></div>
                        <div class="text-2xl font-bold text-accent-ink tabular-nums" data-revenue-total x-text="gmd(revenueTotal(period))"></div>
                        <div class="text-xs text-ink-muted mt-1 truncate">
                            <span class="text-accent">●</span> Orders <span class="tabular-nums" x-text="gmd(revenue[period].orders).replace('GMD ', '')"></span>
                            · <span class="text-amber-600 dark:text-amber-500">●</span> Subs <span class="tabular-nums" x-text="gmd(revenue[period].subscriptions).replace('GMD ', '')"></span>
                        </div>
                    </div>
                @endif
                @if ($activeSubs !== null)
                    <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow">
                        <span class="w-10 h-10 rounded-xl bg-success-soft text-success flex items-center justify-center mb-3">
                            <x-nav-icon name="repeat" class="w-5 h-5" />
                        </span>
                        <div class="font-mono text-xs uppercase tracking-wide text-ink-faint mb-1">Active Subs</div>
                        <div class="text-2xl font-bold text-ink tabular-nums">{{ $activeSubs }}</div>
                    </div>
                @endif
                @if ($pendingOrders !== null)
                    <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow">
                        <span class="w-10 h-10 rounded-xl bg-amber-500/15 text-amber-700 dark:text-amber-300 flex items-center justify-center mb-3">
                            <x-nav-icon name="clipboard" class="w-5 h-5" />
                        </span>
                        <div class="font-mono text-xs uppercase tracking-wide text-ink-faint mb-1">Pending Orders</div>
                        <div class="text-2xl font-bold text-ink tabular-nums" x-text="pendingOrders"></div>
                    </div>
                @endif
                @if ($monthExpenses !== null)
                    <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow">
                        <span class="w-10 h-10 rounded-xl bg-critical-soft text-critical flex items-center justify-center mb-3">
                            <x-nav-icon name="receipt" class="w-5 h-5" />
                        </span>
                        <div class="font-mono text-xs uppercase tracking-wide text-ink-faint mb-1">Expenses (MTD)</div>
                        <div class="text-2xl font-bold text-ink tabular-nums">GMD {{ number_format($monthExpenses, 0) }}</div>
                    </div>
                @endif
            </div>
        @endif

        @if ($damageSnapshot !== null)
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow flex items-center gap-3">
                    <span class="w-10 h-10 rounded-xl bg-critical-soft text-critical flex items-center justify-center flex-none">
                        <x-nav-icon name="alert" class="w-5 h-5" />
                    </span>
                    <div>
                        <div class="font-mono text-xs uppercase tracking-wide text-ink-faint">Pending Review</div>
                        <div class="text-2xl font-bold text-critical tabular-nums">{{ $damageSnapshot['pending'] }}</div>
                    </div>
                </div>

                <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow flex items-center gap-3">
                    <span class="w-10 h-10 rounded-xl bg-success-soft text-success flex items-center justify-center flex-none">
                        <x-nav-icon name="alert" class="w-5 h-5" />
                    </span>
                    <div>
                        <div class="font-mono text-xs uppercase tracking-wide text-ink-faint">Resolved (30d)</div>
                        <div class="text-2xl font-bold text-success tabular-nums">{{ $damageSnapshot['resolved30d'] }}</div>
                    </div>
                </div>
            </div>
        @endif

        {{-- ── Row 3: Customers & Revenue ─────────────────────────────── --}}
        @php
            $showCustomers = $totalCustomers !== null || $walkInCustomers !== null || $subscriptionCustomers !== null;
        @endphp
        @if ($showCustomers || $revenueTrendSeries !== null)
            <x-dashboard-row title="Customers & Revenue" subtitle="Who your customers are and what they bring in" icon="users" tone="amber" id="row-revenue" />

            <div class="flex flex-wrap gap-5 items-stretch">
                @if ($showCustomers)
                    @php
                        $custKnownTotal = ($walkInCustomers ?? 0) + ($subscriptionCustomers ?? 0);
                        $walkInPct = $custKnownTotal > 0 ? round(($walkInCustomers ?? 0) / $custKnownTotal * 100) : 0;
                        $subscriptionPct = $custKnownTotal > 0 ? 100 - $walkInPct : 0;
                        // Ring chart: the subscription share as an arc (r = 54).
                        $ring = 2 * M_PI * 54;
                        $subscriptionArc = round($ring * $subscriptionPct / 100, 1);
                    @endphp
                    <section aria-labelledby="cu-title" data-customers-card class="flex-[0_1_16rem] min-w-[14.5rem] bg-surface border border-line border-t-4 border-t-[#0b1e3f] rounded-2xl p-5 shadow-sm flex flex-col gap-4">
                        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                            <span class="w-9 h-9 rounded-xl bg-pill-bg text-[#0b1e3f] dark:text-ink flex items-center justify-center flex-none">
                                <x-nav-icon name="users" class="w-4.5 h-4.5" />
                            </span>
                            <h3 id="cu-title" class="font-mono text-[14px] uppercase tracking-wide text-ink font-bold flex-1">Customers</h3>
                            @if ($newCustomersThisMonth !== null)
                                <span class="basis-full text-xs font-bold text-success" data-new-customers>+{{ $newCustomersThisMonth }} new this month</span>
                            @endif
                        </div>

                        @if ($totalCustomers !== null)
                            <div class="relative w-[120px] h-[120px] self-center">
                                <svg viewBox="0 0 132 132" class="w-full h-full" role="img" aria-label="{{ $walkInCustomers ?? 0 }} walk-in and {{ $subscriptionCustomers ?? 0 }} subscription customers">
                                    <circle cx="66" cy="66" r="54" fill="none" stroke="currentColor" stroke-width="16" class="text-line-strong" />
                                    @if ($subscriptionArc > 0)
                                        <circle cx="66" cy="66" r="54" fill="none" stroke="currentColor" stroke-width="16" class="text-accent" stroke-linecap="round" stroke-dasharray="{{ $subscriptionArc }} {{ round($ring, 1) }}" transform="rotate(-90 66 66)" />
                                    @endif
                                </svg>
                                <div class="absolute inset-0 flex flex-col items-center justify-center">
                                    <span class="text-3xl font-extrabold text-ink leading-none tabular-nums">{{ $totalCustomers }}</span>
                                    <span class="text-xs text-ink-muted">customers</span>
                                </div>
                            </div>
                        @endif

                        <div class="flex flex-col gap-2">
                            @if ($walkInCustomers !== null)
                                <a href="{{ route('customers.index', ['type' => 'walk_in']) }}" class="flex items-center justify-between gap-2 rounded-xl border border-line px-3 py-2.5 hover:border-ink-faint transition-colors">
                                    <span class="flex items-center gap-1.5 text-xs font-bold text-pill-ink"><span class="w-2.5 h-2.5 rounded-sm bg-line-strong"></span>Walk-in</span>
                                    <span class="flex items-baseline gap-1.5"><span class="text-xl font-extrabold text-ink tabular-nums">{{ $walkInCustomers }}</span><span class="font-mono text-xs text-ink-muted">{{ $walkInPct }}%</span></span>
                                </a>
                            @endif
                            @if ($subscriptionCustomers !== null)
                                <a href="{{ route('customers.index', ['type' => 'subscription']) }}" class="flex items-center justify-between gap-2 rounded-xl border border-accent bg-accent-soft px-3 py-2.5 hover:opacity-90 transition-opacity">
                                    <span class="flex items-center gap-1.5 text-xs font-bold text-accent-ink"><span class="w-2.5 h-2.5 rounded-sm bg-accent"></span>Subscription</span>
                                    <span class="flex items-baseline gap-1.5"><span class="text-xl font-extrabold text-accent-ink tabular-nums">{{ $subscriptionCustomers }}</span><span class="font-mono text-xs text-accent-ink">{{ $subscriptionPct }}%</span></span>
                                </a>
                                @if ($subscribersOnActivePlan !== null && $subscriptionCustomers > 0)
                                    <p class="text-xs text-ink-muted px-1" data-active-plan>{{ $subscribersOnActivePlan === $subscriptionCustomers ? 'All '.$subscriptionCustomers : $subscribersOnActivePlan.' of '.$subscriptionCustomers }} on an active plan</p>
                                @endif
                            @endif
                        </div>

                        <a href="{{ route('customers.index') }}" class="mt-auto text-sm font-bold text-accent-ink hover:underline">All customers →</a>
                    </section>
                @endif

                @if ($revenueSeriesByPeriod !== null)
                    {{--
                        One chart for every period: it reads the shared `period`
                        (same as the Revenue tile) and the same `revenue` totals,
                        so the tile, this total and the legend always agree.
                        The chart instance lives in a plain variable, never in
                        Alpine data (a reactive proxy breaks Chart.js). The
                        canvas sits absolutely inside a flex-1 box so the chart
                        fills the card's height instead of leaving a gap.
                    --}}
                    <section aria-labelledby="rv-title" data-revenue-chart class="flex-[1_1_34rem] min-w-0 bg-surface border border-line rounded-2xl p-6 shadow-sm flex flex-col gap-3.5" x-data="{
                        init() {
                            const series = {{ Js::from($revenueSeriesByPeriod) }};
                            const css = getComputedStyle(document.documentElement);
                            const accent = css.getPropertyValue('--color-accent').trim();
                            const accentSoft = css.getPropertyValue('--color-accent-soft').trim();
                            const amber = document.documentElement.classList.contains('dark') ? '#F59E0B' : '#D97706';
                            const chart = new Chart(this.$refs.canvas.getContext('2d'), {
                                type: 'line',
                                data: {
                                    labels: [],
                                    datasets: [
                                        { label: 'Orders', data: [], borderColor: accent, backgroundColor: accentSoft, fill: true, tension: 0.3, pointRadius: 3 },
                                        { label: 'Subscription fees', data: [], borderColor: amber, backgroundColor: amber, fill: false, tension: 0.3, pointRadius: 3 },
                                    ],
                                },
                                // Shades the latest point (today / this month / this year): the
                                // figures the Revenue tile and the legend show.
                                plugins: [{
                                    id: 'latestBand',
                                    beforeDatasetsDraw(c) {
                                        const meta = c.getDatasetMeta(0);
                                        const last = meta.data[meta.data.length - 1];
                                        if (!last) return;
                                        const prev = meta.data[meta.data.length - 2];
                                        const half = prev ? (last.x - prev.x) / 2 : 20;
                                        const { top, bottom } = c.chartArea;
                                        c.ctx.save();
                                        c.ctx.fillStyle = 'rgba(245, 158, 11, 0.16)';
                                        c.ctx.fillRect(last.x - half, top, half * 2, bottom - top);
                                        c.ctx.restore();
                                    },
                                }],
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    interaction: { mode: 'index', intersect: false },
                                    plugins: { legend: { display: false } },
                                    scales: { y: { beginAtZero: true, ticks: { callback: (v) => 'GMD ' + v } } },
                                },
                            });
                            const show = (p) => {
                                const points = series[p] ?? [];
                                chart.data.labels = points.map((pt) => pt.label);
                                chart.data.datasets[0].data = points.map((pt) => pt.orders);
                                chart.data.datasets[1].data = points.map((pt) => pt.subscriptions);
                                chart.data.datasets.forEach((ds) => { ds.pointRadius = points.map((pt, i) => i === points.length - 1 ? 6 : 3); });
                                chart.update();
                            };
                            show(this.period);
                            this.$watch('period', (p) => show(p));

                            // A live payment lands in each series' latest point (today / this month / this year).
                            window.addEventListener('dashboard-payment', (ev) => {
                                const e = ev.detail;
                                ['day', 'month', 'year'].forEach((p) => {
                                    const points = series[p];
                                    if (!points || !points.length || (p === 'day' && !e.isToday)) return;
                                    const last = points[points.length - 1];
                                    last[e.kind] = parseFloat(last[e.kind]) + parseFloat(e.amount);
                                });
                                show(this.period);
                            });
                        }
                    }">
                        <div class="flex flex-wrap items-center justify-between gap-2.5">
                            <div class="flex items-center gap-2">
                                <x-nav-icon name="analytics" class="!w-[18px] !h-[18px] text-ink" />
                                <h3 id="rv-title" class="font-mono text-[14px] uppercase tracking-wide text-ink font-bold">
                                    Revenue — <span x-text="({ day: 'Last 7 Days', month: '{{ now()->year }} by Month', year: 'By Year' })[period]">{{ ['month' => now()->year.' by Month', 'year' => 'By Year'][$revenueTrendPeriod] ?? 'Last 7 Days' }}</span>
                                </h3>
                            </div>
                            <div class="flex items-center gap-1" role="group" aria-label="Revenue period">
                                @foreach (['day' => 'Day', 'month' => 'Month', 'year' => 'Year'] as $key => $label)
                                    <button type="button" @click="period = '{{ $key }}'" :aria-pressed="period === '{{ $key }}'" class="px-2.5 py-1 rounded-full text-xs font-semibold transition-colors" :class="period === '{{ $key }}' ? 'bg-accent text-white' : 'bg-surface-2 text-ink-muted hover:text-ink'">{{ $label }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div class="flex flex-wrap items-baseline gap-x-5 gap-y-1 text-sm text-ink" data-revenue-legend>
                            <span class="flex items-baseline gap-2"><span class="px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-800 dark:text-amber-300 text-xs font-bold" x-text="({ day: 'Today', month: 'This month', year: 'This year' })[period]">Today</span><span class="text-2xl font-extrabold text-accent-ink tabular-nums" x-text="gmd(revenueTotal(period))">GMD {{ number_format($revenueTrendSeries->last()['total'] ?? 0, 0) }}</span></span>
                            <span class="flex items-center gap-2"><span class="w-3.5 h-1 rounded-full bg-accent" aria-hidden="true"></span>Orders <strong class="font-mono tabular-nums" x-text="gmd(revenue[period].orders)">GMD {{ number_format($revenueTrendSeries->last()['orders'] ?? 0, 0) }}</strong></span>
                            <span class="flex items-center gap-2"><span class="w-3.5 h-1 rounded-full bg-amber-600 dark:bg-amber-500" aria-hidden="true"></span>Subscription fees <strong class="font-mono tabular-nums" x-text="gmd(revenue[period].subscriptions)">GMD {{ number_format($revenueTrendSeries->last()['subscriptions'] ?? 0, 0) }}</strong></span>
                        </div>
                        <div class="relative flex-1 min-h-[260px]">
                            <canvas x-ref="canvas" class="absolute inset-0" role="img" aria-label="Revenue chart: orders in blue, subscription fees in orange"></canvas>
                        </div>
                    </section>
                @endif
            </div>
        @endif
    </div>
</x-app-layout>
