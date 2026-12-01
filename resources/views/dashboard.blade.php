<x-app-layout>
    <x-slot name="header">Dashboard</x-slot>
    <x-slot name="headerActions">
        {{-- Quick jump to the Laundry Terminal, right beside the page title. --}}
        <x-terminal-button />
    </x-slot>

    <div class="bg-surface border border-line rounded-2xl p-8 mb-5 shadow-sm">
        <div class="flex items-center gap-4">
            <span class="w-12 h-12 rounded-full bg-accent text-white flex items-center justify-center text-lg font-bold flex-none shadow-sm">
                {{ Str::substr(auth()->user()->name, 0, 1) }}
            </span>
            <div>
                <p class="text-ink text-lg">
                    Welcome back, <strong>{{ auth()->user()->name }}</strong>.
                </p>
                <p class="text-ink-muted text-sm mt-1">
                    {{ now()->format('l, F j, Y') }}
                </p>
            </div>
        </div>
    </div>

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
        Comments can't go inside the x-data attribute itself -- a double
        quote in one breaks the HTML attribute early and leaks raw JS onto
        the page as visible text.
    --}}
    <div
        x-data="{
            todayRevenue: @js($todayRevenue),
            monthRevenue: @js($monthRevenue),
            yearRevenue: @js($yearRevenue),
            pendingOrders: @js($pendingOrders),
            queueCounts: @js((object) $queueCounts),
            pendingStages: @js(array_values(array_diff(array_keys(\App\Models\Order::STAGE_SEQUENCE), ['completed']))),
            queueStages: @js([...array_keys(\App\Models\Order::STAGE_SEQUENCE), 'collection']),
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

                if (this.todayRevenue !== null) window.Echo.private('dashboard').listen('.payment.received', (e) => {
                    if (this.todayRevenue !== null && e.isToday) {
                        this.todayRevenue = parseFloat(this.todayRevenue) + parseFloat(e.amount);
                    }
                    if (this.monthRevenue !== null) {
                        this.monthRevenue = parseFloat(this.monthRevenue) + parseFloat(e.amount);
                    }
                    if (this.yearRevenue !== null) {
                        this.yearRevenue = parseFloat(this.yearRevenue) + parseFloat(e.amount);
                    }
                });
            }
        }"
    >
        @if ($todayRevenue !== null || $activeSubs !== null || $pendingOrders !== null || $monthExpenses !== null)
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
                @if ($todayRevenue !== null)
                    <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow" x-data="{ period: 'day' }">
                        <div class="flex items-center justify-between mb-3 gap-2">
                            <span class="w-9 h-9 rounded-xl bg-accent-soft text-accent-ink flex items-center justify-center flex-none">
                                <x-nav-icon name="wallet" class="w-4.5 h-4.5" />
                            </span>
                            <div class="flex gap-0.5 bg-surface-2 rounded-full p-0.5 flex-none">
                                <button type="button" @click="period = 'day'" class="px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold uppercase" :class="period === 'day' ? 'bg-accent text-white' : 'text-ink-faint hover:text-ink'">Day</button>
                                <button type="button" @click="period = 'month'" class="px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold uppercase" :class="period === 'month' ? 'bg-accent text-white' : 'text-ink-faint hover:text-ink'">Mo</button>
                                <button type="button" @click="period = 'year'" class="px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold uppercase" :class="period === 'year' ? 'bg-accent text-white' : 'text-ink-faint hover:text-ink'">Yr</button>
                            </div>
                        </div>
                        <div class="font-mono text-xs uppercase tracking-wide text-ink-faint truncate mb-1" x-text="period === 'day' ? 'Today\'s Revenue' : period === 'month' ? 'Revenue (Month)' : 'Revenue (Year)'"></div>
                        <div class="text-2xl font-bold text-accent-ink tabular-nums" x-text="'GMD ' + parseFloat(period === 'day' ? todayRevenue : period === 'month' ? monthRevenue : yearRevenue).toLocaleString(undefined, {minimumFractionDigits: 0, maximumFractionDigits: 0})"></div>
                    </div>
                @endif
                @if ($activeSubs !== null)
                    <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow">
                        <span class="w-9 h-9 rounded-xl bg-success-soft text-success flex items-center justify-center mb-3">
                            <x-nav-icon name="repeat" class="w-4.5 h-4.5" />
                        </span>
                        <div class="font-mono text-xs uppercase tracking-wide text-ink-faint mb-1">Active Subs</div>
                        <div class="text-2xl font-bold text-ink tabular-nums">{{ $activeSubs }}</div>
                    </div>
                @endif
                @if ($pendingOrders !== null)
                    <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow">
                        <span class="w-9 h-9 rounded-xl bg-pill-bg text-pill-ink flex items-center justify-center mb-3">
                            <x-nav-icon name="clipboard" class="w-4.5 h-4.5" />
                        </span>
                        <div class="font-mono text-xs uppercase tracking-wide text-ink-faint mb-1">Pending Orders</div>
                        <div class="text-2xl font-bold text-ink tabular-nums" x-text="pendingOrders"></div>
                    </div>
                @endif
                @if ($monthExpenses !== null)
                    <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow">
                        <span class="w-9 h-9 rounded-xl bg-critical-soft text-critical flex items-center justify-center mb-3">
                            <x-nav-icon name="receipt" class="w-4.5 h-4.5" />
                        </span>
                        <div class="font-mono text-xs uppercase tracking-wide text-ink-faint mb-1">Expenses (MTD)</div>
                        <div class="text-2xl font-bold text-ink tabular-nums">GMD {{ number_format($monthExpenses, 0) }}</div>
                    </div>
                @endif
            </div>
        @endif

        @can('orders.view')
            <div class="bg-surface border border-line rounded-2xl p-6 shadow-sm mb-5">
                <div class="flex items-center gap-2 mb-4">
                    <x-nav-icon name="clipboard" class="!w-[18px] !h-[18px] text-ink" />
                    <div class="font-mono text-[14px] uppercase tracking-wide text-ink font-bold">Laundry Queue</div>
                </div>
                <div class="flex items-stretch flex-wrap gap-y-2">
                    @foreach ([...array_keys(\App\Models\Order::STAGE_SEQUENCE), 'collection'] as $stage)
                        @if (!$loop->first)
                            <div class="flex items-center justify-center flex-none w-4 text-line-strong">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5"><polyline points="9 6 15 12 9 18" /></svg>
                            </div>
                        @endif
                        @php
                            // 'completed' and 'collection' both mean the order
                            // is done (processed, or processed and picked up)
                            // -- a light green reads as "finished" instead of
                            // the same in-progress blue as the active stages.
                            $isDoneStage = in_array($stage, ['completed', 'collection'], true);
                            $activeBg = $isDoneStage ? 'bg-success-soft' : 'bg-accent-soft';
                            $activeText = $isDoneStage ? 'text-success' : 'text-accent-ink';
                            $stageLabel = $stage === 'collection' ? 'Collected' : ucfirst($stage);
                        @endphp
                        <a
                            href="{{ route('orders.index', ['status' => $stage]) }}"
                            class="flex-1 min-w-0 flex flex-col items-center text-center px-1 py-2.5 rounded-xl transition-colors hover:opacity-80"
                            :class="(queueCounts['{{ $stage }}'] ?? 0) > 0 ? '{{ $activeBg }}' : 'bg-surface-2'"
                        >
                            <div
                                class="font-mono text-lg font-bold tabular-nums"
                                :class="(queueCounts['{{ $stage }}'] ?? 0) > 0 ? '{{ $activeText }}' : 'text-ink-faint'"
                                x-text="queueCounts['{{ $stage }}'] ?? 0"
                            ></div>
                            <div class="text-[11px] text-ink-muted mt-0.5 whitespace-nowrap">{{ $stageLabel }}</div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endcan

        @if ($damageSnapshot !== null)
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 mb-5">
                <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow flex items-center gap-3">
                    <span class="w-9 h-9 rounded-xl bg-critical-soft text-critical flex items-center justify-center flex-none">
                        <x-nav-icon name="alert" class="w-4.5 h-4.5" />
                    </span>
                    <div>
                        <div class="font-mono text-xs uppercase tracking-wide text-ink-faint">Pending Review</div>
                        <div class="text-2xl font-bold text-critical tabular-nums">{{ $damageSnapshot['pending'] }}</div>
                    </div>
                </div>

                <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow flex items-center gap-3">
                    <span class="w-9 h-9 rounded-xl bg-success-soft text-success flex items-center justify-center flex-none">
                        <x-nav-icon name="alert" class="w-4.5 h-4.5" />
                    </span>
                    <div>
                        <div class="font-mono text-xs uppercase tracking-wide text-ink-faint">Resolved (30d)</div>
                        <div class="text-2xl font-bold text-success tabular-nums">{{ $damageSnapshot['resolved30d'] }}</div>
                    </div>
                </div>
            </div>
        @endif

        @if ($totalCustomers !== null || $walkInCustomers !== null || $subscriptionCustomers !== null)
            @php
                $custKnownTotal = ($walkInCustomers ?? 0) + ($subscriptionCustomers ?? 0);
                $walkInPct = $custKnownTotal > 0 ? round(($walkInCustomers ?? 0) / $custKnownTotal * 100) : 0;
                $subscriptionPct = $custKnownTotal > 0 ? 100 - $walkInPct : 0;
            @endphp
            <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow mb-5">
                <div class="flex items-center gap-2 mb-3.5">
                    <x-nav-icon name="users" class="!w-[18px] !h-[18px] text-ink" />
                    <div class="font-mono text-[14px] uppercase tracking-wide text-ink font-bold">Customers</div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                    @if ($totalCustomers !== null)
                        <div>
                            <div class="font-mono text-xs uppercase tracking-wide text-ink-faint mb-1">Total</div>
                            <div class="text-lg font-bold text-ink tabular-nums">{{ $totalCustomers }}</div>
                        </div>
                    @endif
                    @if ($walkInCustomers !== null)
                        <div>
                            <div class="font-mono text-xs uppercase tracking-wide text-ink-faint mb-1">Walk-in @if ($custKnownTotal > 0)&middot; {{ $walkInPct }}%@endif</div>
                            <div class="text-lg font-bold text-ink tabular-nums">{{ $walkInCustomers }}</div>
                        </div>
                    @endif
                    @if ($subscriptionCustomers !== null)
                        <div>
                            <div class="font-mono text-xs uppercase tracking-wide text-ink-faint mb-1">Subscription @if ($custKnownTotal > 0)&middot; {{ $subscriptionPct }}%@endif</div>
                            <div class="text-lg font-bold text-accent-ink tabular-nums">{{ $subscriptionCustomers }}</div>
                        </div>
                    @endif
                </div>
                @if ($walkInCustomers !== null && $subscriptionCustomers !== null && $custKnownTotal > 0)
                    <div class="flex h-1.5 rounded-full overflow-hidden mt-3.5 bg-surface-2">
                        <div class="bg-pill-ink" style="width: {{ $walkInPct }}%"></div>
                        <div class="bg-accent" style="width: {{ $subscriptionPct }}%"></div>
                    </div>
                @endif
            </div>
        @endif
    </div>

    @if ($revenueTrendSeries !== null)
        <div class="bg-surface border border-line rounded-2xl p-6 shadow-sm" x-data="{
            init() {
                new Chart(this.$refs.canvas.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: {{ Js::from($revenueTrendSeries->pluck('label')) }},
                        datasets: [{
                            data: {{ Js::from($revenueTrendSeries->pluck('total')) }},
                            borderColor: getComputedStyle(document.documentElement).getPropertyValue('--color-accent').trim(),
                            backgroundColor: getComputedStyle(document.documentElement).getPropertyValue('--color-accent-soft').trim(),
                            fill: true,
                            tension: 0.3,
                            pointRadius: 3,
                        }],
                    },
                    options: {
                        plugins: { legend: { display: false } },
                        scales: {
                            y: { beginAtZero: true, ticks: { callback: (v) => 'GMD ' + v } },
                        },
                    },
                });
            }
        }">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-2">
                    <x-nav-icon name="analytics" class="!w-[18px] !h-[18px] text-ink" />
                    <div class="font-mono text-[14px] uppercase tracking-wide text-ink font-bold">
                        Revenue — {{ ['all' => 'All Time', 'day' => 'Today', 'year' => 'This Year'][$revenueTrendPeriod] ?? 'This Month' }}
                    </div>
                </div>
                <div class="flex items-center gap-1">
                    @foreach (['all' => 'All', 'day' => 'Day', 'month' => 'Month', 'year' => 'Year'] as $period => $label)
                        <a href="{{ route('dashboard', ['period' => $period]) }}" class="px-2.5 py-1 rounded-full text-xs font-semibold transition-colors {{ $revenueTrendPeriod === $period ? 'bg-accent text-white' : 'bg-surface-2 text-ink-muted hover:text-ink' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
            </div>
            <canvas x-ref="canvas" height="80"></canvas>
        </div>
    @endif
</x-app-layout>
