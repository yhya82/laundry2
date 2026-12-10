<x-app-layout>
    <x-slot name="header">Payments</x-slot>

    @php
        $methods = [
            'cash' => ['Cash', 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-200', 'bg-emerald-600', 'border-emerald-600'],
            'wave' => ['Wave', 'bg-sky-50 text-sky-700 dark:bg-sky-950 dark:text-sky-200', 'bg-sky-600', 'border-sky-600'],
            'aps' => ['APS', 'bg-violet-50 text-violet-700 dark:bg-violet-950 dark:text-violet-200', 'bg-violet-600', 'border-violet-600'],
            'other' => ['Other', 'bg-surface-2 text-ink-muted', 'bg-slate-400', 'border-slate-400'],
            'refunds' => ['Refunds', '', 'bg-critical', 'border-critical'],
        ];
        $statusNames = ['completed' => 'Completed', 'partially_refunded' => 'Partly refunded', 'refunded' => 'Refunded'];
        $statusTones = [
            'completed' => 'bg-success-soft text-success',
            'partially_refunded' => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
            'refunded' => 'bg-critical-soft text-critical',
        ];
        $avatarTones = ['bg-accent', 'bg-success', 'bg-amber-600', 'bg-[#0b1e3f]', 'bg-violet-600'];
        $money = fn ($n) => 'GMD '.number_format((float) $n, 2);
        $link = fn (array $change) => route('payments.index', array_filter(array_merge(['tile' => $tile, 'when' => $when !== 'all' ? $when : null, 'q' => request('q') ?: null], $change)));
        $splitTotal = max(0.01, $summary['split']->sum());
        $periods = \App\Http\Controllers\PaymentController::PERIODS;
    @endphp

    <div
        x-data="{
            tones: {{ Js::from($statusTones) }},
            labels: {{ Js::from($statusNames) }},
            init() {
                window.Echo.private('payments').listen('.payment.status-changed', (e) => {
                    document.querySelectorAll('[data-payment-status=\'' + e.paymentId + '\']').forEach((el) => {
                        el.className = 'inline-flex text-xs font-bold px-2.5 py-1 rounded-full whitespace-nowrap ' + (this.tones[e.toStatus] || this.tones.completed);
                        el.textContent = this.labels[e.toStatus] || e.toStatus;
                    });
                });
            }
        }"
        class="space-y-4"
    >
        {{-- Money in --}}
        <div data-payment-summary class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div class="rounded-2xl bg-[#0b1e3f] text-white px-4 py-3.5">
                <span class="block text-xs font-bold text-[#9fb0cc]">Taken today</span>
                <span data-today class="block font-mono text-2xl font-extrabold tabular-nums mt-0.5">{{ $money($summary['today'][0]) }}</span>
                <span class="block text-xs text-[#c7d2e5]">{{ $summary['today'][1] }} {{ str('payment')->plural($summary['today'][1]) }}@if ($summary['today'][2]) · {{ $summary['today'][2] }} used store credit @endif</span>
            </div>
            <div class="rounded-2xl bg-surface border border-line px-4 py-3.5">
                <span class="block text-xs font-bold text-ink-muted">This week</span>
                <span class="block font-mono text-xl font-extrabold text-ink tabular-nums mt-0.5">{{ $money($summary['week'][0]) }}</span>
                <span class="block text-xs text-ink-muted">{{ $summary['week'][1] }} {{ str('payment')->plural($summary['week'][1]) }}</span>
            </div>
            <div class="rounded-2xl bg-surface border border-line px-4 py-3.5">
                <span class="block text-xs font-bold text-ink-muted">This month</span>
                <span class="block font-mono text-xl font-extrabold text-ink tabular-nums mt-0.5">{{ $money($summary['month'][0]) }}</span>
                <span data-method-split class="flex h-2 rounded-full overflow-hidden bg-surface-2 mt-2"
                    aria-label="Split by method: {{ collect(['cash', 'wave', 'aps', 'other'])->map(fn ($m) => $methods[$m][0].' '.round(($summary['split'][$m] ?? 0) / $splitTotal * 100).'%')->join(', ') }}">
                    @foreach (['cash', 'wave', 'aps', 'other'] as $m)
                        @if (($summary['split'][$m] ?? 0) > 0)
                            <span class="{{ $methods[$m][2] }}" style="width: {{ ($summary['split'][$m] / $splitTotal) * 100 }}%" title="{{ $methods[$m][0] }}: {{ $money($summary['split'][$m]) }}"></span>
                        @endif
                    @endforeach
                </span>
            </div>
        </div>

        {{-- Filter tiles: one per method, plus refunds. --}}
        <div data-payment-tiles class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-2.5">
            @foreach (['all' => ['All methods', '', 'bg-[#0b1e3f] dark:bg-ink', 'border-[#0b1e3f] dark:border-ink']] + $methods as $key => [$label, , $bar, $ring])
                @php $on = $key === 'all' ? $tile === null : $tile === $key; @endphp
                <a href="{{ $link(['tile' => $key === 'all' || $on ? null : $key]) }}" data-tile="{{ $key }}" @if ($on) aria-current="true" @endif
                    class="block rounded-2xl px-3.5 py-3 bg-surface transition-shadow {{ $on ? 'border-2 shadow-md '.$ring : 'border border-line hover:shadow-sm' }}">
                    <span class="block w-7 h-1.5 rounded-full mb-2 {{ $bar }}"></span>
                    <span class="block text-xs font-bold {{ $key === 'refunds' ? 'text-critical' : 'text-ink-muted' }}">{{ $label }}</span>
                    <span class="block font-mono text-base font-extrabold text-ink tabular-nums">{{ $money($tiles[$key]['sum']) }}</span>
                    <span class="block text-xs text-ink-muted">{{ $tiles[$key]['count'] }} {{ str('payment')->plural($tiles[$key]['count']) }}</span>
                </a>
            @endforeach
        </div>

        <section aria-label="Payment list" class="bg-surface border border-line rounded-2xl overflow-hidden">
            <form method="GET" class="flex flex-wrap items-center gap-2.5 px-4 py-3.5 border-b border-line">
                @if ($tile)
                    <input type="hidden" name="tile" value="{{ $tile }}">
                @endif
                <label class="relative flex-[1_1_24rem] min-w-0">
                    <span class="sr-only">Search payments</span>
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-ink-faint" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="Search customer or order number…" data-payment-search
                        class="w-full h-10 pl-9 pr-3 bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-lg text-sm">
                </label>
                @if (request('q'))
                    <a href="{{ $link(['q' => null]) }}" class="text-sm text-ink-muted hover:text-ink">Clear</a>
                @endif
                <label class="flex items-center gap-1.5 text-sm text-ink-muted">When
                    <select name="when" onchange="this.form.submit()" data-payment-when class="h-10 bg-surface border-line-strong text-ink rounded-lg text-sm font-semibold focus:border-accent focus:ring-accent">
                        @foreach ($periods as $value => $label)
                            <option value="{{ $value }}" @selected($when === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <span class="text-sm text-ink-muted">Showing <strong class="text-ink">{{ $tile ? $methods[$tile][0] : 'All methods' }}</strong> · {{ $periods[$when] }}</span>
            </form>

            {{-- Desktop table --}}
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-sm min-w-[56rem]">
                    <thead class="bg-surface-2">
                        <tr>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">When</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Customer</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">For</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Method</th>
                            <th class="text-right font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Amount</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($payments as $payment)
                            @php
                                $customer = $payment->order?->customer ?? $payment->subscription?->customer;
                                $initials = collect(explode(' ', $customer?->full_name ?? '?'))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
                                [$mLabel, $mTone, $mDot] = $methods[$payment->method] ?? [ucfirst($payment->method), 'bg-surface-2 text-ink-muted', 'bg-slate-400'];
                            @endphp
                            <tr data-row="{{ $payment->id }}" class="border-t border-line {{ $payment->status === 'refunded' ? 'opacity-70' : 'hover:bg-surface-2' }}">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="block text-[13px] font-semibold text-ink">{{ $payment->created_at->diffForHumans(short: true) }}</span>
                                    <span class="block font-mono text-[11px] text-ink-muted">{{ $payment->created_at->format('Y-m-d H:i') }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    @if ($customer)
                                        <span class="flex items-center gap-2.5">
                                            <span class="w-8 h-8 shrink-0 rounded-full text-white text-xs font-extrabold flex items-center justify-center {{ $avatarTones[$customer->id % count($avatarTones)] }}">{{ $initials }}</span>
                                            <span class="font-bold text-ink truncate">{{ $customer->full_name }}</span>
                                        </span>
                                    @else
                                        <span class="text-ink-faint">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($payment->order)
                                        <a href="{{ route('orders.show', $payment->order) }}" class="font-mono text-[13px] font-bold text-accent-ink hover:underline">{{ $payment->order->order_number }}</a>
                                        <span class="block text-xs text-ink-muted">{{ $payment->order->status === 'cancelled' ? 'Cancelled order' : ($payment->order->order_source === 'subscription' ? 'Subscription pickup' : 'Walk-in order') }}</span>
                                    @elseif ($payment->subscription)
                                        <a href="{{ route('subscriptions.show', $payment->subscription) }}" class="font-bold text-accent-ink hover:underline">Subscription</a>
                                        @if ($payment->subscriptionCycle)
                                            <span class="block text-xs text-ink-muted">{{ $payment->subscriptionCycle->starts_on->format('M Y') }} cycle</span>
                                        @endif
                                    @else
                                        <span class="text-ink-faint">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span data-method="{{ $payment->method }}" class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full {{ $mTone }}"><span class="w-1.5 h-1.5 rounded-full {{ $mDot }}"></span>{{ $payment->methodLabel() }}</span>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <span class="block font-mono font-bold text-ink tabular-nums">{{ $money($payment->amount) }}</span>
                                    @if ($payment->credit_applied > 0)
                                        <span class="block text-xs text-ink-muted">+ {{ number_format($payment->credit_applied, 2) }} credit</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span data-payment-status="{{ $payment->id }}" class="inline-flex text-xs font-bold px-2.5 py-1 rounded-full whitespace-nowrap {{ $statusTones[$payment->status] ?? $statusTones['completed'] }}">{{ $statusNames[$payment->status] ?? ucfirst($payment->status) }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-10 text-center text-ink-faint text-sm">No payments here.</td></tr>
                        @endforelse
                    </tbody>
                    @if ($payments->isNotEmpty())
                        <tfoot>
                            <tr class="border-t border-line bg-surface-2">
                                <td colspan="4" class="px-4 py-3 font-mono text-xs font-bold uppercase tracking-wide text-ink-muted">Shown total</td>
                                <td data-shown-total class="px-4 py-3 text-right font-mono font-bold text-ink tabular-nums">{{ $money($payments->sum('amount')) }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>

            {{-- Phone cards --}}
            <div class="md:hidden divide-y divide-line">
                @forelse ($payments as $payment)
                    @php
                        $customer = $payment->order?->customer ?? $payment->subscription?->customer;
                        [$mLabel, $mTone, $mDot] = $methods[$payment->method] ?? [ucfirst($payment->method), 'bg-surface-2 text-ink-muted', 'bg-slate-400'];
                    @endphp
                    <div class="p-4">
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <span class="font-bold text-ink truncate">{{ $customer?->full_name ?? '—' }}</span>
                            <span data-payment-status="{{ $payment->id }}" class="inline-flex text-xs font-bold px-2.5 py-1 rounded-full whitespace-nowrap {{ $statusTones[$payment->status] ?? $statusTones['completed'] }}">{{ $statusNames[$payment->status] ?? ucfirst($payment->status) }}</span>
                        </div>
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-ink-muted">
                                @if ($payment->order)
                                    <a href="{{ route('orders.show', $payment->order) }}" class="font-mono text-accent-ink">{{ $payment->order->order_number }}</a>
                                @elseif ($payment->subscription)
                                    <a href="{{ route('subscriptions.show', $payment->subscription) }}" class="text-accent-ink">Subscription</a>
                                @endif
                                · <span class="inline-flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full {{ $mDot }}"></span>{{ $payment->methodLabel() }}</span>
                            </span>
                            <span class="font-mono font-bold text-ink">{{ $money($payment->amount) }}</span>
                        </div>
                        <div class="font-mono text-xs text-ink-muted mt-1">{{ $payment->created_at->format('Y-m-d H:i') }}</div>
                    </div>
                @empty
                    <div class="p-10 text-center text-ink-faint text-sm">No payments here.</div>
                @endforelse
            </div>

            @if ($payments->hasPages())
                <div class="px-4 py-3 border-t border-line">{{ $payments->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
