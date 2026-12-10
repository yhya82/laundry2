<x-app-layout>
    <x-slot name="header">{{ $subscription->customer?->full_name ?? 'Deleted customer' }} — {{ $subscription->subscriptionPackage->name }}</x-slot>
    <x-slot name="headerActions">
        @if ($subscription->customer)
            <a href="{{ route('customers.show', $subscription->customer) }}" class="inline-flex items-center gap-2 h-9 px-3 rounded-lg border border-white/40 text-sm font-semibold text-white hover:bg-white/15 transition-colors">
                <x-nav-icon name="user" class="w-4 h-4 text-amber-400" />
                Customer profile
            </a>
        @endif
        @can('subscriptions.manage')
            @if ($canEdit)
                <button type="button" x-data @click="$dispatch('open-panel', 'edit-subscription-{{ $subscription->id }}')" data-edit-subscription class="inline-flex items-center gap-2 h-9 px-3 rounded-lg bg-white text-[#0b1e3f] text-sm font-bold hover:bg-white/90 transition-colors">
                    <x-nav-icon name="edit" class="w-4 h-4" />
                    Edit
                </button>
            @endif
        @endcan
    </x-slot>

    <x-breadcrumbs :items="[
        ['label' => 'Customers', 'url' => route('customers.index')],
        ['label' => $subscription->customer?->full_name ?? 'Deleted customer', 'url' => $subscription->customer ? route('customers.show', $subscription->customer) : null],
        ['label' => $subscription->subscriptionPackage->name, 'url' => null],
    ]" />

    @php
        $customer = $subscription->customer;
        $package = $subscription->subscriptionPackage;
        $scheduled = $subscription->collection_type === 'scheduled';
        $statusPill = [
            'active' => ['Active', 'bg-success-soft text-success', 'bg-success'],
            'paused' => ['Paused', 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200', 'bg-amber-500'],
            'cancelled' => ['Cancelled', 'bg-surface-2 text-ink-muted', 'bg-line-strong'],
        ][$subscription->status] ?? [ucfirst($subscription->status), 'bg-surface-2 text-ink-muted', 'bg-line-strong'];
        $pickupNames = ['scheduled' => 'Scheduled', 'collected' => 'Collected', 'cancelled' => 'Cancelled', 'subscription_cancelled' => 'Sub. cancelled'];
        $pickupTones = [
            'scheduled' => ['bg-accent-soft text-accent-ink', 'bg-accent'],
            'collected' => ['bg-success-soft text-success', 'bg-success'],
            'cancelled' => ['bg-surface-2 text-ink-muted', 'bg-line-strong'],
            'subscription_cancelled' => ['bg-critical-soft text-critical', 'bg-critical'],
        ];
        $initials = collect(explode(' ', $customer?->full_name ?? '?'))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
        $clothesUsed = $currentCycle?->clothesCollected() ?? 0;
        $clothesMax = $currentCycle?->max_clothes_snapshot ?? 0;
        $cycleDue = $currentCycle?->balanceDue() ?? 0;
        $visitPct = $cycleCollectionsTotal ? (int) round($cycleCollectionsCompleted / $cycleCollectionsTotal * 100) : 0;
        $clothesPct = $clothesMax ? min(100, (int) round($clothesUsed / $clothesMax * 100)) : 0;
        $visitLine = function ($collection) use ($subscription) {
            $siblings = $subscription->collections
                ->where('subscription_cycle_id', $collection->subscription_cycle_id)
                ->sortBy(fn ($c) => [$c->scheduled_date === null ? 1 : 0, $c->scheduled_date?->timestamp ?? 0, $c->id])
                ->values();

            return 'Visit '.($siblings->search(fn ($c) => $c->id === $collection->id) + 1).' of '.$siblings->count();
        };
    @endphp

    <div class="space-y-6">
        {{-- Who and what --}}
        <section data-subscription-header class="bg-surface border border-line rounded-2xl p-5 flex flex-wrap items-center gap-4">
            <span class="w-12 h-12 shrink-0 rounded-full bg-violet-600 text-white font-extrabold flex items-center justify-center">{{ $initials }}</span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    @if ($customer)
                        <a href="{{ route('customers.show', $customer) }}" class="text-lg font-extrabold text-ink hover:text-accent-ink">{{ $customer->full_name }}</a>
                    @else
                        <span class="text-lg font-extrabold text-ink-faint">Deleted customer</span>
                    @endif
                    <span data-status-pill class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full {{ $statusPill[1] }}"><span class="w-1.5 h-1.5 rounded-full {{ $statusPill[2] }}"></span>{{ $statusPill[0] }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-2 mt-1 text-sm text-ink-muted">
                    <span class="font-semibold text-ink">{{ $package->name }}</span>
                    <span class="text-[11px] font-bold px-2 py-0.5 rounded-md {{ $scheduled ? 'bg-accent-soft text-accent-ink' : 'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-200' }}">
                        {{ $scheduled ? 'Scheduled · '.$subscription->collections_per_month.'×/month' : 'Anytime · '.$subscription->collections_per_month.' '.str('visit')->plural($subscription->collections_per_month) }}
                    </span>
                    <span>Started {{ $subscription->start_date->format('j M Y') }}</span>
                    {{-- end_date only applies to scheduled subscriptions; a non-scheduled one keeps any old value, hidden. --}}
                    @if ($scheduled && $subscription->end_date)
                        <span>· Ends {{ $subscription->end_date->format('j M Y') }}</span>
                    @endif
                    @if ($customer?->phone)
                        <span class="font-mono text-xs">· {{ $customer->phone }}</span>
                    @endif
                </div>
            </div>

            @can('subscriptions.manage')
                @if ($subscription->status !== 'cancelled')
                    <div class="flex items-center gap-2" data-subscription-actions>
                        @if ($subscription->status === 'active')
                            <form method="POST" action="{{ route('subscriptions.pause', $subscription) }}">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-1.5 h-10 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">
                                    <x-nav-icon name="pause" class="w-4 h-4 text-amber-600" />
                                    Pause
                                </button>
                            </form>
                        @elseif ($subscription->status === 'paused')
                            <form method="POST" action="{{ route('subscriptions.resume', $subscription) }}">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-1.5 h-10 px-4 rounded-lg bg-success text-white text-sm font-bold hover:opacity-90">
                                    <x-nav-icon name="play" class="w-4 h-4" />
                                    Resume
                                </button>
                            </form>
                        @endif
                        @php $cancelBalanceDue = $subscription->cycles->sum(fn ($c) => $c->balanceDue()); @endphp
                        <form method="POST" action="{{ route('subscriptions.cancel', $subscription) }}" onsubmit="return confirm('{{ $cancelBalanceDue > 0 ? 'This subscription still has GMD '.number_format($cancelBalanceDue, 2).' outstanding. Cancel anyway? This cannot be undone.' : 'Cancel this subscription? This cannot be undone.' }}')">
                            @csrf
                            <button type="submit" class="inline-flex items-center gap-1.5 h-10 px-4 rounded-lg border border-red-200 dark:border-red-900 text-critical text-sm font-bold hover:bg-critical hover:text-white transition-colors">
                                <x-nav-icon name="x" class="w-4 h-4" />
                                Cancel
                            </button>
                        </form>
                    </div>
                @endif
            @endcan
        </section>

        {{-- This cycle at a glance --}}
        <div data-subscription-tiles class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="bg-surface border border-line rounded-2xl px-4 py-3.5">
                <span class="block w-7 h-1.5 rounded-full mb-2 bg-violet-600"></span>
                <span class="block text-xs font-bold text-ink-muted">Monthly</span>
                <span class="block font-mono text-xl font-extrabold text-ink tabular-nums">GMD {{ number_format($package->monthly_price, 2) }}</span>
                <span class="block text-xs text-ink-muted">{{ $package->clothes_allowance }} items a pickup</span>
            </div>
            <div class="bg-surface border border-line rounded-2xl px-4 py-3.5">
                <span class="block w-7 h-1.5 rounded-full mb-2 bg-accent"></span>
                <span class="block text-xs font-bold text-ink-muted">Pickups this cycle</span>
                @if ($currentCycle)
                    <span data-tile-visits class="block text-xl font-extrabold text-ink">{{ $cycleCollectionsCompleted }} <span class="text-sm font-bold text-ink-muted">completed of {{ $cycleCollectionsTotal }} planned</span></span>
                    <span class="block h-1.5 rounded-full bg-surface-2 overflow-hidden mt-1.5"><span class="block h-full bg-accent rounded-full" style="width: {{ $visitPct }}%"></span></span>
                    <span class="block text-xs text-ink-muted mt-1">{{ $currentCycle->starts_on->format('M d') }}@if ($currentCycle->ends_on) – {{ $currentCycle->ends_on->format('M d') }}@endif · {{ $scheduled ? 'Scheduled' : 'Non-scheduled' }}</span>
                @else
                    <span class="block text-sm text-ink-faint mt-1">No active cycle for this subscription.</span>
                @endif
            </div>
            <div class="bg-surface border border-line rounded-2xl px-4 py-3.5">
                <span class="block w-7 h-1.5 rounded-full mb-2 {{ $clothesUsed > $clothesMax ? 'bg-critical' : 'bg-teal-600' }}"></span>
                <span class="block text-xs font-bold text-ink-muted">Clothes used</span>
                @if ($currentCycle)
                    <span data-tile-clothes class="block text-xl font-extrabold {{ $clothesUsed > $clothesMax ? 'text-critical' : 'text-ink' }}">{{ $clothesUsed }} <span class="text-sm font-bold text-ink-muted">/ {{ $clothesMax }}</span></span>
                    <span class="block h-1.5 rounded-full bg-surface-2 overflow-hidden mt-1.5"><span class="block h-full rounded-full {{ $clothesUsed > $clothesMax ? 'bg-critical' : 'bg-teal-600' }}" style="width: {{ $clothesPct }}%"></span></span>
                    <span class="block text-xs mt-1 {{ $clothesUsed > $clothesMax ? 'text-critical font-semibold' : 'text-ink-muted' }}">
                        {{ $clothesUsed > $clothesMax ? '+'.($clothesUsed - $clothesMax).' over the cycle limit' : ($clothesMax - $clothesUsed).' left this cycle' }}
                    </span>
                @else
                    <span class="block text-sm text-ink-faint mt-1">—</span>
                @endif
            </div>
            <div class="rounded-2xl px-4 py-3.5 border {{ $cycleDue > 0 ? 'bg-red-50 dark:bg-red-950/40 border-red-200 dark:border-red-900' : 'bg-surface border-line' }}">
                <span class="block w-7 h-1.5 rounded-full mb-2 {{ $cycleDue > 0 ? 'bg-critical' : 'bg-success' }}"></span>
                <span class="block text-xs font-bold {{ $cycleDue > 0 ? 'text-critical' : 'text-ink-muted' }}">Cycle balance</span>
                @if ($cycleDue > 0)
                    <span data-tile-due class="block font-mono text-xl font-extrabold text-critical tabular-nums">GMD {{ number_format($cycleDue, 2) }} due</span>
                    @can('payments.manage')
                        <button type="button" @click="$dispatch('open-panel', 'record-cycle-payment-{{ $currentCycle->id }}')" class="mt-1.5 inline-flex items-center h-8 px-3 rounded-lg bg-critical text-white text-xs font-bold hover:opacity-90">Pay now</button>
                    @endcan
                @else
                    <span data-tile-due class="block text-xl font-extrabold text-success">{{ $currentCycle ? 'Payment completed' : '—' }}</span>
                @endif
            </div>
        </div>

        @can('subscriptions.manage')
            @if ($needsRenewal)
                <section data-renewal class="flex flex-wrap items-center gap-4 rounded-2xl border border-accent bg-accent-soft p-4">
                    <x-nav-icon name="repeat" class="w-6 h-6 text-accent-ink" />
                    <div class="flex-1 min-w-[14rem]">
                        <p class="text-sm text-accent-ink font-bold">This cycle's collections are all resolved.</p>
                        <p class="text-xs text-ink-muted mt-0.5">Nothing continues automatically — renew to start the next cycle.</p>
                    </div>
                    @if ($hasOutstandingBalance)
                        <div class="w-full"><x-renew-blocked-notice :customer="$subscription->customer" /></div>
                    @else
                        <button type="button" @click="$dispatch('open-panel', 'renew-cycle-{{ $subscription->id }}')" class="inline-flex items-center gap-1.5 h-10 px-4 rounded-lg bg-accent text-white text-sm font-bold hover:opacity-90">
                            <x-nav-icon name="repeat" class="w-4 h-4" />
                            Renew
                        </button>
                        <x-renew-cycle-modal :subscription="$subscription" :packages="$packages" />
                    @endif
                </section>
            @endif
        @endcan

        {{-- Pickups --}}
        <section class="space-y-3" data-row-pickups>
            <x-dashboard-row title="Collection History" subtitle="every pickup on this subscription" icon="truck" tone="blue" />
            <div class="bg-surface border border-line rounded-2xl overflow-hidden divide-y divide-line">
                @forelse ($subscription->collections as $collection)
                    @php
                        $date = $collection->scheduled_date;
                        $live = $collection->status === 'scheduled';
                        [$pillTone, $pillDot] = $pickupTones[$collection->status] ?? $pickupTones['cancelled'];
                        $badge = match (true) {
                            ! $live => 'bg-surface-2 text-ink-muted',
                            $date === null => 'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-200',
                            $date->isToday() => 'bg-amber-500 text-white',
                            default => 'bg-accent-soft text-accent-ink',
                        };
                    @endphp
                    <div data-pickup="{{ $collection->id }}" class="flex flex-wrap items-center gap-3 px-4 py-3 {{ $live ? '' : 'opacity-80' }}">
                        <span class="w-11 h-12 shrink-0 rounded-xl flex flex-col items-center justify-center leading-none {{ $badge }}">
                            <span class="text-base font-extrabold">{{ $date?->format('d') ?? 'Any' }}</span>
                            <span class="text-[10px] font-bold uppercase mt-0.5">{{ $date?->format('M') ?? 'time' }}</span>
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-bold text-ink">{{ $date?->format('D j M Y') ?? 'Anytime' }}</span>
                                <span class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full {{ $pillTone }}"><span class="w-1.5 h-1.5 rounded-full {{ $pillDot }}"></span>{{ $pickupNames[$collection->status] ?? ucfirst($collection->status) }}</span>
                            </div>
                            <div class="text-xs text-ink-muted mt-0.5">
                                {{ $visitLine($collection) }}
                                @if ($collection->collected_at)
                                    · Collected {{ $collection->collected_at->format('Y-m-d H:i') }}
                                @endif
                                @if ($collection->status === 'cancelled')
                                    · {{ $collection->cancellation_reason }}
                                    @if ($collection->combinedInto)
                                        — combined into {{ $collection->combinedInto->scheduled_date?->format('Y-m-d') ?? 'anytime pickup #'.$collection->combinedInto->id }}
                                    @endif
                                @endif
                            </div>
                        </div>
                        @if ($live)
                            @can('collections.manage')
                                @if ($subscription->status === 'active')
                                    <div class="flex items-center gap-1.5">
                                        <a href="{{ route('collections.collect', $collection) }}" data-collect class="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-lg bg-success text-white text-xs font-bold hover:opacity-90">
                                            <x-nav-icon name="check" class="w-3.5 h-3.5" />
                                            Collect
                                        </a>
                                        <button type="button" @click="$dispatch('open-panel', 'cancel-{{ $collection->id }}')" class="inline-flex items-center h-9 px-3.5 rounded-lg border border-line-strong text-ink text-xs font-bold hover:bg-surface-2">Skip</button>
                                        <form method="POST" action="{{ route('collections.cancel', $collection) }}" onsubmit="return confirm('Cancel this collection outright? No order will be created.')">
                                            @csrf
                                            <button type="submit" title="Cancel pickup" aria-label="Cancel pickup" class="w-9 h-9 rounded-lg border border-red-200 dark:border-red-900 text-critical flex items-center justify-center hover:bg-critical hover:text-white transition-colors">
                                                <x-nav-icon name="x" class="w-4 h-4" />
                                            </button>
                                        </form>
                                    </div>
                                @else
                                    <span title="Subscription is paused" class="text-xs font-bold px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200">Subscription paused</span>
                                @endif
                            @endcan
                        @endif
                    </div>
                @empty
                    <p class="py-8 text-center text-ink-faint text-sm">No collections yet.</p>
                @endforelse
            </div>
        </section>

        {{-- Billing --}}
        <section class="space-y-3" data-row-billing>
            <x-dashboard-row title="Billing Cycles" subtitle="what each cycle cost and what's been paid" icon="wallet" tone="navy" />
            <div class="bg-surface border border-line rounded-2xl overflow-hidden">
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-surface-2">
                            <tr>
                                <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Cycle</th>
                                <th class="text-right font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Price</th>
                                <th class="text-right font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Paid</th>
                                <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Due</th>
                                <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($subscription->cycles as $cycle)
                                @php $due = $cycle->balanceDue(); @endphp
                                <tr class="border-t border-line {{ $due > 0 ? 'bg-red-50 dark:bg-red-950/30' : '' }}">
                                    <td class="px-4 py-3">
                                        <span class="block font-bold text-ink">{{ $cycle->starts_on->format('M Y') }}</span>
                                        <span class="block text-xs text-ink-muted">{{ $cycle->starts_on->format('j M') }}@if ($cycle->ends_on) – {{ $cycle->ends_on->format('j M') }}@endif</span>
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums text-ink">GMD {{ number_format($cycle->monthly_price_snapshot, 2) }}</td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums text-ink-muted">GMD {{ number_format($cycle->amountPaid(), 2) }}</td>
                                    <td class="px-4 py-3">
                                        @if ($due > 0)
                                            <span class="font-mono text-xs font-bold text-critical">GMD {{ number_format($due, 2) }}</span>
                                        @else
                                            <span class="inline-flex text-xs font-bold px-2.5 py-1 rounded-full bg-success-soft text-success">Paid</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        @if ($due > 0)
                                            @can('payments.manage')
                                                <button type="button" @click="$dispatch('open-panel', 'record-cycle-payment-{{ $cycle->id }}')" class="inline-flex items-center h-9 px-3.5 rounded-lg bg-critical-soft text-critical text-xs font-bold hover:bg-critical hover:text-white transition-colors">Pay</button>
                                            @endcan
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-8 text-center text-ink-faint text-sm">No billing cycles yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="md:hidden divide-y divide-line">
                    @forelse ($subscription->cycles as $cycle)
                        @php $due = $cycle->balanceDue(); @endphp
                        <div class="p-4">
                            <div class="flex items-center justify-between mb-1">
                                <span class="font-bold text-ink">{{ $cycle->starts_on->format('M Y') }}</span>
                                <span class="font-mono text-xs text-ink-muted">GMD {{ number_format($cycle->monthly_price_snapshot, 2) }}</span>
                            </div>
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-ink-muted">Paid: GMD {{ number_format($cycle->amountPaid(), 2) }}</span>
                                @if ($due > 0)
                                    <span class="text-critical font-bold">GMD {{ number_format($due, 2) }} due</span>
                                @else
                                    <span class="text-success font-bold">Paid</span>
                                @endif
                            </div>
                            @if ($due > 0)
                                @can('payments.manage')
                                    <button type="button" @click="$dispatch('open-panel', 'record-cycle-payment-{{ $cycle->id }}')" class="mt-2 w-full h-10 rounded-lg bg-critical-soft text-critical text-sm font-bold">Pay</button>
                                @endcan
                            @endif
                        </div>
                    @empty
                        <div class="py-8 text-center text-ink-faint text-sm">No billing cycles yet.</div>
                    @endforelse
                </div>
            </div>
        </section>
    </div>

    @can('payments.manage')
        @foreach ($subscription->cycles as $cycle)
            @if ($cycle->balanceDue() > 0)
                @php
                    $mine = (int) old('subscription_cycle_id') === $cycle->id;
                    $cycleOldMethod = $mine && in_array(old('method'), ['cash', 'wave', 'aps', 'other'], true) ? old('method') : 'cash';
                    $due = $cycle->balanceDue();
                @endphp
                <x-slide-panel name="record-cycle-payment-{{ $cycle->id }}" title="Record payment" :open="$errors->any() && $mine">
                    <form method="POST" action="{{ route('subscriptionCycles.payments.record', $cycle) }}" class="space-y-5" data-cycle-pay
                        x-data="{ method: '{{ $cycleOldMethod }}', amount: @js($mine ? old('amount') : '') }">
                        @csrf
                        <input type="hidden" name="subscription_cycle_id" value="{{ $cycle->id }}">

                        <div class="grid grid-cols-3 gap-2">
                            <div class="rounded-xl bg-surface-2 px-3 py-2.5">
                                <span class="block text-[11px] font-bold text-ink-muted">{{ $cycle->starts_on->format('M Y') }}</span>
                                <span class="block font-mono text-sm font-extrabold text-ink">GMD {{ number_format($cycle->monthly_price_snapshot, 2) }}</span>
                            </div>
                            <div class="rounded-xl bg-surface-2 px-3 py-2.5">
                                <span class="block text-[11px] font-bold text-ink-muted">Paid so far</span>
                                <span class="block font-mono text-sm font-extrabold text-ink">GMD {{ number_format($cycle->amountPaid(), 2) }}</span>
                            </div>
                            <div class="rounded-xl bg-critical-soft px-3 py-2.5">
                                <span class="block text-[11px] font-bold text-critical">Balance due</span>
                                <span class="block font-mono text-sm font-extrabold text-critical">GMD {{ number_format($due, 2) }}</span>
                            </div>
                        </div>

                        @if ($subscription->customer?->store_credit_balance > 0)
                            <div>
                                <x-input-label for="subcyclecp_credit_applied_{{ $cycle->id }}" value="Apply store credit" />
                                <x-text-input id="subcyclecp_credit_applied_{{ $cycle->id }}" name="credit_applied" type="number" step="0.01" min="0" max="{{ min($subscription->customer->store_credit_balance, $due) }}" class="block w-full" />
                                <p class="text-xs text-ink-faint mt-1">Of GMD {{ number_format($subscription->customer->store_credit_balance, 2) }} available.</p>
                                @if ($mine)
                                    <x-input-error :messages="$errors->get('credit_applied')" class="mt-1.5" />
                                @endif
                            </div>
                        @endif

                        <div>
                            <x-input-label for="subcyclecp_amount_{{ $cycle->id }}" value="Amount collected (GMD)" />
                            <x-text-input id="subcyclecp_amount_{{ $cycle->id }}" name="amount" type="number" step="0.01" min="0" class="block w-full" x-model="amount" required />
                            <div class="flex gap-2 mt-2">
                                <button type="button" @click="amount = @js(number_format($due, 2, '.', ''))" class="h-8 px-3 rounded-lg bg-accent-soft text-accent-ink text-xs font-bold">Full balance</button>
                                <button type="button" @click="amount = @js(number_format($due / 2, 2, '.', ''))" class="h-8 px-3 rounded-lg bg-surface-2 text-ink text-xs font-bold">Half</button>
                            </div>
                            @if ($mine)
                                <x-input-error :messages="$errors->get('amount')" class="mt-1.5" />
                            @endif
                        </div>

                        <fieldset>
                            <legend class="block text-sm font-medium text-ink mb-1">Method</legend>
                            <input type="hidden" name="method" :value="method">
                            <div class="grid grid-cols-4 gap-2">
                                @foreach (['cash' => 'Cash', 'wave' => 'Wave', 'aps' => 'APS', 'other' => 'Other'] as $value => $label)
                                    <button type="button" @click="method = '{{ $value }}'" data-method="{{ $value }}"
                                        :class="method === '{{ $value }}' ? 'border-accent bg-accent-soft text-accent-ink' : 'border-line text-ink hover:bg-surface-2'"
                                        class="h-10 rounded-lg border-2 text-sm font-bold transition-colors">{{ $label }}</button>
                                @endforeach
                            </div>
                            @if ($mine)
                                <x-input-error :messages="$errors->get('method')" class="mt-1.5" />
                            @endif
                        </fieldset>

                        <div x-show="method === 'other'" x-cloak>
                            <x-input-label for="subcyclecp_method_note_{{ $cycle->id }}" value="Specify payment method" />
                            <x-text-input id="subcyclecp_method_note_{{ $cycle->id }}" name="method_note" type="text" class="block w-full" />
                            @if ($mine)
                                <x-input-error :messages="$errors->get('method_note')" class="mt-1.5" />
                            @endif
                        </div>

                        <div class="flex items-center justify-end gap-2.5">
                            <button type="button" @click="open = false" class="h-10 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
                            <button type="submit" class="h-10 px-4 rounded-lg bg-[#0b1e3f] text-sm font-bold text-white hover:opacity-90">Record payment</button>
                        </div>
                    </form>
                </x-slide-panel>
            @endif
        @endforeach
    @endcan

    @can('collections.manage')
        @foreach ($subscription->collections as $collection)
            @if ($collection->status === 'scheduled' && $subscription->status === 'active')
                @php
                    $combineOptions = $subscription->collections
                        ->where('status', 'scheduled')
                        ->where('id', '!=', $collection->id)
                        ->when($collection->subscription_cycle_id, fn ($c) => $c->where('subscription_cycle_id', $collection->subscription_cycle_id))
                        ->sortBy(fn ($c) => [$c->scheduled_date === null ? 1 : 0, $c->scheduled_date?->timestamp ?? 0]);
                @endphp
                @include('collections._skip-panel', [
                    'who' => $customer?->full_name ?? 'Deleted customer',
                    'line' => $package->name.' · '.$visitLine($collection),
                ])
            @endif
        @endforeach
    @endcan

    @can('subscriptions.manage')
        @if ($canEdit && $subscription->customer)
            <x-new-subscription-modal :customer="$subscription->customer" :packages="$packages" :subscription="$subscription" />
        @endif
    @endcan
</x-app-layout>
