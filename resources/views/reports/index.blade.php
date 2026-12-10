<x-app-layout>
    <x-slot name="header">Reports</x-slot>

    @php
        $money = fn ($n) => 'GMD '.number_format((float) $n, 2);
        $periods = ['day' => 'Today', 'month' => 'This month', 'year' => 'This year', 'all' => 'All time'];
        $rangeLabel = $activePeriod && isset($periods[$activePeriod])
            ? $periods[$activePeriod]
            : \Illuminate\Support\Carbon::parse($from)->format('j M Y').' – '.\Illuminate\Support\Carbon::parse($to)->format('j M Y');
        $leftOver = (float) $revenueTotal - (float) $expensesTotal;

        $damageStatuses = [
            'pending_review' => ['Pending review', 'bg-amber-500'],
            'under_investigation' => ['Under investigation', 'bg-sky-600'],
            'approved' => ['Approved', 'bg-success'],
            'rejected' => ['Rejected', 'bg-critical'],
            'resolved' => ['Resolved', 'bg-slate-500'],
        ];
        $damageTotal = collect(array_keys($damageStatuses))->sum(fn ($s) => $damageByStatus[$s] ?? 0);
        $damageOpen = ($damageByStatus['pending_review'] ?? 0) + ($damageByStatus['under_investigation'] ?? 0);

        // The chart shows the last 31 days that had payments; the table lists them all.
        $chartDays = $revenue->take(-31)->values();
        $chartMax = max(0.01, (float) $chartDays->max('total'));
        $catMax = max(0.01, (float) $expensesByCategory->max());
        $catTones = ['bg-violet-600', 'bg-accent', 'bg-amber-500', 'bg-teal-600', 'bg-pink-600', 'bg-sky-600', 'bg-slate-500'];
        $exportBtn = 'inline-flex items-center gap-1.5 h-10 px-3.5 rounded-lg bg-success text-white text-[13px] font-bold hover:opacity-90';
    @endphp

    <div class="space-y-4">
        @if ($rangeNotice)
            <div class="rounded-xl border border-amber-500/40 bg-amber-500/10 px-4 py-2.5 text-sm text-amber-700 dark:text-amber-300" role="status">{{ $rangeNotice }}</div>
        @endif

        {{-- Period + range --}}
        <div data-report-range class="bg-surface border border-line rounded-2xl px-4 py-3.5 flex flex-wrap items-end gap-3">
            <div role="group" aria-label="Period" class="flex flex-wrap gap-1.5">
                @foreach ($periods as $period => $label)
                    <a href="{{ route('reports.index', ['period' => $period]) }}" @if ($activePeriod === $period) aria-current="true" @endif
                        class="inline-flex items-center h-11 px-4 rounded-xl border-2 text-sm font-bold transition-colors {{ $activePeriod === $period ? 'bg-[#0b1e3f] border-[#0b1e3f] text-white dark:bg-ink dark:border-ink dark:text-surface' : 'bg-surface border-line text-ink hover:border-line-strong' }}">{{ $label }}</a>
                @endforeach
            </div>
            <span class="hidden md:block w-px h-9 bg-line"></span>
            <form method="GET" class="flex flex-wrap items-end gap-3">
                <label class="flex flex-col gap-1 text-xs text-ink-muted">From
                    <input type="date" name="from" value="{{ $from }}" class="h-11 bg-surface border-line-strong text-ink rounded-xl text-sm">
                </label>
                <label class="flex flex-col gap-1 text-xs text-ink-muted">To
                    <input type="date" name="to" value="{{ $to }}" class="h-11 bg-surface border-line-strong text-ink rounded-xl text-sm">
                </label>
                <button type="submit" class="h-11 px-4 rounded-xl bg-[#0b1e3f] dark:bg-accent text-white text-sm font-bold hover:opacity-90">Apply range</button>
            </form>
            <span class="md:ml-auto text-sm text-ink-muted">Showing <strong class="text-ink">{{ $rangeLabel }}</strong></span>
        </div>

        {{-- Headline numbers --}}
        <div data-report-summary class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="rounded-2xl bg-[#0b1e3f] text-white px-4 py-3.5">
                <span class="block text-xs font-bold text-[#9fb0cc]">Money in</span>
                <span class="block font-mono text-xl md:text-2xl font-extrabold tabular-nums mt-0.5">{{ $money($revenueTotal) }}</span>
                <span class="block text-xs text-[#c7d2e5]">{{ $paymentCount }} {{ str('payment')->plural($paymentCount) }}</span>
            </div>
            <div class="rounded-2xl bg-surface border border-line px-4 py-3.5">
                <span class="block text-xs font-bold text-ink-muted">Money out (expenses)</span>
                <span class="block font-mono text-xl font-extrabold text-ink tabular-nums mt-0.5">{{ $money($expensesTotal) }}</span>
                <span class="block text-xs text-ink-muted">{{ $expensesByCategory->count() }} {{ str('category')->plural($expensesByCategory->count()) }}</span>
            </div>
            <div data-left-over class="rounded-2xl border px-4 py-3.5 {{ $leftOver >= 0 ? 'bg-success-soft border-success/30' : 'bg-critical-soft border-critical/30' }}">
                <span class="block text-xs font-bold {{ $leftOver >= 0 ? 'text-success' : 'text-critical' }}">Left over</span>
                <span class="block font-mono text-xl font-extrabold tabular-nums mt-0.5 {{ $leftOver >= 0 ? 'text-success' : 'text-critical' }}">{{ $leftOver < 0 ? '−' : '' }}{{ $money(abs($leftOver)) }}</span>
                <span class="block text-xs {{ $leftOver >= 0 ? 'text-success' : 'text-critical' }}">Money in minus money out</span>
            </div>
            <div class="rounded-2xl bg-surface border border-line px-4 py-3.5">
                <span class="block text-xs font-bold text-ink-muted">Damage reports</span>
                <span class="block font-mono text-xl font-extrabold text-ink tabular-nums mt-0.5">{{ $damageTotal }}</span>
                <span class="block text-xs text-ink-muted">{{ $damageOpen }} still open</span>
            </div>
        </div>

        {{-- Revenue --}}
        <x-dashboard-row title="Revenue by day" subtitle="Completed payments, refunds taken off" icon="chart" tone="navy" />
            <div data-report-revenue class="bg-surface border border-line rounded-2xl p-5">
                <div class="flex justify-end mb-3">
                    <a href="{{ route('reports.export.revenue', ['from' => $from, 'to' => $to]) }}" class="{{ $exportBtn }}">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 4v12M6 10l6 6 6-6M4 20h16"/></svg>
                        Export CSV
                    </a>
                </div>
                @if ($revenue->isEmpty())
                    <p class="text-ink-faint text-sm py-6 text-center">No payments in this range.</p>
                @else
                    <div class="flex flex-wrap gap-5">
                        <div data-revenue-chart role="img" aria-label="Bar chart of revenue per day, {{ $chartDays->count() }} days"
                            class="flex-[999_1_32rem] min-w-0 flex items-end gap-1.5 h-52 border-b border-line pt-2">
                            @foreach ($chartDays as $i => $day)
                                <div class="flex-1 min-w-0 h-full flex flex-col items-center justify-end gap-1" title="{{ $day->day }}: {{ $money($day->total) }}">
                                    <span class="w-full max-w-11 rounded-t-md {{ $loop->last ? 'bg-[#0b1e3f] dark:bg-accent' : 'bg-sky-300 dark:bg-sky-700' }}" style="height: {{ max(2, round((float) $day->total / $chartMax * 150)) }}px"></span>
                                    <span class="text-[10px] text-ink-muted whitespace-nowrap {{ $chartDays->count() > 14 && $i % 3 !== 0 && ! $loop->last ? 'invisible' : '' }}">{{ \Illuminate\Support\Carbon::parse($day->day)->format('j M') }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="flex-[1_1_18rem] min-w-0 max-h-56 overflow-y-auto border border-line rounded-xl">
                            <table class="w-full text-sm">
                                <thead class="bg-surface-2 sticky top-0">
                                    <tr>
                                        <th class="text-left font-mono text-[11px] uppercase tracking-wide text-ink-faint px-3 py-2">Day</th>
                                        <th class="text-left font-mono text-[11px] uppercase tracking-wide text-ink-faint px-3 py-2">Payments</th>
                                        <th class="text-right font-mono text-[11px] uppercase tracking-wide text-ink-faint px-3 py-2">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($revenue->reverse() as $day)
                                        <tr class="border-t border-line">
                                            <td class="px-3 py-2 font-mono text-xs text-ink-muted">{{ $day->day }}</td>
                                            <td class="px-3 py-2 text-ink-muted">{{ $day->count }} {{ str('payment')->plural($day->count) }}</td>
                                            <td class="px-3 py-2 text-right font-mono font-bold tabular-nums text-ink">{{ $money($day->total) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </div>


        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            {{-- Expenses --}}
            <section data-report-expenses class="bg-surface border border-line rounded-2xl p-5">
                <div class="flex items-center justify-between gap-3 mb-4">
                    <h2 class="font-bold text-ink">Expenses by category</h2>
                    <a href="{{ route('reports.export.expenses', ['from' => $from, 'to' => $to]) }}" class="{{ $exportBtn }}">Export CSV</a>
                </div>
                <div class="space-y-3">
                    @forelse ($expensesByCategory->sortDesc() as $categoryName => $total)
                        <div>
                            <div class="flex justify-between text-sm mb-1">
                                <span class="font-bold text-ink">{{ $categoryName }}</span>
                                <span class="font-mono font-bold tabular-nums text-ink">{{ $money($total) }}</span>
                            </div>
                            <div class="h-2.5 rounded-full bg-surface-2 overflow-hidden">
                                <div class="h-full rounded-full {{ $catTones[$loop->index % count($catTones)] }}" style="width: {{ max(2, (float) $total / $catMax * 100) }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-ink-faint text-sm">No expenses in this range.</p>
                    @endforelse
                </div>
            </section>

            {{-- Damage --}}
            <section data-report-damage class="bg-surface border border-line rounded-2xl p-5">
                <div class="flex items-center justify-between gap-3 mb-4">
                    <h2 class="font-bold text-ink">Damage by status</h2>
                    <a href="{{ route('reports.export.damage', ['from' => $from, 'to' => $to]) }}" class="{{ $exportBtn }}">Export CSV</a>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    @php $canSeeDamage = auth()->user()->can('damage.view'); @endphp
                    @foreach ($damageStatuses as $status => [$label, $dot])
                        <a @if ($canSeeDamage) href="{{ route('damage.index', ['status' => $status]) }}" @endif
                            class="flex items-center justify-between gap-2 rounded-xl border border-line px-3.5 py-3 {{ $canSeeDamage ? 'hover:shadow-sm' : '' }}">
                            <span class="flex items-center gap-2 text-sm font-bold text-ink"><span class="w-2.5 h-2.5 rounded-full {{ $dot }}"></span>{{ $label }}</span>
                            <span class="font-mono text-xl font-extrabold tabular-nums text-ink">{{ $damageByStatus[$status] ?? 0 }}</span>
                        </a>
                    @endforeach
                </div>
                @can('damage.view')
                    <p class="text-[13px] text-ink-muted mt-3">Tap a status to open those reports on the Damages page.</p>
                @endcan
            </section>
        </div>
    </div>
</x-app-layout>
