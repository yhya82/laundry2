<x-app-layout>
    <x-slot name="header">Damages</x-slot>

    @php
        // label, tile bar, active ring, next-step label, next-step button style
        $statuses = [
            'pending_review' => ['Pending review', 'bg-amber-500', 'border-amber-500', 'Review', 'bg-[#0b1e3f] text-white dark:bg-ink dark:text-surface'],
            'under_investigation' => ['Under investigation', 'bg-sky-600', 'border-sky-600', 'Decide', 'bg-[#0b1e3f] text-white dark:bg-ink dark:text-surface'],
            'approved' => ['Approved', 'bg-success', 'border-success', 'Record payout', 'bg-success text-white'],
            'rejected' => ['Rejected', 'bg-critical', 'border-critical', 'View', 'border border-line-strong text-ink hover:bg-surface-2'],
            'resolved' => ['Resolved', 'bg-slate-500', 'border-slate-500', 'View', 'border border-line-strong text-ink hover:bg-surface-2'],
        ];
        $link = fn (array $change) => route('damage.index', array_filter(array_merge(['status' => $status, 'sort' => $sort !== 'newest' ? $sort : null, 'q' => $search ?: null], $change)));
        $total = $counts->sum();
        $oldest = $summary['oldestOpen'] ? \Illuminate\Support\Carbon::parse($summary['oldestOpen']) : null;
        $sorts = \App\Http\Controllers\DamageRecordController::SORTS;
    @endphp

    <div class="space-y-4">
        <div data-damage-summary class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <a href="{{ $link(['status' => 'pending_review']) }}" class="block rounded-2xl bg-[#0b1e3f] text-white px-4 py-3.5">
                <span class="block text-xs font-bold text-[#9fb0cc]">Needs a decision</span>
                <span class="block font-mono text-2xl font-extrabold tabular-nums mt-0.5">{{ $summary['open'] }} {{ str('report')->plural($summary['open']) }}</span>
                <span class="block text-xs text-[#c7d2e5]">{{ $oldest ? 'Oldest waiting '.$oldest->diffForHumans(short: true, syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) : 'Nothing waiting' }}</span>
            </a>
            <a href="{{ $link(['status' => 'approved']) }}" class="block rounded-2xl bg-surface border border-line px-4 py-3.5 hover:shadow-sm">
                <span class="block text-xs font-bold text-ink-muted">Approved, not paid out</span>
                <span class="block font-mono text-xl font-extrabold text-ink tabular-nums mt-0.5">{{ $summary['approved'] }} {{ str('report')->plural($summary['approved']) }}</span>
                <span class="block text-xs text-ink-muted">Record cash, store credit or a replacement</span>
            </a>
            <div class="rounded-2xl bg-surface border border-line px-4 py-3.5">
                <span class="block text-xs font-bold text-ink-muted">Paid out this month</span>
                <span class="block font-mono text-xl font-extrabold text-ink tabular-nums mt-0.5">GMD {{ number_format($summary['paidOut'], 2) }}</span>
                <span class="block text-xs text-ink-muted">{{ $summary['resolvedThisMonth'] }} resolved @if ($summary['replacements']) · {{ $summary['replacements'] }} {{ str('replacement')->plural($summary['replacements']) }} @endif</span>
            </div>
        </div>

        <div data-damage-tiles class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-2.5">
            @foreach (['all' => ['All reports', 'bg-[#0b1e3f] dark:bg-ink', 'border-[#0b1e3f] dark:border-ink']] + $statuses as $key => [$label, $bar, $ring])
                @php $on = $key === 'all' ? $status === null : $status === $key; @endphp
                <a href="{{ $link(['status' => $key === 'all' || $on ? null : $key]) }}" data-tile="{{ $key }}" @if ($on) aria-current="true" @endif
                    class="block rounded-2xl px-3.5 py-3 bg-surface transition-shadow {{ $on ? 'border-2 shadow-md '.$ring : 'border border-line hover:shadow-sm' }}">
                    <span class="block w-7 h-1.5 rounded-full mb-2 {{ $bar }}"></span>
                    <span class="block text-xs font-bold text-ink-muted">{{ $label }}</span>
                    <span class="block font-mono text-xl font-extrabold text-ink tabular-nums">{{ $key === 'all' ? $total : ($counts[$key] ?? 0) }}</span>
                </a>
            @endforeach
        </div>

        <section aria-label="Damage reports" class="bg-surface border border-line rounded-2xl overflow-hidden">
            <form method="GET" class="flex flex-wrap items-center gap-2.5 px-4 py-3.5 border-b border-line">
                @if ($status)
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif
                <label class="relative flex-[1_1_24rem] min-w-0">
                    <span class="sr-only">Search damages</span>
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-ink-faint" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                    <input type="search" name="q" value="{{ $search }}" placeholder="Search customer, order number or item…" data-damage-search
                        class="w-full h-10 pl-9 pr-3 bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-lg text-sm">
                </label>
                @if ($search !== '')
                    <a href="{{ $link(['q' => null]) }}" class="text-sm text-ink-muted hover:text-ink">Clear</a>
                @endif
                <label class="flex items-center gap-1.5 text-sm text-ink-muted">Sort
                    <select name="sort" onchange="this.form.submit()" data-damage-sort class="h-10 bg-surface border-line-strong text-ink rounded-lg text-sm font-semibold focus:border-accent focus:ring-accent">
                        @foreach ($sorts as $value => $label)
                            <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <span class="text-sm text-ink-muted">Showing <strong class="text-ink">{{ $status ? $statuses[$status][0] : 'All reports' }}</strong></span>
            </form>

            {{-- Desktop table --}}
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-sm min-w-[60rem]">
                    <thead class="bg-surface-2">
                        <tr>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Reported</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Item</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Customer &amp; order</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Type</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Reported by</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Status</th>
                            <th class="text-right font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Next step</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($damageRecords as $damage)
                            @php
                                [, , , $next, $nextTone] = $statuses[$damage->status] ?? $statuses['resolved'];
                                $waiting = in_array($damage->status, ['pending_review', 'under_investigation'], true) && $damage->created_at->lt(now()->subDays(2));
                            @endphp
                            <tr data-row="{{ $damage->id }}" class="border-t border-line hover:bg-surface-2">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="block text-[13px] font-bold {{ $waiting ? 'text-amber-700 dark:text-amber-300' : 'text-ink' }}" @if ($waiting) data-waiting @endif>{{ $damage->created_at->diffForHumans(short: true) }}</span>
                                    <span class="block font-mono text-[11px] text-ink-muted">{{ $damage->created_at->format('Y-m-d H:i') }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="flex items-center gap-2.5">
                                        @if ($damage->photo_path)
                                            <img src="{{ route('damage.photo', $damage) }}" alt="" loading="lazy" class="w-10 h-10 rounded-lg object-cover border border-line shrink-0">
                                        @else
                                            <span class="w-10 h-10 rounded-lg bg-surface-2 text-ink-faint flex items-center justify-center shrink-0" title="No photo">
                                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h3l2-3h6l2 3h3v13H4z"/><circle cx="12" cy="13" r="4"/></svg>
                                            </span>
                                        @endif
                                        <span>
                                            <span class="block font-bold text-ink">{{ $damage->itemLabel() }}</span>
                                            <span class="block text-xs text-ink-muted">at {{ ucfirst($damage->stage_at_report ?? '—') }}</span>
                                        </span>
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="block font-bold text-ink">{{ $damage->order->customer->full_name }}</span>
                                    <a href="{{ route('orders.show', $damage->order) }}" class="font-mono text-xs font-bold text-accent-ink hover:underline">{{ $damage->order->order_number }}</a>
                                </td>
                                <td class="px-4 py-3 text-ink-muted">{{ $damage->damageType->name }}</td>
                                <td class="px-4 py-3 text-ink-muted">{{ $damage->reportedBy?->name ?? '—' }}</td>
                                <td class="px-4 py-3"><x-status-pill :status="$damage->status" /></td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('damage.show', $damage) }}" data-next-step class="inline-flex items-center h-9 px-3.5 rounded-lg text-[13px] font-bold whitespace-nowrap {{ $nextTone }}">{{ $next }}</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-10 text-center text-ink-faint text-sm">No damage reports{{ $status || $search !== '' ? ' match this filter' : '' }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Phone cards --}}
            <div class="md:hidden divide-y divide-line">
                @forelse ($damageRecords as $damage)
                    @php [, , , $next, $nextTone] = $statuses[$damage->status] ?? $statuses['resolved']; @endphp
                    <div class="p-4 space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-ink">{{ $damage->itemLabel() }}</span>
                            <x-status-pill :status="$damage->status" />
                        </div>
                        <div class="text-sm text-ink-muted">{{ $damage->order->customer->full_name }} · <span class="font-mono">{{ $damage->order->order_number }}</span> · {{ $damage->damageType->name }}</div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs text-ink-faint">{{ $damage->reportedBy?->name ?? '—' }} · {{ $damage->created_at->diffForHumans(short: true) }}</span>
                            <a href="{{ route('damage.show', $damage) }}" class="inline-flex items-center h-9 px-3.5 rounded-lg text-[13px] font-bold {{ $nextTone }}">{{ $next }}</a>
                        </div>
                    </div>
                @empty
                    <div class="p-10 text-center text-ink-faint text-sm">No damage reports.</div>
                @endforelse
            </div>
        </section>

        <div>{{ $damageRecords->links() }}</div>

        <p class="text-sm text-ink-muted">New damage reports are made from an order's page (Report damage), so they always belong to an order.</p>
    </div>
</x-app-layout>
