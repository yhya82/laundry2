<x-app-layout>
    <x-slot name="header">{{ $customer->full_name }}</x-slot>

    <x-breadcrumbs :items="[
        ['label' => 'Customers', 'url' => route('customers.index')],
        ['label' => $customer->full_name, 'url' => null],
    ]" />

    
    {{-- Outstanding balance notification --}}
    @if (session('error'))
        <div class="mb-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
            <div class="font-semibold mb-1">Outstanding Balance!</div>
            <p>{{ session('error') }}</p>
        </div>
    @endif


    @php
        $cycleSubscriptions = $subscriptions->where('status', 'active')->filter(fn ($s) => $s->cycles->isNotEmpty());
        $manageableSubscriptions = $subscriptions->whereIn('status', ['active', 'paused']);
        // Same rule as the server: active, and never a visit collected in any cycle.
        $editableManageableSubscription = $manageableSubscriptions->first(fn ($s) => $s->isEditable());
        $canManageSubs = auth()->user()->can('subscriptions.manage');
        $hasSubscriptionRow = $cycleSubscriptions->isNotEmpty() || ($canManageSubs && $manageableSubscriptions->isNotEmpty());
        $card = 'bg-surface border border-line rounded-2xl p-5 sm:px-[22px] shadow-sm min-w-0';
        $cardTitle = 'flex items-center justify-between gap-2 mb-3.5 text-sm font-extrabold text-ink';
        $viewAll = 'inline-flex items-center gap-1 min-h-[2rem] text-[13px] font-bold text-accent-ink hover:underline whitespace-nowrap';
        $actionRow = 'flex items-center gap-3 w-full min-h-[3.25rem] px-3 py-2 rounded-xl border text-sm font-semibold text-left transition-colors';
        $tabCounts = [
            'packages' => $subscriptions->count(),
            'orders' => $orders->count(),
            'payments' => $payments->count(),
            'damage' => $damageRecords->count(),
            'credit' => $creditTransactions->count(),
        ];
    @endphp

    {{-- Header card: who they are, and whether they owe --}}
    <section aria-label="Customer" data-profile-header class="bg-surface border border-line border-t-4 border-t-accent rounded-2xl p-5 sm:p-6 mb-5 shadow-sm flex flex-col gap-4">
        <div class="flex flex-wrap items-center gap-4 sm:gap-5">
            <div class="w-[60px] h-[60px] rounded-full bg-accent text-white flex items-center justify-center text-2xl font-extrabold flex-none">
                {{ Str::substr($customer->full_name, 0, 1) }}
            </div>
            <div class="flex-1 min-w-[15rem]">
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-2xl font-extrabold text-ink">{{ $customer->full_name }}</h2>
                    <span class="inline-flex items-center text-xs font-bold px-2.5 py-1 rounded-full {{ $customer->customer_type === 'subscription' ? 'bg-accent-soft text-accent-ink' : 'bg-pill-bg text-pill-ink' }}">
                        {{ $customer->customer_type === 'subscription' ? 'Subscription' : 'Walk-in' }}
                    </span>
                </div>
                <div class="flex flex-wrap gap-2 mt-2 text-sm text-ink-muted">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-surface-2 font-mono"><x-nav-icon name="phone" class="w-3.5 h-3.5" />{{ $customer->phone }}</span>
                    @if ($customer->address)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-surface-2"><x-nav-icon name="map-pin" class="w-3.5 h-3.5" />{{ $customer->address }}</span>
                    @endif
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-surface-2">Customer since {{ $customer->created_at->format('M d, Y') }}</span>
                </div>
            </div>
            @can('customers.manage')
                <button type="button" @click="$dispatch('open-panel', 'customer-edit')" class="inline-flex items-center gap-1.5 h-11 px-4 bg-accent text-white hover:opacity-90 text-sm font-bold rounded-lg shadow-sm transition-opacity">
                    <x-nav-icon name="edit" class="w-4 h-4" />
                    Edit
                </button>
            @endcan
        </div>

        @if ($hasOutstandingBalance)
            <div role="note" data-profile-owes class="flex flex-wrap items-center gap-x-2.5 gap-y-1 px-3.5 py-2.5 rounded-xl bg-critical-soft text-critical text-sm">
                <x-nav-icon name="alert" class="w-4 h-4 flex-none" />
                <strong>Owes GMD {{ number_format($stats['balanceDue'], 2) }}.</strong>
                <span>
                    Walk-in orders, renewals and new subscriptions stay locked until paid.
                    @if ($owesOnWalkIn)
                        An unpaid walk-in order locks Use Subscription too.
                    @elseif ($subscriptionOrderState === 'open')
                        Use Subscription still works.
                    @endif
                </span>
            </div>
        @endif
    </section>

    {{-- Stat tiles --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 {{ $stats['balanceDue'] > 0 ? 'lg:grid-cols-5' : 'lg:grid-cols-4' }} gap-3 mb-5">
        @php
            $tiles = [];
            if ($stats['balanceDue'] > 0) {
                $tiles[] = ['Balance Due', 'GMD '.number_format($stats['balanceDue'], 2), 'alert', 'bg-critical-soft text-critical', true];
            }
            $tiles[] = ['Lifetime Spend', 'GMD '.number_format($stats['lifetimeSpend'], 2), 'analytics', 'bg-success-soft text-success', false];
            $tiles[] = ['Total Orders', $stats['totalOrders'], 'clipboard', 'bg-pill-bg text-pill-ink', false];
            $tiles[] = ['Active Subs', $stats['activeSubscriptions'], 'repeat', 'bg-accent-soft text-accent-ink', false];
            $tiles[] = ['Store Credit', 'GMD '.number_format($customer->store_credit_balance, 2), 'wallet', 'bg-amber-100 text-amber-700', false];
        @endphp
        @foreach ($tiles as [$label, $value, $icon, $iconClass, $alert])
            <div class="flex items-center gap-3 rounded-2xl border p-4 shadow-sm min-w-0 {{ $alert ? 'border-red-200 bg-red-50 dark:border-critical dark:bg-critical-soft' : 'border-line bg-surface' }}">
                <span class="w-9 h-9 rounded-lg flex items-center justify-center flex-none {{ $alert ? 'bg-surface text-critical' : $iconClass }}"><x-nav-icon :name="$icon" class="w-4.5 h-4.5" /></span>
                <div class="min-w-0">
                    <div class="text-xs font-bold {{ $alert ? 'text-critical' : 'text-ink-muted' }}">{{ $label }}</div>
                    <div class="text-xl font-extrabold tabular-nums truncate {{ $alert ? 'text-critical' : 'text-ink' }}">{{ $value }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div x-data="{ tab: 'overview' }">
        <div role="tablist" aria-label="Profile sections" class="flex gap-1 bg-surface-2 rounded-full p-1 overflow-x-auto mb-5 w-fit max-w-full">
            @foreach (['overview' => 'Overview', 'packages' => 'Packages', 'orders' => 'Orders', 'payments' => 'Payments', 'damage' => 'Damage', 'credit' => 'Credit History'] as $key => $label)
                <button
                    type="button"
                    role="tab"
                    @click="tab = '{{ $key }}'"
                    :aria-selected="tab === '{{ $key }}'"
                    class="min-h-[2.5rem] px-4 py-2 rounded-full text-sm font-semibold whitespace-nowrap transition-colors"
                    :class="tab === '{{ $key }}' ? 'bg-accent text-white shadow-sm' : 'text-ink hover:text-accent-ink'"
                >
                    {{ $label }}
                    @if (($tabCounts[$key] ?? 0) > 0)
                        <span class="ml-1 font-mono text-[11px] opacity-75">{{ $tabCounts[$key] }}</span>
                    @endif
                </button>
            @endforeach
        </div>

        <div x-show="tab === 'overview'" class="flex flex-col gap-5" data-profile-overview>

            {{-- Row: Customer & subscription -- four cards on a wide screen --}}
            <x-dashboard-row
                :title="$hasSubscriptionRow ? 'Customer & subscription' : 'Customer'"
                :subtitle="$hasSubscriptionRow ? 'Contact, cycle, plan and quick actions' : 'Contact details and quick actions'"
                icon="user"
                tone="blue"
            />
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5" data-profile-top-row>
                    <div class="{{ $card }}">
                        <div class="{{ $cardTitle }}">
                            Customer information
                        </div>
                        <dl class="divide-y divide-line text-sm">
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="flex items-center gap-2 text-ink-muted"><x-nav-icon name="phone" class="w-3.5 h-3.5" /> Phone</dt>
                                <dd class="font-mono text-ink">{{ $customer->phone }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="flex items-center gap-2 text-ink-muted"><x-nav-icon name="mail" class="w-3.5 h-3.5" /> Email</dt>
                                <dd class="text-ink truncate">{{ $customer->email ?: '—' }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="flex items-center gap-2 text-ink-muted"><x-nav-icon name="map-pin" class="w-3.5 h-3.5" /> Address</dt>
                                <dd class="text-ink text-right">{{ $customer->address ?: '—' }}</dd>
                            </div>
                        </dl>
                    </div>

                @if ($cycleSubscriptions->isNotEmpty())
                    <div class="{{ $card }}">
                        <div class="{{ $cardTitle }}">
                            <span>Current cycle</span>
                            @if ($cycleSubscriptions->count() === 1)
                                <x-status-pill status="active" />
                            @endif
                        </div>
                        @foreach ($cycleSubscriptions as $subscription)
                            @php
                                $cycle = $subscription->cycles->first();
                                $cycleCollections = $subscription->collections->where('subscription_cycle_id', $cycle->id);
                                $completed = $cycleCollections->where('status', 'collected')->count();
                                $total = $cycleCollections->count();
                                $clothesUsed = $cycle->clothesCollected();
                                $clothesOver = $clothesUsed > $cycle->max_clothes_snapshot;
                                $clothesLeft = $cycle->max_clothes_snapshot - $clothesUsed;
                                $clothesPct = min(100, round($clothesUsed / max(1, $cycle->max_clothes_snapshot) * 100));
                                $collectionsPct = $total > 0 ? min(100, round($completed / $total * 100)) : 0;
                            @endphp
                            <div class="py-3 first:pt-0 border-t border-line first:border-0 last:pb-0">
                                <div class="flex items-center justify-between gap-2">
                                    <a href="{{ route('subscriptions.show', $subscription) }}" class="text-[17px] font-extrabold text-ink hover:text-accent-ink">{{ $subscription->subscriptionPackage->name }}</a>
                                    @if ($cycle->isExhausted())
                                        <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-accent-soft text-accent-ink">Renewal due</span>
                                    @endif
                                </div>
                                <div class="text-sm text-ink-muted mb-3">{{ $subscription->collection_type === 'scheduled' ? 'Scheduled' : 'Non-scheduled' }}</div>

                                @can('subscriptions.manage')
                                    @if ($cycle->isExhausted() && $hasOutstandingBalance)
                                        {{-- Already on this customer's page, where the balance is settled -- no link needed. --}}
                                        <x-renew-blocked-notice :customer="$customer" :link="false" class="mb-3" />
                                    @elseif ($cycle->isExhausted())
                                        <button type="button" @click="$dispatch('open-panel', 'renew-cycle-{{ $subscription->id }}')" class="w-full mb-3 inline-flex items-center justify-center gap-1.5 h-10 px-3 bg-accent text-white rounded-lg text-sm font-bold hover:opacity-90 transition-opacity">
                                            <x-nav-icon name="repeat" class="w-3.5 h-3.5" />
                                            Renew
                                        </button>
                                        <x-renew-cycle-modal :subscription="$subscription" :packages="$subscriptionPackages" />
                                    @endif
                                @endcan

                                <div class="space-y-3">
                                    <div>
                                        <div class="flex justify-between text-sm text-ink-muted mb-1.5">
                                            <span>Collections</span>
                                            <span class="font-mono tabular-nums text-ink">{{ $completed }} / {{ $total }}</span>
                                        </div>
                                        <div class="w-full h-2 bg-surface-2 rounded-full overflow-hidden">
                                            <div class="h-full bg-accent rounded-full transition-all" style="width: {{ $collectionsPct }}%"></div>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="flex justify-between text-sm text-ink-muted mb-1.5">
                                            <span>Clothes</span>
                                            <span class="font-mono tabular-nums {{ $clothesOver ? 'text-critical font-semibold' : 'text-ink' }}">
                                                {{ $clothesUsed }} / {{ $cycle->max_clothes_snapshot }}
                                                @if ($clothesOver) (+{{ $clothesUsed - $cycle->max_clothes_snapshot }} over) @endif
                                            </span>
                                        </div>
                                        <div class="w-full h-2 bg-surface-2 rounded-full overflow-hidden">
                                            <div class="h-full {{ $clothesOver ? 'bg-critical' : ($clothesPct >= 90 ? 'bg-amber-500' : 'bg-accent') }} rounded-full transition-all" style="width: {{ $clothesPct }}%"></div>
                                        </div>
                                        @if (! $clothesOver && $clothesPct >= 90)
                                            <p class="text-xs text-amber-700 mt-1.5">{{ $clothesLeft }} {{ Str::plural('item', $clothesLeft) }} left this cycle</p>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ($canManageSubs && $manageableSubscriptions->isNotEmpty())
                    <div class="{{ $card }}">
                        <div class="flex items-center justify-between gap-2 mb-4">
                            <div class="{{ $cardTitle }} !mb-0">
                                Manage subscription
                            </div>
                            @if ($editableManageableSubscription)
                                <button type="button" @click="$dispatch('open-panel', 'edit-subscription-{{ $editableManageableSubscription->id }}')" class="inline-flex items-center gap-1.5 bg-accent text-white hover:opacity-90 text-xs font-semibold px-3 py-1.5 rounded-lg shadow-sm transition-opacity">
                                    <x-nav-icon name="edit" class="w-3.5 h-3.5" />
                                    Edit
                                </button>
                            @endif
                        </div>
                        <div class="space-y-4">
                            @foreach ($manageableSubscriptions as $subscription)
                                @php $cancelBalanceDue = $subscription->cycles->first()?->balanceDue() ?? 0; @endphp
                                <div>
                                    <div class="flex items-center justify-between gap-3 p-3 rounded-xl bg-surface-2">
                                        <div class="min-w-0">
                                            <div class="font-extrabold text-ink truncate">{{ $subscription->subscriptionPackage->name }}</div>
                                            <x-status-pill :status="$subscription->status" />
                                        </div>
                                        <a href="{{ route('subscriptions.show', $subscription) }}" class="{{ $viewAll }}">View <span aria-hidden="true">&rarr;</span></a>
                                    </div>
                                    <div class="flex items-center gap-2 mt-3">
                                        @if ($subscription->status === 'active')
                                            <form method="POST" action="{{ route('subscriptions.pause', $subscription) }}" class="flex-1">
                                                @csrf
                                                <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 h-10 px-3 bg-pill-bg text-pill-ink rounded-lg text-sm font-bold hover:opacity-90 transition-opacity">
                                                    <x-nav-icon name="pause" class="w-3.5 h-3.5" />
                                                    Pause
                                                </button>
                                            </form>
                                        @elseif ($subscription->status === 'paused')
                                            <form method="POST" action="{{ route('subscriptions.resume', $subscription) }}" class="flex-1">
                                                @csrf
                                                <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 h-10 px-3 bg-success-soft text-success rounded-lg text-sm font-bold hover:opacity-90 transition-opacity">
                                                    <x-nav-icon name="play" class="w-3.5 h-3.5" />
                                                    Resume
                                                </button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('subscriptions.cancel', $subscription) }}" class="flex-1" onsubmit="return confirm('{{ $cancelBalanceDue > 0 ? 'This subscription still has GMD '.number_format($cancelBalanceDue, 2).' outstanding. Cancel anyway? This cannot be undone.' : 'Cancel this subscription? This cannot be undone.' }}')">
                                            @csrf
                                            <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 h-10 px-3 bg-critical text-white rounded-lg text-sm font-bold hover:opacity-90 transition-opacity">
                                                <x-nav-icon name="x" class="w-3.5 h-3.5" />
                                                Cancel
                                            </button>
                                        </form>
                                    </div>
                                    @if ($cancelBalanceDue > 0)
                                        <p class="text-xs text-ink-muted mt-2">Cancelling warns that GMD {{ number_format($cancelBalanceDue, 2) }} is still owed on this cycle.</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @canany(['terminal.use', 'subscriptions.manage'])
                    <div class="{{ $card }}">
                        <div class="{{ $cardTitle }}">
                            Quick actions
                        </div>
                        <div class="flex flex-col gap-2">
                            {{-- New Subscription: not while the customer owes anything
                                 (SubscriptionCreationService refuses it too). The
                                 "Settle Outstanding Balance" action below covers that case. --}}
                            @can('subscriptions.manage')
                                @if ($customer->customer_type === 'subscription' && ! $hasOutstandingBalance)
                                    <button type="button" @click="$dispatch('open-panel', 'new-subscription')" class="{{ $actionRow }} border-line text-ink hover:bg-accent-soft hover:text-accent-ink">
                                        <span class="w-9 h-9 rounded-lg bg-accent-soft text-accent-ink flex items-center justify-center flex-none"><x-nav-icon name="plus" class="w-4 h-4" /></span>
                                        <span class="flex-1">New Subscription</span>
                                        <span class="text-ink-faint" aria-hidden="true">&rarr;</span>
                                    </button>
                                @endif
                            @endcan

                            {{-- Order actions: preserve existing balance restrictions --}}
                            @can('terminal.use')
                                @if ($hasOutstandingBalance)
                                    @can('payments.manage')
                                        <button type="button" onclick="Livewire.dispatch('open-collect')" data-settle-balance class="{{ $actionRow }} border-red-200 bg-red-50 dark:border-critical dark:bg-critical-soft text-critical hover:opacity-90">
                                            <span class="w-9 h-9 rounded-lg bg-critical text-white flex items-center justify-center flex-none"><x-nav-icon name="wallet" class="w-4 h-4" /></span>
                                            <span class="flex-1">
                                                <span class="block">Settle Outstanding Balance</span>
                                                <span class="block text-xs font-normal">GMD {{ number_format($stats['balanceDue'], 2) }} owed</span>
                                            </span>
                                            <span aria-hidden="true">&rarr;</span>
                                        </button>
                                    @else
                                        <a href="#row-money" class="{{ $actionRow }} border-red-200 bg-red-50 dark:border-critical dark:bg-critical-soft text-critical hover:opacity-90">
                                            <span class="w-9 h-9 rounded-lg bg-critical text-white flex items-center justify-center flex-none"><x-nav-icon name="wallet" class="w-4 h-4" /></span>
                                            <span class="flex-1">
                                                <span class="block">Settle Outstanding Balance</span>
                                                <span class="block text-xs font-normal">Ask a manager to take this payment.</span>
                                            </span>
                                        </a>
                                    @endcan

                                    {{-- Owing only subscription fees: they can still record a visit on the
                                         running subscription. An unpaid walk-in order blocks that too. --}}
                                    @if (! $owesOnWalkIn && $subscriptionOrderState === 'open')
                                        <a href="{{ route('orders.create', ['customer' => $customer->id]) }}" data-use-subscription-while-owing class="{{ $actionRow }} border-line text-ink hover:bg-success-soft hover:text-success">
                                            <span class="w-9 h-9 rounded-lg bg-success-soft text-success flex items-center justify-center flex-none"><x-nav-icon name="repeat" class="w-4 h-4" /></span>
                                            <span class="flex-1">
                                                <span class="block">Use Subscription</span>
                                                <span class="block text-xs text-ink-muted font-normal">Walk-in orders and renewals stay locked until paid</span>
                                            </span>
                                            <span class="text-ink-faint" aria-hidden="true">&rarr;</span>
                                        </a>
                                    @endif
                                @elseif ($subscriptionOrderState === 'open' || $subscriptionOrderState === 'exhausted')
                                    <button type="button" @click="$dispatch('open-panel', 'new-order-choice')" class="{{ $actionRow }} border-line text-ink hover:bg-accent-soft hover:text-accent-ink">
                                        <span class="w-9 h-9 rounded-lg bg-accent-soft text-accent-ink flex items-center justify-center flex-none"><x-nav-icon name="clipboard" class="w-4 h-4" /></span>
                                        <span class="flex-1">Create Order</span>
                                        <span class="text-ink-faint" aria-hidden="true">&rarr;</span>
                                    </button>

                                    <x-subscription-order-choice-modal
                                        :customer="$customer"
                                        :cycle-state="$subscriptionOrderState"
                                        :subscription="$subscriptions->where('status', 'active')->first()"
                                        :packages="$subscriptionPackages"
                                    />
                                @else
                                    <a href="{{ route('orders.create', ['customer' => $customer->id]) }}" class="{{ $actionRow }} border-line text-ink hover:bg-accent-soft hover:text-accent-ink">
                                        <span class="w-9 h-9 rounded-lg bg-accent-soft text-accent-ink flex items-center justify-center flex-none"><x-nav-icon name="clipboard" class="w-4 h-4" /></span>
                                        <span class="flex-1">Create Order</span>
                                        <span class="text-ink-faint" aria-hidden="true">&rarr;</span>
                                    </a>
                                @endif
                            @endcan
                        </div>
                    </div>
                @endcanany
            </div>

            {{-- Row: Orders & payments --}}
            <x-dashboard-row title="Orders & payments" subtitle="Latest orders and what they paid" icon="clipboard" tone="navy" />
            <div class="flex flex-wrap gap-5">
                <div class="{{ $card }} flex-[3_1_28rem]">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <div class="{{ $cardTitle }} !mb-0">
                            Recent orders
                        </div>
                        <button type="button" @click="tab = 'orders'" class="{{ $viewAll }}">View all {{ $stats['totalOrders'] }} <span aria-hidden="true">&rarr;</span></button>
                    </div>
                    <div class="divide-y divide-line">
                        @forelse ($recentOrders as $order)
                            @php
                                // A subscription/cycle order's own total_amount is
                                // almost always 0 -- its flat fee lives on the cycle
                                // instead (see Order::subscriptionCycle()), so
                                // showing that total here would read as "free" when
                                // it isn't. Show the cycle's real balance instead,
                                // same "Paid in full" / due styling used on the
                                // order detail page.
                                $isCycleOrder = $order->order_source === 'subscription';
                                $isWalkInOrder = $order->order_source === 'walk_in';
                                $cycleBalance = $isCycleOrder ? $order->subscriptionCycle()?->balanceDue() : null;
                            @endphp
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-3 text-sm">
                                <a href="{{ route('orders.show', $order) }}" class="font-mono font-bold text-ink hover:text-accent-ink basis-44">{{ $order->order_number }}</a>
                                <div class="flex items-center gap-1.5 flex-1">
                                    <x-status-pill :status="$order->status" />
                                    @if ($isCycleOrder)
                                        <span class="inline-flex items-center font-mono text-[10px] font-semibold px-2 py-0.5 rounded-full bg-accent-soft text-accent-ink">Subscription</span>
                                    @elseif ($isWalkInOrder)
                                        <span class="inline-flex items-center font-mono text-[10px] font-semibold px-2 py-0.5 rounded-full bg-pill-bg text-pill-ink">Walk-in</span>
                                    @endif
                                </div>
                                @if ($isCycleOrder)
                                    @if ($cycleBalance > 0)
                                        <span class="font-mono tabular-nums text-critical font-bold">GMD {{ number_format($cycleBalance, 2) }} due</span>
                                    @else
                                        <span class="font-mono tabular-nums text-success font-semibold">Paid in full</span>
                                    @endif
                                @else
                                    <span class="font-mono tabular-nums text-ink">GMD {{ number_format($order->total_amount, 2) }}</span>
                                @endif
                            </div>
                        @empty
                            <p class="text-ink-faint text-sm py-3">No orders yet.</p>
                        @endforelse
                    </div>
                </div>

                <div class="{{ $card }} flex-[2_1_18rem]">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <div class="{{ $cardTitle }} !mb-0">
                            Payment summary
                        </div>
                        <button type="button" @click="tab = 'payments'" class="{{ $viewAll }}">All payments <span aria-hidden="true">&rarr;</span></button>
                    </div>
                    <dl class="divide-y divide-line text-sm">
                        <div class="flex justify-between gap-3 py-2.5">
                            <dt class="text-ink-muted">Lifetime Spend</dt>
                            <dd class="font-mono text-ink">GMD {{ number_format($stats['lifetimeSpend'], 2) }}</dd>
                        </div>
                        @foreach ($currentCycles as $cycle)
                            @php
                                // isPaid() itself just checks balanceDue() <= 0
                                // -- compute the due amount once and derive
                                // both from it instead of two live queries.
                                $cycleDue = $cycle->balanceDue();
                                $cyclePaid = $cycleDue <= 0;
                            @endphp
                            <div class="flex justify-between gap-3 py-2.5">
                                <dt class="text-ink-muted">{{ $cycle->subscription->subscriptionPackage->name }} ({{ $cycle->starts_on->format('M Y') }})</dt>
                                <dd class="font-mono font-semibold {{ $cyclePaid ? 'text-success' : 'text-critical' }}">
                                    {{ $cyclePaid ? 'Paid' : 'GMD '.number_format($cycleDue, 2).' due' }}
                                </dd>
                            </div>
                        @endforeach
                        @if ($stats['balanceDue'] > 0)
                            <div class="flex justify-between gap-3 py-2.5 font-semibold">
                                <dt class="text-critical">Balance Due</dt>
                                <dd class="font-mono text-critical">GMD {{ number_format($stats['balanceDue'], 2) }}</dd>
                            </div>
                        @endif
                        @if ($lastPayment)
                            <div class="flex justify-between gap-3 py-2.5">
                                <dt class="text-ink-muted">Last Payment</dt>
                                <dd class="text-right">
                                    <span class="font-mono text-ink">GMD {{ number_format($lastPayment->amount, 2) }}</span>
                                    <div class="text-ink-faint text-xs">{{ $lastPayment->created_at->format('Y-m-d') }}</div>
                                </dd>
                            </div>
                        @endif
                        @if ($nextCollection)
                            <div class="flex justify-between gap-3 py-2.5">
                                <dt class="text-ink-muted">Next Collection</dt>
                                <dd class="font-mono font-bold text-accent-ink">{{ $nextCollection->scheduled_date?->format('D, M j') ?? 'Anytime' }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>
            </div>

            {{-- Row: Balances & notes --}}
            <x-dashboard-row title="Balances & notes" subtitle="What they still owe, and notes about them" icon="wallet" tone="critical" id="row-money" />
            <div class="flex flex-wrap gap-5">
                @can('payments.manage')
                    @if ($unpaidCycles->isNotEmpty() || $unpaidOrders->isNotEmpty())
                        <div class="{{ $card }} flex-[3_1_26rem] !border-red-200 dark:!border-critical" data-open-balances>
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <div class="{{ $cardTitle }} !mb-0">
                                    Open balances
                                </div>
                                <span class="font-mono font-bold text-critical tabular-nums">GMD {{ number_format($stats['balanceDue'], 2) }}</span>
                            </div>
                            <div class="divide-y divide-line">
                                @foreach ($unpaidCycles as $cycle)
                                    <div class="flex items-center justify-between gap-3 py-3 text-sm">
                                        <div class="min-w-0">
                                            <span class="flex items-center gap-1.5">
                                                <span class="font-bold text-ink truncate">{{ $cycle->subscription->subscriptionPackage->name }}</span>
                                                @if ($cycle->subscription->status === 'cancelled')
                                                    <x-status-pill status="cancelled" />
                                                @endif
                                            </span>
                                            <span class="text-xs text-ink-muted">{{ $cycle->starts_on->format('M Y') }} subscription fee</span>
                                        </div>
                                        <div class="flex items-center gap-2.5 flex-none">
                                            <span class="font-mono font-bold tabular-nums text-critical">GMD {{ number_format($cycle->balanceDue(), 2) }}</span>
                                            <button type="button" @click="$dispatch('open-panel', 'record-cycle-payment-{{ $cycle->id }}')" class="h-9 px-3.5 bg-critical-soft text-critical rounded-lg text-xs font-bold hover:opacity-90">Pay</button>
                                        </div>
                                    </div>
                                @endforeach
                                @foreach ($unpaidOrders as $order)
                                    <div class="flex items-center justify-between gap-3 py-3 text-sm">
                                        <div class="min-w-0">
                                            <a href="{{ route('orders.show', $order) }}" class="font-mono font-bold text-ink hover:text-accent-ink truncate block">{{ $order->order_number }}</a>
                                            <span class="text-xs text-ink-muted">{{ $order->order_source === 'walk_in' ? 'Walk-in' : 'Subscription' }} · {{ $order->created_at->format('M j, Y') }}</span>
                                        </div>
                                        <div class="flex items-center gap-2.5 flex-none">
                                            <span class="font-mono font-bold tabular-nums text-critical">GMD {{ number_format($order->balanceDue(), 2) }}</span>
                                            <button type="button" @click="$dispatch('open-panel', 'record-payment-{{ $order->id }}')" class="h-9 px-3.5 bg-critical-soft text-critical rounded-lg text-xs font-bold hover:opacity-90">Pay</button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="flex flex-wrap items-center gap-3 mt-2 pt-4 border-t border-line">
                                <span class="flex-1 min-w-[12rem] text-sm text-ink-muted">Pay all settles the oldest first.</span>
                                <button type="button" onclick="Livewire.dispatch('open-collect')" data-pay-all class="h-11 px-4 rounded-lg bg-critical text-white text-sm font-bold shadow-sm hover:opacity-90 transition-opacity">
                                    Pay all GMD {{ number_format($stats['balanceDue'], 2) }}
                                </button>
                            </div>
                        </div>
                    @endif
                @endcan

                <div class="{{ $card }} flex-[2_1_18rem] !bg-amber-50 !border-amber-200 dark:!bg-surface dark:!border-line" data-customer-notes>
                    <div class="{{ $cardTitle }} !mb-2">
                        Customer notes
                    </div>
                    @if ($customer->notes)
                        <p class="text-sm text-ink">{{ $customer->notes }}</p>
                        <p class="text-xs text-ink-muted mt-2">Updated {{ $customer->updated_at->format('Y-m-d') }}</p>
                    @else
                        <p class="text-sm text-ink-muted">No notes yet.</p>
                        @can('customers.manage')
                            <button type="button" @click="$dispatch('open-panel', 'customer-edit')" class="mt-2 text-sm font-semibold text-accent-ink hover:underline">Add a note</button>
                        @endcan
                    @endif
                </div>
            </div>

            {{-- Row: Collections --}}
            @if ($upcomingCollections->isNotEmpty())
                <x-dashboard-row title="Collections" subtitle="Pickups in this cycle" icon="truck" tone="success" />
                <div class="{{ $card }}">
                    <div class="flex items-center justify-between gap-2 mb-4">
                        <div class="{{ $cardTitle }} !mb-0">
                            Collection schedule
                        </div>
                        <a href="{{ route('collections.index', ['customer' => $customer->id]) }}" class="{{ $viewAll }}">All collections <span aria-hidden="true">&rarr;</span></a>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        @foreach ($upcomingCollections as $collection)
                            @php $isScheduled = $collection->status === 'scheduled'; @endphp
                            <div class="rounded-xl p-3.5 text-sm border-2 {{ $isScheduled ? 'bg-surface border-accent-soft' : 'bg-surface-2 border-transparent' }}">
                                <div class="font-mono text-xs text-ink-muted uppercase">{{ $collection->scheduled_date?->format('D') ?? 'Any day' }}</div>
                                <div class="text-xl font-extrabold text-ink">{{ $collection->scheduled_date?->format('M j') ?? 'Anytime' }}</div>
                                <div class="text-xs text-ink-muted mb-2 truncate">{{ $collection->subscription->subscriptionPackage->name }}</div>
                                <x-status-pill :status="$collection->status" />
                                @if ($isScheduled)
                                    @can('collections.manage')
                                        <div class="flex items-center gap-1.5 mt-3 pt-3 border-t border-line">
                                            @if ($collection->subscription->status === 'active')
                                                <a href="{{ route('collections.collect', $collection) }}" class="flex-1 inline-flex items-center justify-center gap-1 h-9 bg-success-soft text-success text-xs font-bold px-1 rounded-lg">
                                                    <x-nav-icon name="truck" class="w-3 h-3" />
                                                    Collect
                                                </a>
                                                <button type="button" @click="$dispatch('open-panel', 'cancel-{{ $collection->id }}')" class="flex-1 inline-flex items-center justify-center gap-1 h-9 bg-surface border border-line-strong text-ink-muted text-xs font-bold px-1 rounded-lg">
                                                    <x-nav-icon name="x" class="w-3 h-3" />
                                                    Skip
                                                </button>
                                                <form method="POST" action="{{ route('collections.cancel', $collection) }}" onsubmit="return confirm('Cancel this collection outright? No order will be created.')" class="flex-1">
                                                    @csrf
                                                    <button type="submit" class="w-full inline-flex items-center justify-center gap-1 h-9 bg-surface border border-red-200 dark:border-critical text-critical text-xs font-bold px-1 rounded-lg hover:bg-critical hover:text-white transition-colors">
                                                        <x-nav-icon name="trash" class="w-3 h-3" />
                                                        Cancel
                                                    </button>
                                                </form>
                                            @else
                                                @foreach (['truck' => 'Collect', 'x' => 'Skip', 'trash' => 'Cancel'] as $icon => $label)
                                                    <span title="Subscription is paused" class="flex-1 inline-flex items-center justify-center gap-1 h-9 bg-surface-2 text-ink-faint text-xs font-bold px-1 rounded-lg cursor-not-allowed">
                                                        <x-nav-icon :name="$icon" class="w-3 h-3" />
                                                        {{ $label }}
                                                    </span>
                                                @endforeach
                                            @endif
                                        </div>
                                    @endcan
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        @can('payments.manage')
            @if ($hasOutstandingBalance)
                <livewire:dashboard-collect :for-customer="$customer->id" />
            @endif
        @endcan

        @php
            // Filter chips + search + 15-a-page paging for the Orders and
            // Payments tables. Inline (not in app.js) because Livewire starts
            // Alpine before the Vite bundle runs. Rows carry data-row,
            // data-tags (space separated) and data-search (lower case).
            $tableState = "{ filter: 'all', q: '', page: 0, per: 15, shown: new Set(), total: 0,
                init() { this.\$watch('filter', () => { this.page = 0; this.apply() }); this.\$watch('q', () => { this.page = 0; this.apply() }); this.\$watch('page', () => this.apply()); this.apply() },
                apply() { const q = this.q.trim().toLowerCase(); const m = [...this.\$refs.body.querySelectorAll('tr[data-row]')].filter(r => (this.filter === 'all' || r.dataset.tags.split(' ').includes(this.filter)) && (! q || r.dataset.search.includes(q))); this.total = m.length; if (this.page > 0 && this.page * this.per >= m.length) { this.page = 0 } this.shown = new Set(m.slice(this.page * this.per, (this.page + 1) * this.per).map(r => r.dataset.row)) },
                get pages() { return Math.max(1, Math.ceil(this.total / this.per)) } }";
            $chip = "min-h-[2.25rem] px-3 rounded-full border text-[13px] font-bold transition-colors";
            $chipOn = "border-accent bg-accent-soft text-accent-ink";
            $chipOff = "border-line-strong bg-surface text-ink hover:border-accent";
            $th = 'text-left font-mono text-[11px] uppercase tracking-wide text-ink-muted px-4 py-3 whitespace-nowrap';
            // Payment method tags: a colour each, so the mix reads at a glance.
            $methodTone = ['cash' => 'bg-success-soft text-success', 'wave' => 'bg-accent-soft text-accent-ink', 'aps' => 'bg-[#0b1e3f] text-white', 'store_credit' => 'bg-amber-100 text-amber-800', 'other' => 'bg-pill-bg text-pill-ink'];

            // Orders: one row of facts per order, computed once.
            $orderRows = $orders->map(function ($order) {
                $isCycleOrder = $order->order_source === 'subscription';
                $cancelled = $order->status === 'cancelled';
                $due = $cancelled ? 0 : ($isCycleOrder ? ($order->subscriptionCycle()?->balanceDue() ?? 0) : $order->balanceDue());

                return (object) [
                    'order' => $order,
                    'isCycleOrder' => $isCycleOrder,
                    'cancelled' => $cancelled,
                    'due' => $due,
                    'inShop' => in_array($order->status, ['received', 'wash', 'completed'], true),
                ];
            });
            $ordersInShop = $orderRows->where('inShop', true);
            $ordersUnpaid = $orderRows->filter(fn ($r) => $r->due > 0);
            $lastOrder = $orders->first();

            // Payments summary.
            $refundedPayments = $payments->whereIn('status', ['refunded', 'partially_refunded']);
            $topMethod = $payments->countBy('method')->sortDesc();
            $topMethodKey = $topMethod->keys()->first();
            $methodNames = ['cash' => 'Cash', 'wave' => 'Wave', 'aps' => 'APS', 'other' => 'Other', 'store_credit' => 'Store credit'];

            // Credit totals.
            $creditAdded = $creditTransactions->where('type', 'credit')->sum('amount');
            $creditUsed = $creditTransactions->where('type', 'debit')->sum('amount');

            $canStartSubscription = auth()->user()->can('subscriptions.manage') && $customer->customer_type === 'subscription';
        @endphp

        {{-- Packages: one card per subscription --}}
        <div x-show="tab === 'packages'" x-cloak class="flex flex-col gap-4" data-tab-packages>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <h3 class="text-lg font-extrabold text-ink">Packages</h3>
                <span class="text-sm text-ink-muted">Every subscription this customer has had</span>
                <span class="flex-1"></span>
                @if ($canStartSubscription)
                    @if ($hasOutstandingBalance)
                        <span class="inline-flex items-center h-10 px-4 rounded-lg bg-surface-2 text-ink-faint text-sm font-bold cursor-not-allowed" title="Settle the outstanding balance first">+ New subscription</span>
                    @else
                        <button type="button" @click="$dispatch('open-panel', 'new-subscription')" class="inline-flex items-center h-10 px-4 rounded-lg bg-accent text-white text-sm font-bold shadow-sm hover:opacity-90 transition-opacity">+ New subscription</button>
                    @endif
                @endif
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                @forelse ($subscriptions as $subscription)
                    @php
                        $live = $subscription->status !== 'cancelled';
                        $latestCycle = $subscription->cycles->first();
                        $price = $latestCycle?->monthly_price_snapshot ?? $subscription->subscriptionPackage->monthly_price;
                        $cycleCollections = $latestCycle ? $subscription->collections->where('subscription_cycle_id', $latestCycle->id) : collect();
                        $note = match (true) {
                            $subscription->status === 'cancelled' => $subscription->end_date ? 'Ended '.$subscription->end_date->format('M j, Y') : 'Cancelled',
                            $subscription->status === 'paused' => 'Paused',
                            $latestCycle !== null => $latestCycle->starts_on->format('M').' cycle: '.$cycleCollections->where('status', 'collected')->count().' of '.$cycleCollections->count().' pickups used',
                            default => 'No cycle yet',
                        };
                    @endphp
                    <div class="bg-surface border rounded-2xl overflow-hidden shadow-sm {{ $live ? 'border-accent-soft' : 'border-line opacity-80' }}">
                        <div class="h-1.5 {{ $live ? 'bg-accent' : 'bg-line-strong' }}"></div>
                        <div class="p-5 flex flex-col gap-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="text-[17px] font-extrabold text-ink truncate">{{ $subscription->subscriptionPackage->name }}</div>
                                    <div class="text-sm text-ink-muted">{{ $subscription->collection_type === 'scheduled' ? 'Scheduled' : 'Non-scheduled' }}</div>
                                </div>
                                <x-status-pill :status="$subscription->status" />
                            </div>
                            <div class="flex items-baseline gap-1">
                                <span class="text-2xl font-extrabold text-ink tabular-nums">GMD {{ number_format($price, 0) }}</span>
                                <span class="text-sm text-ink-muted">/ cycle</span>
                            </div>
                            <div class="grid grid-cols-3 gap-2">
                                <div class="bg-surface-2 rounded-lg px-2.5 py-2"><div class="text-[11px] text-ink-muted">Pickups</div><div class="font-mono font-bold text-ink">{{ $subscription->collections_per_month }}</div></div>
                                <div class="bg-surface-2 rounded-lg px-2.5 py-2"><div class="text-[11px] text-ink-muted">Clothes</div><div class="font-mono font-bold text-ink">{{ $subscription->max_clothes_per_cycle }}</div></div>
                                <div class="bg-surface-2 rounded-lg px-2.5 py-2"><div class="text-[11px] text-ink-muted">Since</div><div class="font-mono font-bold text-ink">{{ $subscription->start_date->format('M Y') }}</div></div>
                            </div>
                            <div class="flex items-center justify-between gap-3 pt-3 border-t border-line text-[13px]">
                                <span class="text-ink-muted">{{ $note }}</span>
                                <a href="{{ route('subscriptions.show', $subscription) }}" class="{{ $viewAll }}">View <span aria-hidden="true">&rarr;</span></a>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="md:col-span-2 xl:col-span-3 bg-surface border border-line rounded-2xl p-10 text-center text-ink-muted text-sm">No packages yet.</div>
                @endforelse
            </div>
        </div>

        {{-- Orders: summary, filters, search, table --}}
        <div x-show="tab === 'orders'" x-cloak class="flex flex-col gap-4" data-tab-orders>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <x-summary-tile label="All orders" :value="$orders->count()" :sub="$orders->isNotEmpty() ? 'since '.$orders->last()->created_at->format('M Y') : 'none yet'" icon="clipboard" tone="blue" />
                <x-summary-tile label="In the shop" :value="$ordersInShop->count()" :sub="$ordersInShop->where('order.status', 'completed')->count().' ready to hand over'" icon="washer" tone="amber" :highlight="$ordersInShop->isNotEmpty()" />
                @if ($ordersUnpaid->isNotEmpty())
                    <x-summary-tile label="Unpaid" :value="$ordersUnpaid->count()" :sub="'GMD '.number_format($ordersUnpaid->sum('due'), 2).' owed'" icon="alert" tone="critical" highlight />
                @else
                    <x-summary-tile label="Unpaid" value="0" sub="all paid" icon="check" tone="success" />
                @endif
                <x-summary-tile label="Last order" :value="$lastOrder?->created_at->format('M j') ?? '—'" :sub="$lastOrder?->order_number" icon="receipt" tone="navy" />
            </div>

            <div class="bg-surface border border-line rounded-2xl shadow-sm overflow-hidden" x-data="{{ $tableState }}">
                <div class="flex flex-wrap items-center gap-2 px-4 py-3.5 border-b border-line">
                    <span class="text-[15px] font-extrabold text-ink mr-2">Orders</span>
                    @foreach (['all' => ['All', $orderRows->count()], 'walk' => ['Walk-in', $orderRows->where('isCycleOrder', false)->count()], 'sub' => ['Subscription', $orderRows->where('isCycleOrder', true)->count()], 'unpaid' => ['Unpaid', $ordersUnpaid->count()]] as $key => [$label, $count])
                        <button type="button" @click="filter = '{{ $key }}'" :class="filter === '{{ $key }}' ? '{{ $chipOn }}' : '{{ $chipOff }}'" class="{{ $chip }}">{{ $label }} <span class="font-mono opacity-70">{{ $count }}</span></button>
                    @endforeach
                    <span class="flex-1"></span>
                    <label class="sr-only" for="orders-search">Search orders</label>
                    <input id="orders-search" type="search" x-model.debounce.200ms="q" placeholder="Search order number…" class="h-10 w-full sm:w-56 bg-surface border-line-strong rounded-lg text-sm focus:border-accent focus:ring-accent">
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm min-w-[720px]">
                        <thead class="bg-surface-2">
                            <tr>
                                <th class="{{ $th }}">Order</th>
                                <th class="{{ $th }}">Source</th>
                                <th class="{{ $th }}">Status</th>
                                <th class="{{ $th }} !text-right">Total</th>
                                <th class="{{ $th }} !text-right">Balance</th>
                                <th class="{{ $th }}">Created</th>
                            </tr>
                        </thead>
                        <tbody x-ref="body">
                            @foreach ($orderRows as $row)
                                @php $order = $row->order; @endphp
                                <tr data-row="{{ $order->id }}" data-tags="{{ trim(($row->isCycleOrder ? 'sub' : 'walk').($row->due > 0 ? ' unpaid' : '')) }}" data-search="{{ Str::lower($order->order_number) }}" x-show="shown.has('{{ $order->id }}')" class="border-t border-line {{ $row->due > 0 ? 'bg-red-50 hover:bg-red-100 dark:bg-critical-soft' : 'hover:bg-surface-2' }}">
                                    <td class="px-4 py-3"><a href="{{ route('orders.show', $order) }}" class="font-mono font-bold text-accent-ink hover:underline">{{ $order->order_number }}</a></td>
                                    <td class="px-4 py-3">
                                        <span class="inline-flex items-center text-xs font-bold px-2.5 py-1 rounded-full {{ $row->isCycleOrder ? 'bg-accent-soft text-accent-ink' : 'bg-pill-bg text-pill-ink' }}">{{ $row->isCycleOrder ? 'Subscription' : 'Walk-in' }}</span>
                                    </td>
                                    <td class="px-4 py-3"><x-status-pill :status="$order->status" /></td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums text-ink">{{ $row->isCycleOrder && (float) $order->total_amount <= 0 ? 'Plan' : 'GMD '.number_format($order->total_amount, 2) }}</td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums font-bold">
                                        @if ($row->cancelled)
                                            <span class="text-ink-muted font-normal">Not charged</span>
                                        @elseif ($row->due > 0)
                                            <span class="text-critical">GMD {{ number_format($row->due, 2) }} due</span>
                                        @else
                                            <span class="text-success">Paid in full</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 font-mono text-xs text-ink-muted whitespace-nowrap">{{ $order->created_at->format('M j, Y H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p x-show="total === 0" class="px-4 py-10 text-center text-ink-muted text-sm">{{ $orders->isEmpty() ? 'No orders yet.' : 'No orders match.' }}</p>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-t border-line text-[13px] text-ink-muted">
                    <span x-text="total === 0 ? '' : 'Showing ' + (page * per + 1) + '–' + Math.min(total, (page + 1) * per) + ' of ' + total + ' orders'"></span>
                    <span class="flex gap-1.5" x-show="pages > 1">
                        <button type="button" @click="page--" :disabled="page === 0" class="h-9 px-3 rounded-lg bg-surface-2 text-ink font-bold disabled:text-ink-faint disabled:cursor-not-allowed">&larr; Prev</button>
                        <button type="button" @click="page++" :disabled="page >= pages - 1" class="h-9 px-3 rounded-lg bg-surface-2 text-ink font-bold disabled:text-ink-faint disabled:cursor-not-allowed">Next &rarr;</button>
                    </span>
                </div>
            </div>
        </div>

        {{-- Payments: summary, filters, search, table --}}
        <div x-show="tab === 'payments'" x-cloak class="flex flex-col gap-4" data-tab-payments>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <x-summary-tile label="Paid in total" :value="'GMD '.number_format($stats['lifetimeSpend'], 2)" :sub="$payments->count().' '.Str::plural('payment', $payments->count())" icon="analytics" tone="success" highlight />
                <x-summary-tile label="Last payment" :value="$lastPayment ? 'GMD '.number_format($lastPayment->amount, 2) : '—'" :sub="$lastPayment ? $lastPayment->created_at->format('M j').' · '.$lastPayment->methodLabel() : 'none yet'" icon="wallet" tone="blue" />
                <x-summary-tile label="Refunded" :value="$refundedPayments->count()" :sub="Str::plural('payment', $refundedPayments->count()).' refunded'" icon="repeat" tone="amber" :highlight="$refundedPayments->isNotEmpty()" />
                <x-summary-tile label="Most used" :value="$topMethodKey ? ($methodNames[$topMethodKey] ?? ucfirst($topMethodKey)) : '—'" :sub="$topMethodKey ? $topMethod->first().' of '.$payments->count().' payments' : null" icon="zap" tone="navy" />
            </div>

            <div class="bg-surface border border-line rounded-2xl shadow-sm overflow-hidden" x-data="{{ $tableState }}">
                <div class="flex flex-wrap items-center gap-2 px-4 py-3.5 border-b border-line">
                    <span class="text-[15px] font-extrabold text-ink mr-2">Payments</span>
                    @foreach (['all' => ['All', $payments->count()], 'order' => ['Orders', $payments->whereNotNull('order_id')->count()], 'sub' => ['Subscription fees', $payments->whereNull('order_id')->count()], 'refunded' => ['Refunded', $refundedPayments->count()]] as $key => [$label, $count])
                        <button type="button" @click="filter = '{{ $key }}'" :class="filter === '{{ $key }}' ? '{{ $chipOn }}' : '{{ $chipOff }}'" class="{{ $chip }}">{{ $label }} <span class="font-mono opacity-70">{{ $count }}</span></button>
                    @endforeach
                    <span class="flex-1"></span>
                    <label class="sr-only" for="payments-search">Search payments</label>
                    <input id="payments-search" type="search" x-model.debounce.200ms="q" placeholder="Search payments…" class="h-10 w-full sm:w-56 bg-surface border-line-strong rounded-lg text-sm focus:border-accent focus:ring-accent">
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm min-w-[680px]">
                        <thead class="bg-surface-2">
                            <tr>
                                <th class="{{ $th }}">Date</th>
                                <th class="{{ $th }}">For</th>
                                <th class="{{ $th }}">Method</th>
                                <th class="{{ $th }}">Status</th>
                                <th class="{{ $th }} !text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody x-ref="body">
                            @foreach ($payments as $payment)
                                @php
                                    $planName = $payment->subscription?->subscriptionPackage?->name ?? 'Subscription';
                                    $forText = $payment->order ? $payment->order->order_number : $planName;
                                    $refunded = in_array($payment->status, ['refunded', 'partially_refunded'], true);
                                    $tags = ($payment->order_id ? 'order' : 'sub').($refunded ? ' refunded' : '');
                                @endphp
                                <tr data-row="{{ $payment->id }}" data-tags="{{ $tags }}" data-search="{{ Str::lower($forText.' '.$payment->methodLabel()) }}" x-show="shown.has('{{ $payment->id }}')" class="border-t border-line {{ $refunded ? 'bg-amber-50 hover:bg-amber-100 dark:bg-surface-2' : 'hover:bg-surface-2' }}">
                                    <td class="px-4 py-3 font-mono text-xs text-ink-muted whitespace-nowrap">{{ $payment->created_at->format('M j, Y H:i') }}</td>
                                    <td class="px-4 py-3">
                                        @if ($payment->order)
                                            <a href="{{ route('orders.show', $payment->order) }}" class="font-mono font-bold text-accent-ink hover:underline">{{ $payment->order->order_number }}</a>
                                            <div class="text-xs text-ink-muted">{{ $payment->order->order_source === 'walk_in' ? 'Walk-in order' : 'Subscription order' }}</div>
                                        @else
                                            <span class="font-bold text-ink">{{ $planName }}</span>
                                            <div class="text-xs text-ink-muted">{{ $payment->subscriptionCycle ? $payment->subscriptionCycle->starts_on->format('M Y').' fee' : 'Subscription fee' }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3"><span class="inline-flex items-center text-xs font-bold px-2.5 py-1 rounded-full {{ $methodTone[$payment->method] ?? 'bg-pill-bg text-pill-ink' }}">{{ $payment->methodLabel() }}</span></td>
                                    <td class="px-4 py-3"><x-status-pill :status="$payment->status" /></td>
                                    <td class="px-4 py-3 text-right font-mono font-bold tabular-nums {{ $payment->status === 'refunded' ? 'text-amber-700 line-through' : 'text-ink' }}">GMD {{ number_format($payment->amount, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p x-show="total === 0" class="px-4 py-10 text-center text-ink-muted text-sm">{{ $payments->isEmpty() ? 'No payments yet.' : 'No payments match.' }}</p>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-t border-line text-[13px] text-ink-muted">
                    <span x-text="total === 0 ? '' : 'Showing ' + (page * per + 1) + '–' + Math.min(total, (page + 1) * per) + ' of ' + total + ' payments'"></span>
                    <span class="flex gap-1.5" x-show="pages > 1">
                        <button type="button" @click="page--" :disabled="page === 0" class="h-9 px-3 rounded-lg bg-surface-2 text-ink font-bold disabled:text-ink-faint disabled:cursor-not-allowed">&larr; Prev</button>
                        <button type="button" @click="page++" :disabled="page >= pages - 1" class="h-9 px-3 rounded-lg bg-surface-2 text-ink font-bold disabled:text-ink-faint disabled:cursor-not-allowed">Next &rarr;</button>
                    </span>
                </div>
            </div>
        </div>

        {{-- Damage: one card per report --}}
        <div x-show="tab === 'damage'" x-cloak class="flex flex-col gap-3" data-tab-damage>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <h3 class="text-lg font-extrabold text-ink">Damage reports</h3>
                <span class="text-sm text-ink-muted">Items reported damaged on this customer's orders</span>
            </div>
            @forelse ($damageRecords as $damage)
                @php
                    $closed = in_array($damage->status, ['resolved', 'rejected'], true);
                    $resolution = $damage->resolution;
                    $outcome = match (true) {
                        $resolution !== null => match ($resolution->resolution_type) {
                            'store_credit' => 'Paid out GMD '.number_format($resolution->amount, 2).' as store credit',
                            'cash' => 'Paid out GMD '.number_format($resolution->amount, 2).' in cash',
                            default => 'Item replaced',
                        },
                        $damage->status === 'rejected' => 'Claim rejected',
                        $damage->status === 'pending_review' => 'Waiting for a manager to review',
                        default => ucfirst(str_replace('_', ' ', $damage->status)),
                    };
                @endphp
                <div class="bg-surface border border-line rounded-2xl shadow-sm px-5 py-4 flex flex-wrap items-center gap-x-4 gap-y-2">
                    <span class="w-10 h-10 rounded-lg flex items-center justify-center flex-none {{ $closed ? 'bg-success-soft text-success' : 'bg-amber-100 text-amber-700' }}"><x-nav-icon name="alert" class="w-4.5 h-4.5" /></span>
                    <div class="flex-[1_1_14rem] min-w-0">
                        <div class="font-extrabold text-ink truncate">{{ $damage->damageType->name ?? 'Damage' }}@if ($damage->item_description) · <span class="font-semibold">{{ $damage->itemLabel() }}</span>@endif</div>
                        <div class="text-[13px] text-ink-muted">Order <a href="{{ route('orders.show', $damage->order) }}" class="font-mono font-bold text-accent-ink hover:underline">{{ $damage->order->order_number }}</a> · reported {{ $damage->created_at->format('M j, Y') }}</div>
                    </div>
                    <div class="flex-[1_1_12rem] text-[13px] text-ink-muted">{{ $outcome }}</div>
                    <x-status-pill :status="$damage->status" />
                    <a href="{{ route('damage.show', $damage) }}" class="{{ $viewAll }}">View <span aria-hidden="true">&rarr;</span></a>
                </div>
            @empty
                <div class="bg-surface border border-line rounded-2xl p-10 text-center text-ink-muted text-sm">No damage reports.</div>
            @endforelse
        </div>

        {{-- Credit history: balance card + timeline --}}
        <div x-show="tab === 'credit'" x-cloak class="flex flex-wrap gap-5 items-start" data-tab-credit>
            <div class="flex-[1_1_16rem] bg-surface border border-line border-t-4 border-t-amber-500 rounded-2xl p-5 shadow-sm min-w-0">
                <div class="text-xs font-bold text-ink-muted">Store credit now</div>
                <div class="text-3xl font-extrabold text-ink tabular-nums mt-1 mb-1.5">GMD {{ number_format($customer->store_credit_balance, 2) }}</div>
                <p class="text-[13px] text-ink-muted">Credit comes from refunds and damage payouts, and can be applied when paying an order or a subscription fee.</p>
                <div class="grid grid-cols-2 gap-2 mt-4">
                    <div class="bg-success-soft rounded-lg px-2.5 py-2"><div class="text-[11px] text-success">Added</div><div class="font-mono font-bold text-success">GMD {{ number_format($creditAdded, 2) }}</div></div>
                    <div class="bg-critical-soft rounded-lg px-2.5 py-2"><div class="text-[11px] text-critical">Used</div><div class="font-mono font-bold text-critical">GMD {{ number_format($creditUsed, 2) }}</div></div>
                </div>
            </div>
            <div class="flex-[3_1_28rem] {{ $card }}">
                <div class="{{ $cardTitle }}">History</div>
                @forelse ($creditTransactions as $credit)
                    @php $isCredit = $credit->type === 'credit'; @endphp
                    <div class="flex gap-3.5 py-3 {{ $loop->first ? '' : 'border-t border-line' }}">
                        <span class="w-8 h-8 rounded-full flex items-center justify-center flex-none font-extrabold {{ $isCredit ? 'bg-success-soft text-success' : 'bg-critical-soft text-critical' }}" aria-hidden="true">{{ $isCredit ? '+' : '−' }}</span>
                        <div class="flex-1 min-w-0">
                            <div class="flex justify-between gap-3">
                                <span class="font-bold text-ink">{{ $credit->notes ?: ucfirst(str_replace('_', ' ', $credit->reference_type ?? ($isCredit ? 'Credit' : 'Used'))) }}</span>
                                <span class="font-mono font-bold tabular-nums whitespace-nowrap {{ $isCredit ? 'text-success' : 'text-critical' }}">{{ $isCredit ? '+' : '−' }} GMD {{ number_format($credit->amount, 2) }}</span>
                            </div>
                            <div class="flex justify-between gap-3 text-xs text-ink-muted">
                                <span class="font-mono">{{ $credit->created_at->format('M j, Y H:i') }}</span>
                                <span>Balance after <span class="font-mono">GMD {{ number_format($credit->balance_after, 2) }}</span></span>
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-ink-muted">No credit activity yet.</p>
                @endforelse
            </div>
        </div>

        @can('payments.manage')
            @foreach ($unpaidCycles as $cycle)
                @php $cycleDue = $cycle->balanceDue(); @endphp
                <x-slide-panel name="record-cycle-payment-{{ $cycle->id }}" title="Record Payment" :open="$errors->any() && (int) old('subscription_cycle_id') === $cycle->id">
                    <form method="POST" action="{{ route('subscriptionCycles.payments.record', $cycle) }}" class="space-y-4">
                        @csrf
                        <input type="hidden" name="subscription_cycle_id" value="{{ $cycle->id }}">
                        <p class="text-sm text-ink-muted">
                            {{ $cycle->subscription->subscriptionPackage->name }} — {{ $cycle->starts_on->format('M Y') }} —
                            balance due: <span class="font-mono text-ink font-semibold">GMD {{ number_format($cycleDue, 2) }}</span>
                        </p>

                        @if ($customer->store_credit_balance > 0)
                            <div>
                                <x-input-label for="cyclecp_credit_applied_{{ $cycle->id }}" value="Apply store credit" />
                                <x-text-input id="cyclecp_credit_applied_{{ $cycle->id }}" name="credit_applied" type="number" step="0.01" min="0" max="{{ min($customer->store_credit_balance, $cycleDue) }}" class="block w-full" />
                                <p class="text-xs text-ink-faint mt-1">Of GMD {{ number_format($customer->store_credit_balance, 2) }} available.</p>
                                @if ((int) old('subscription_cycle_id') === $cycle->id)
                                    <x-input-error :messages="$errors->get('credit_applied')" class="mt-1.5" />
                                @endif
                            </div>
                        @endif

                        <div>
                            <x-input-label for="cyclecp_amount_{{ $cycle->id }}" value="Amount collected (GMD)" />
                            <x-text-input id="cyclecp_amount_{{ $cycle->id }}" name="amount" type="number" step="0.01" min="0" class="block w-full" required />
                            @if ((int) old('subscription_cycle_id') === $cycle->id)
                                <x-input-error :messages="$errors->get('amount')" class="mt-1.5" />
                            @endif
                        </div>

                        @php
                            $cycleOldMethod = old('subscription_cycle_id') == $cycle->id && in_array(old('method'), ['cash', 'wave', 'aps', 'other'], true)
                                ? old('method')
                                : 'cash';
                        @endphp
                        <div x-data="{ method: '{{ $cycleOldMethod }}' }">
                            <div>
                                <x-input-label for="cyclecp_method_{{ $cycle->id }}" value="Method" />
                                <select id="cyclecp_method_{{ $cycle->id }}" name="method" x-model="method" class="block w-full bg-surface border-line-strong text-ink rounded-lg shadow-sm text-sm focus:border-accent focus:ring-accent">
                                    <option value="cash">Cash</option>
                                    <option value="wave">Wave</option>
                                    <option value="aps">APS</option>
                                    <option value="other">Other</option>
                                </select>
                                @if ((int) old('subscription_cycle_id') === $cycle->id)
                                    <x-input-error :messages="$errors->get('method')" class="mt-1.5" />
                                @endif
                            </div>

                            <div x-show="method === 'other'" x-cloak class="mt-4">
                                <x-input-label for="cyclecp_method_note_{{ $cycle->id }}" value="Specify payment method" />
                                <x-text-input id="cyclecp_method_note_{{ $cycle->id }}" name="method_note" type="text" class="block w-full" />
                                @if ((int) old('subscription_cycle_id') === $cycle->id)
                                    <x-input-error :messages="$errors->get('method_note')" class="mt-1.5" />
                                @endif
                            </div>
                        </div>

                        <div class="flex items-center gap-3">
                            <x-primary-button>Record Payment</x-primary-button>
                            <button type="button" @click="open = false" class="text-sm text-ink-muted hover:text-ink">Cancel</button>
                        </div>
                    </form>
                </x-slide-panel>
            @endforeach
        @endcan

        @can('payments.manage')
            @foreach ($unpaidOrders as $order)
                @php $orderDue = $order->balanceDue(); @endphp
                <x-slide-panel name="record-payment-{{ $order->id }}" title="Record Payment" :open="$errors->any() && (int) old('order_id') === $order->id">
                    <form method="POST" action="{{ route('orders.payments.record', $order) }}" class="space-y-4">
                        @csrf
                        <input type="hidden" name="order_id" value="{{ $order->id }}">
                        <p class="text-sm text-ink-muted">
                            Order <a href="{{ route('orders.show', $order) }}" class="font-mono text-accent-ink hover:underline">{{ $order->order_number }}</a> —
                            balance due: <span class="font-mono text-ink font-semibold">GMD {{ number_format($orderDue, 2) }}</span>
                        </p>

                        @if ($customer->store_credit_balance > 0)
                            <div>
                                <x-input-label for="cp_credit_applied_{{ $order->id }}" value="Apply store credit" />
                                <x-text-input id="cp_credit_applied_{{ $order->id }}" name="credit_applied" type="number" step="0.01" min="0" max="{{ min($customer->store_credit_balance, $orderDue) }}" class="block w-full" />
                                <p class="text-xs text-ink-faint mt-1">Of GMD {{ number_format($customer->store_credit_balance, 2) }} available.</p>
                                @if ((int) old('order_id') === $order->id)
                                    <x-input-error :messages="$errors->get('credit_applied')" class="mt-1.5" />
                                @endif
                            </div>
                        @endif

                        <div>
                            <x-input-label for="cp_amount_{{ $order->id }}" value="Amount collected (GMD)" />
                            <x-text-input id="cp_amount_{{ $order->id }}" name="amount" type="number" step="0.01" min="0" class="block w-full" required />
                            @if ((int) old('order_id') === $order->id)
                                <x-input-error :messages="$errors->get('amount')" class="mt-1.5" />
                            @endif
                        </div>

                        @php
                            $orderOldMethod = old('order_id') == $order->id && in_array(old('method'), ['cash', 'wave', 'aps', 'other'], true)
                                ? old('method')
                                : 'cash';
                        @endphp
                        <div x-data="{ method: '{{ $orderOldMethod }}' }">
                            <div>
                                <x-input-label for="cp_method_{{ $order->id }}" value="Method" />
                                <select id="cp_method_{{ $order->id }}" name="method" x-model="method" class="block w-full bg-surface border-line-strong text-ink rounded-lg shadow-sm text-sm focus:border-accent focus:ring-accent">
                                    <option value="cash">Cash</option>
                                    <option value="wave">Wave</option>
                                    <option value="aps">APS</option>
                                    <option value="other">Other</option>
                                </select>
                                @if ((int) old('order_id') === $order->id)
                                    <x-input-error :messages="$errors->get('method')" class="mt-1.5" />
                                @endif
                            </div>

                            <div x-show="method === 'other'" x-cloak class="mt-4">
                                <x-input-label for="cp_method_note_{{ $order->id }}" value="Specify payment method" />
                                <x-text-input id="cp_method_note_{{ $order->id }}" name="method_note" type="text" class="block w-full" />
                                @if ((int) old('order_id') === $order->id)
                                    <x-input-error :messages="$errors->get('method_note')" class="mt-1.5" />
                                @endif
                            </div>
                        </div>

                        <div class="flex items-center gap-3">
                            <x-primary-button>Record Payment</x-primary-button>
                            <button type="button" @click="open = false" class="text-sm text-ink-muted hover:text-ink">Cancel</button>
                        </div>
                    </form>
                </x-slide-panel>
            @endforeach
        @endcan

        @can('collections.manage')
            @foreach ($upcomingCollections as $collection)
                @if ($collection->status === 'scheduled')
                    <x-slide-panel name="cancel-{{ $collection->id }}" title="Skip Collection" :open="$errors->any() && (int) old('cancel_collection_id') === $collection->id">
                        <form method="POST" action="{{ route('collections.cancel', $collection) }}" class="space-y-4">
                            @csrf
                            <input type="hidden" name="cancel_collection_id" value="{{ $collection->id }}">
                            <p class="text-sm text-ink-muted">
                                Cancels the <span class="font-mono text-ink">{{ $collection->scheduled_date?->format('Y-m-d') ?? 'anytime' }}</span> pickup and folds it into another one — that visit will cover both.
                            </p>
                            @php
                                $combineOptions = $collection->subscription->collections()
                                    ->where('status', 'scheduled')
                                    ->where('id', '!=', $collection->id)
                                    ->when($collection->subscription_cycle_id, fn ($q) => $q->where('subscription_cycle_id', $collection->subscription_cycle_id))
                                    ->orderBy('scheduled_date')
                                    ->get();
                            @endphp
                            <div>
                                <x-input-label for="cust_combine_into_{{ $collection->id }}" value="Combine into" />
                                <select id="cust_combine_into_{{ $collection->id }}" name="combined_into_collection_id" class="block w-full bg-surface border-line-strong text-ink rounded-lg shadow-sm text-sm focus:border-accent focus:ring-accent" required>
                                    <option value="">Select a pickup…</option>
                                    @foreach ($combineOptions as $option)
                                        <option value="{{ $option->id }}">{{ $option->scheduled_date?->format('Y-m-d') ?? 'Anytime (#'.$option->id.')' }}</option>
                                    @endforeach
                                </select>
                                @if ((int) old('cancel_collection_id') === $collection->id)
                                    <x-input-error :messages="$errors->get('combined_into_collection_id')" class="mt-1.5" />
                                @endif
                            </div>
                            <div>
                                <x-input-label for="cust_cancel_reason_{{ $collection->id }}" value="Reason" />
                                <textarea id="cust_cancel_reason_{{ $collection->id }}" name="reason" rows="2" placeholder="e.g. Customer travelling" class="w-full bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-lg shadow-sm text-sm" required></textarea>
                                @if ((int) old('cancel_collection_id') === $collection->id)
                                    <x-input-error :messages="$errors->get('reason')" class="mt-1.5" />
                                @endif
                            </div>
                            @if ($combineOptions->isEmpty())
                                <p class="text-xs text-critical">No other scheduled pickup to combine this into{{ $collection->subscription_cycle_id ? ' in this cycle' : '' }}.</p>
                            @endif
                            <div class="flex items-center gap-3">
                                <x-primary-button>Skip Collection</x-primary-button>
                                <button type="button" @click="open = false" class="text-sm text-ink-muted hover:text-ink">Close</button>
                            </div>
                        </form>
                    </x-slide-panel>
                @endif
            @endforeach
        @endcan

        @can('subscriptions.manage')
            @if ($customer->customer_type === 'subscription')
                <x-new-subscription-modal :customer="$customer" :packages="$subscriptionPackages" :open="session('open_panel') === 'new-subscription' ? true : null" />
            @endif

            @if ($editableManageableSubscription ?? null)
                <x-new-subscription-modal :customer="$customer" :packages="$subscriptionPackages" :subscription="$editableManageableSubscription" />
            @endif
        @endcan

        @can('customers.manage')
            <x-slide-panel name="customer-edit" title="Edit {{ $customer->full_name }}" wide :error-fields="['full_name', 'phone', 'email', 'customer_type', 'address', 'notes']">
                <form method="POST" action="{{ route('customers.update', $customer) }}">
                    @method('PUT')
                    @include('customers._form', ['panel' => true, 'owes' => $stats['balanceDue']])
                </form>
            </x-slide-panel>
        @endcan
    </div>
</x-app-layout>
