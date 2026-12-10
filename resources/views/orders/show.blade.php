<x-app-layout>
    <x-slot name="header">{{ $order->order_number }}</x-slot>

    <div class="flex items-center justify-between mb-6">
        <x-breadcrumbs :items="[
            ['label' => 'Customers', 'url' => route('customers.index')],
            ['label' => $order->customer->full_name, 'url' => route('customers.show', $order->customer)],
            ['label' => $order->order_number, 'url' => null],
        ]" />

        <a href="{{ route('orders.index') }}" class="inline-flex items-center gap-1.5 text-sm text-ink-muted hover:text-accent-ink transition-colors">
            <x-nav-icon name="clipboard" class="w-4 h-4" />
            All Orders
        </a>
    </div>

    
    @php
    $stageIcons = [
        'received' => 'box',
        'wash' => 'washer',
        'completed' => 'check',
        'collection' => 'truck',
    ];

    $stageLabels = [
        'received' => 'Received',
        'wash' => 'Start Wash',
        'completed' => 'Completed',
        'collection' => 'Collection',
    ];

    // Timeline-only labels.
    $stageCurrentLabels = [
        'received' => 'Received',
        'wash' => 'Wash',
        'completed' => 'Completed',
        'collection' => 'Collected',
    ];

    $stagePastLabels = [
        'received' => 'Received',
        'wash' => 'Washed',
        'completed' => 'Completed',
        'collection' => 'Collected',
    ];

    $stages = [...array_keys(\App\Models\Order::STAGE_SEQUENCE), 'collection'];

    $stageTimestamps = ['received' => $order->created_at];

    // Received has no order_status_history row, so use the order creator.
    $stageChangedBy = ['received' => $order->creator?->name];

    foreach ($order->statusHistory->sortBy('created_at') as $entry) {
        if (in_array($entry->to_status, $stages, true)) {
            $stageTimestamps[$entry->to_status] = $entry->created_at;
            $stageChangedBy[$entry->to_status] = $entry->changedBy?->name;
        }
    }

    $lastReachedIndex = 0;

    foreach ($stages as $i => $stage) {
        if (isset($stageTimestamps[$stage])) {
            $lastReachedIndex = $i;
        }
    }

    $isActiveOrder = ! $order->isTerminal();

    $nextIsWashing = $order->nextStatus() === 'wash';
    $nextIsCollection = $order->nextStatus() === 'collection';

    $paymentStatus = $order->combinedPaymentStatus();

    /*
    |--------------------------------------------------------------------------
    | Order and Subscription Cycle Balances
    |--------------------------------------------------------------------------
    */

    $cycle = $order->subscriptionCycle();
    $collection = $order->collection;

    // The order's own outstanding balance, such as an overage charge.
    $orderDue = $order->balanceDue();

    // Includes the cycle fee when applicable.
    $combinedDue = $order->combinedBalanceDue();

    $combinedPaid = $order->amountPaid()
        + ($cycle?->amountPaid() ?? 0);

    /*
    |--------------------------------------------------------------------------
    | Record Payment
    |--------------------------------------------------------------------------
    |
    | Keep the existing behavior for the Record Payment panel.
    | This allows the cycle fee to be paid early, even before the final
    | scheduled collection.
    |
    */

    $payableDue = (
        $orderDue > 0
        && $order->status !== 'cancelled'
    )
        ? $orderDue
        : ($cycle?->balanceDue() ?? 0);

    /*
    |--------------------------------------------------------------------------
    | Record Collection
    |--------------------------------------------------------------------------
    |
    | Walk-in orders:
    |   Their own outstanding balance must be paid.
    |
    | Subscription orders:
    |   Any order-specific balance (e.g. an overage charge) must be paid.
    |   The shared cycle fee is optional on non-final collections.
    |   On the LAST collection of the cycle, the order's balance AND the
    |   remaining cycle fee must both be paid (same rule as
    |   OrderController::advanceToCollection()).
    |
    */

    $isSubscription = $order->order_source === 'subscription';

    $isFinalSubscriptionCollection = $isSubscription
        && $cycle !== null
        && $collection !== null
        && $cycle->isLastScheduledCollection($collection);

    $collectionCycleDue = $order->status !== 'cancelled' ? ($cycle?->balanceDue() ?? 0) : 0;
    $collectionOrderDue = $order->status !== 'cancelled' ? $orderDue : 0;

    $collectionPayableDue = round($collectionOrderDue + ($isFinalSubscriptionCollection ? $collectionCycleDue : 0), 2);

    /*
    |--------------------------------------------------------------------------
    | Display Totals
    |--------------------------------------------------------------------------
    */

    $grandTotal = (float) $order->total_amount
        + ($cycle?->monthly_price_snapshot ?? 0);

    /*
    |--------------------------------------------------------------------------
    | Status Styling
    |--------------------------------------------------------------------------
    */

    $statusTones = [
        'received' => 'neutral',
        'wash' => 'active',
        'completed' => 'active',
        'collection' => 'success',
        'cancelled' => 'critical',
    ];

    $statusToneClasses = [
        'neutral' => 'bg-pill-bg text-pill-ink',
        'active' => 'bg-accent-soft text-accent-ink',
        'success' => 'bg-success-soft text-success',
        'critical' => 'bg-critical-soft text-critical',
    ];

    /*
    |--------------------------------------------------------------------------
    | Handling Card
    |--------------------------------------------------------------------------
    */

    $washStartedAt = $stageTimestamps['wash'] ?? null;
    $washEndedAt = $stageTimestamps['completed'] ?? null;

    $machineState = $order->status === 'wash'
        ? 'washing'
        : 'idle';

    $loadCount = $order->packageLines->sum(
        fn ($line) => $line->clothesLines->sum('quantity')
    );

    $washDuration = $washStartedAt && $washEndedAt
        ? $washStartedAt->diffForHumans($washEndedAt, true)
        : null;

    
@endphp

@php
    $express = $order->priority() === 'high';
    $statusNames = ['received' => 'Received', 'wash' => 'In wash', 'completed' => 'Ready', 'collection' => 'Collected', 'cancelled' => 'Cancelled'];
    $statusPill = [
        'received' => 'bg-accent-soft text-accent-ink',
        'wash' => 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200',
        'completed' => 'bg-success-soft text-success',
        'collection' => 'bg-teal-100 text-teal-700 dark:bg-teal-950 dark:text-teal-300',
        'cancelled' => 'bg-critical-soft text-critical',
    ];
    $initials = collect(explode(' ', $order->customer->full_name))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
    $packageCount = $order->packageLines->count();
    $turnaroundHours = \App\Models\Setting::get('laundry.default_turnaround_hours');
    $estReady = $turnaroundHours ? $order->created_at->copy()->addHours((int) $turnaroundHours) : null;
    $nextStep = $order->isTerminal() ? null : $order->nextStatus();
    $nextLabel = ['wash' => 'Start wash', 'completed' => 'Mark as ready', 'collection' => 'Record collection'][$nextStep] ?? null;
    $methodTone = [
        'cash' => 'bg-success-soft text-success',
        'wave' => 'bg-accent-soft text-accent-ink',
        'aps' => 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200',
    ];
    $card = 'bg-surface border border-line rounded-2xl shadow-sm p-5 flex flex-col gap-3 min-w-0';
    $cardTitle = 'text-[15px] font-extrabold text-ink flex items-center gap-2';
@endphp

{{-- Header card: who, what stage, and the next thing to do. --}}
<section
    data-order-header
    class="bg-surface border border-line border-t-4 border-t-accent rounded-2xl shadow-sm p-5 mb-4 flex flex-wrap items-center gap-4"
    x-data="{
        status: @js($order->status),
        names: @js($statusNames),
        pills: @js($statusPill),
        init() {
            window.Echo.private('orders').listen('.order.status-changed', (e) => {
                if (e.orderId === {{ $order->id }}) this.status = e.toStatus;
            });
        }
    }"
>
    <span class="w-[60px] h-[60px] rounded-full bg-[#0b1e3f] text-white flex items-center justify-center text-xl font-extrabold flex-none">{{ $initials }}</span>
    <div class="flex-[1_1_22rem] min-w-0">
        <h1 class="font-mono text-2xl font-bold text-ink flex flex-wrap items-center gap-2.5">
            {{ $order->order_number }}
            @if ($express)
                <span data-express class="inline-flex items-center gap-1 font-sans text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200">
                    <svg class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13 2L4 14h7l-1 8 9-12h-7z"/></svg>Express
                </span>
            @endif
        </h1>
        <div class="flex flex-wrap items-center gap-2 mt-1.5 text-sm text-ink-muted">
            <a href="{{ route('customers.show', $order->customer) }}" class="font-bold text-accent-ink hover:underline">{{ $order->customer->full_name }}</a>
            <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-pill-bg text-pill-ink">{{ $order->order_source === 'walk_in' ? 'Walk-in order' : 'Subscription pickup' }}</span>
            <span data-status-pill class="text-[11px] font-bold px-2.5 py-0.5 rounded-full {{ $statusPill[$order->status] ?? $statusPill['collection'] }}" :class="pills[status] ?? pills.collection" x-text="names[status] ?? status">{{ $statusNames[$order->status] ?? ucfirst($order->status) }}</span>
            <span>Created {{ $order->created_at->isToday() ? 'today '.$order->created_at->format('H:i') : $order->created_at->format('M j, H:i') }}@if ($order->creator) by {{ $order->creator->name }}@endif</span>
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        @if ($order->receipt)
            <a href="{{ route('orders.receipt', $order) }}" target="_blank" class="inline-flex items-center gap-1.5 h-11 px-4 rounded-lg bg-accent-soft text-accent-ink text-sm font-bold hover:bg-accent hover:text-white transition-colors">
                <x-nav-icon name="receipt" class="w-4 h-4" /> Receipt
            </a>
        @endif
        @can('payments.manage')
            @if ($payableDue > 0)
                <button type="button" data-header-pay @click="$dispatch('open-panel', 'record-payment')" class="h-11 px-4 rounded-lg bg-critical-soft text-critical text-sm font-bold hover:bg-critical hover:text-white transition-colors">Record payment</button>
            @endif
        @endcan
        @can('orders.manage')
            @if ($nextLabel)
                @if ($nextIsWashing || $nextIsCollection)
                    <button type="button" data-next-step @click="$dispatch('open-panel', '{{ $nextIsWashing ? 'select-washing-machine' : 'record-collection' }}')" class="h-11 px-4 rounded-lg bg-accent text-white text-sm font-bold hover:opacity-90">{{ $nextLabel }} →</button>
                @else
                    <form method="POST" action="{{ route('orders.advance', $order) }}">
                        @csrf
                        <button type="submit" data-next-step class="h-11 px-4 rounded-lg bg-accent text-white text-sm font-bold hover:opacity-90">{{ $nextLabel }} →</button>
                    </form>
                @endif
            @endif
        @endcan
    </div>
</section>

{{-- Money and time at a glance --}}
<div data-order-tiles class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
    <div class="rounded-2xl border border-line bg-surface shadow-sm p-4 min-w-0">
        <div class="text-xs font-bold text-ink-muted">{{ $cycle ? 'Cycle total' : 'Order total' }}</div>
        <div class="font-mono text-xl font-bold text-ink tabular-nums mt-0.5">GMD {{ number_format($grandTotal, 2) }}</div>
        <div class="text-xs text-ink-muted">{{ $loadCount }} {{ Str::plural('piece', $loadCount) }} · {{ $packageCount }} {{ Str::plural('package', $packageCount) }}</div>
    </div>
    <div class="rounded-2xl border border-line bg-surface shadow-sm p-4 min-w-0">
        <div class="text-xs font-bold text-success">Paid so far</div>
        <div class="font-mono text-xl font-bold text-success tabular-nums mt-0.5">GMD {{ number_format($combinedPaid, 2) }}</div>
        <div class="text-xs text-ink-muted">{{ $order->payments->count() }} {{ Str::plural('payment', $order->payments->count()) }}{{ $cycle ? ' on this order' : '' }}</div>
    </div>
    @if ($combinedDue > 0)
        <div data-tile-due class="rounded-2xl border border-red-200 bg-red-50 dark:border-critical dark:bg-critical-soft shadow-sm p-4 min-w-0">
            <div class="text-xs font-bold text-critical">Balance due</div>
            <div class="font-mono text-xl font-bold text-critical tabular-nums mt-0.5">GMD {{ number_format($combinedDue, 2) }}</div>
            <div class="text-xs text-ink-muted">{{ $order->status === 'collection' ? 'still owed' : ($order->order_source === 'walk_in' ? 'must be paid before pickup' : 'on this subscription') }}</div>
        </div>
    @else
        <div data-tile-due class="rounded-2xl border border-green-200 bg-green-50 dark:border-success dark:bg-success-soft shadow-sm p-4 min-w-0">
            <div class="text-xs font-bold text-success">Payment</div>
            <div class="text-xl font-extrabold text-success mt-0.5">Paid in full</div>
            <div class="text-xs text-ink-muted">nothing left to pay</div>
        </div>
    @endif
    <div class="rounded-2xl border border-line bg-surface shadow-sm p-4 min-w-0">
        @if ($order->status === 'collection' && isset($stageTimestamps['collection']))
            <div class="text-xs font-bold text-ink-muted">Collected</div>
            <div class="font-mono text-xl font-bold text-ink mt-0.5">{{ $stageTimestamps['collection']->format('M j, H:i') }}</div>
            <div class="text-xs text-ink-muted truncate">by {{ $order->collectedByDisplayName() ?? '—' }}</div>
        @elseif ($order->status === 'cancelled')
            <div class="text-xs font-bold text-critical">Cancelled</div>
            <div class="text-xl font-extrabold text-critical mt-0.5">No work left</div>
            <div class="text-xs text-ink-muted truncate">{{ $order->cancellation_reason ?: 'No reason given' }}</div>
        @elseif ($estReady)
            <div class="text-xs font-bold text-ink-muted">Est. ready</div>
            <div class="font-mono text-xl font-bold text-ink mt-0.5">{{ $estReady->format($estReady->isToday() ? 'H:i' : 'M j, H:i') }}</div>
            <div class="text-xs {{ $estReady->isPast() && $order->status !== 'completed' ? 'text-critical font-bold' : 'text-ink-muted' }}">{{ $order->status === 'completed' ? 'ready now' : ($estReady->isPast() ? 'running late' : $estReady->diffForHumans(['parts' => 2, 'short' => true])) }}</div>
        @else
            <div class="text-xs font-bold text-ink-muted">Stage</div>
            <div class="text-xl font-extrabold text-ink mt-0.5">{{ $statusNames[$order->status] ?? ucfirst($order->status) }}</div>
            <div class="text-xs text-ink-muted">since {{ ($stageTimestamps[$order->status] ?? $order->created_at)->format('M j, H:i') }}</div>
        @endif
    </div>
</div>

{{-- Progress: one step per stage; the next one is clickable. --}}
<div
    data-order-progress
    class="bg-surface border border-line rounded-2xl px-6 pt-6 pb-5 mb-5 shadow-sm overflow-x-auto"
    x-data="{
        status: @js($order->status),
        stages: @js($stages),
        currentIndex: @js($lastReachedIndex),
        isActive: @js($isActiveOrder),
        timestamps: @js(collect($stageTimestamps)->map(fn ($t) => $t->format('M d, g:i A'))),
        futureLabels: @js($stageLabels),
        currentLabels: @js($stageCurrentLabels),
        pastLabels: @js($stagePastLabels),
        {{-- The stage just reached: its circle plays the dots-join animation once. --}}
        joining: null,
        join(stage) {
            this.joining = null;
            this.$nextTick(() => {
                this.joining = stage;
                clearTimeout(this.joinTimer);
                this.joinTimer = setTimeout(() => this.joining = null, 3400);
            });
        },
        labelFor(i, stage) {
            if (i < this.currentIndex || (i === this.currentIndex && !this.isActive)) return this.pastLabels[stage];
            if (i === this.currentIndex && this.isActive) return this.currentLabels[stage];
            return this.futureLabels[stage];
        },
        init() {
            @if (in_array(session('advanced_to'), $stages, true))
                this.join(@js(session('advanced_to')));
            @endif
            window.Echo.private('orders').listen('.order.status-changed', (e) => {
                if (e.orderId !== {{ $order->id }}) return;
                if (e.toStatus !== this.status && this.stages.includes(e.toStatus)) this.join(e.toStatus);
                this.status = e.toStatus;
                const idx = this.stages.indexOf(e.toStatus);
                if (idx !== -1) this.currentIndex = idx;
                this.isActive = ! ['collection', 'cancelled'].includes(e.toStatus);
                this.timestamps[e.toStatus] = new Date().toLocaleString('en-US', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
            });
        }
    }"
>
    <div class="flex items-start min-w-max">
        @foreach ($stages as $i => $stage)
            @php
                $canAdvance = $i === $lastReachedIndex + 1 && $isActiveOrder && auth()->user()?->can('orders.manage');
                $initialStageLabel = match (true) {
                    $i < $lastReachedIndex || ($i === $lastReachedIndex && ! $isActiveOrder) => $stagePastLabels[$stage],
                    $i === $lastReachedIndex && $isActiveOrder => $stageCurrentLabels[$stage],
                    default => $stageLabels[$stage],
                };
                // Each stage keeps its own colour on its icon and label, so the
                // icon matches what it says: Received blue, Washing violet,
                // Completed green, Collected teal. Stages not reached yet stay grey.
                $tone = [
                    'received' => ['icon' => 'text-accent-ink', 'bg' => 'bg-accent-soft', 'ring' => 'ring-accent', 'border' => 'border-accent', 'hover' => 'hover:bg-accent-soft'],
                    'wash' => ['icon' => 'text-violet-600 dark:text-violet-300', 'bg' => 'bg-violet-100 dark:bg-violet-950', 'ring' => 'ring-violet-500', 'border' => 'border-violet-500', 'hover' => 'hover:bg-violet-100 dark:hover:bg-violet-950'],
                    'completed' => ['icon' => 'text-success', 'bg' => 'bg-success-soft', 'ring' => 'ring-success', 'border' => 'border-success', 'hover' => 'hover:bg-success-soft'],
                    'collection' => ['icon' => 'text-teal-600 dark:text-teal-300', 'bg' => 'bg-teal-100 dark:bg-teal-950', 'ring' => 'ring-teal-500', 'border' => 'border-teal-500', 'hover' => 'hover:bg-teal-100 dark:hover:bg-teal-950'],
                ][$stage];
                $nextCircle = 'w-[68px] h-[68px] rounded-full bg-surface '.$tone['icon'].' flex items-center justify-center border-2 border-dashed '.$tone['border'].' '.$tone['hover'].' transition-colors cursor-pointer';
            @endphp
            <div class="flex items-start {{ $loop->last ? '' : 'flex-1' }}">
                <div class="flex flex-col items-center text-center w-36 flex-none">
                    <div class="relative" :class="joining === '{{ $stage }}' && 'stage-join-pop'">
                    <template x-if="joining === '{{ $stage }}'">
                        @php
                            // Colours the dots walk through around the ring, and the
                            // ring's gradient: blue → violet → pink → amber → green → teal.
                            $joinColours = ['#2563eb', '#7c3aed', '#db2777', '#f59e0b', '#16a34a', '#0d9488'];
                        @endphp
                        <span data-stage-join class="stage-join" aria-hidden="true">
                            @for ($dot = 0; $dot < 12; $dot++)
                                <i style="--a: {{ $dot * 30 }}deg; --d: {{ $dot * 70 }}ms; --c: {{ $joinColours[$dot % 6] }}"></i>
                            @endfor
                            <svg viewBox="0 0 96 96">
                                <defs>
                                    <linearGradient id="join-ring-{{ $stage }}" x1="0" y1="0" x2="1" y2="1">
                                        @foreach ($joinColours as $n => $colour)
                                            <stop offset="{{ round($n / (count($joinColours) - 1) * 100) }}%" stop-color="{{ $colour }}" />
                                        @endforeach
                                    </linearGradient>
                                </defs>
                                <circle cx="48" cy="48" r="41" stroke="url(#join-ring-{{ $stage }})" />
                            </svg>
                        </span>
                    </template>
                    @if ($canAdvance && $stage === 'wash')
                        <button type="button" title="{{ $stageLabels[$stage] }}" @click="$dispatch('open-panel', 'select-washing-machine')" class="{{ $nextCircle }}">
                            <x-nav-icon name="{{ $stageIcons[$stage] }}" class="!w-7 !h-7" />
                        </button>
                    @elseif ($canAdvance && $stage === 'collection')
                        <button type="button" title="Record Collection" @click="$dispatch('open-panel', 'record-collection')" class="{{ $nextCircle }}">
                            <x-nav-icon name="{{ $stageIcons[$stage] }}" class="!w-7 !h-7" />
                        </button>
                    @elseif ($canAdvance)
                        <form method="POST" action="{{ route('orders.advance', $order) }}" title="{{ $stageLabels[$stage] }}">
                            @csrf
                            <button type="submit" class="{{ $nextCircle }}">
                                <x-nav-icon name="{{ $stageIcons[$stage] }}" class="!w-7 !h-7" />
                            </button>
                        </form>
                    @else
                        <span
                            class="w-[68px] h-[68px] rounded-full flex items-center justify-center relative transition-all duration-500 ease-out motion-reduce:transition-none"
                            data-stage-icon="{{ $stage }}"
                            :class="({{ $i }} < currentIndex || ({{ $i }} === currentIndex && !isActive)) ? '{{ $tone['bg'] }} {{ $tone['icon'] }}' : (({{ $i }} === currentIndex && isActive) ? '{{ $tone['bg'] }} {{ $tone['icon'] }} ring-[3px] {{ $tone['ring'] }} animate-ring-pulse' : 'bg-surface-2 text-ink-faint')"
                        >
                            <x-nav-icon name="{{ $stageIcons[$stage] }}" class="!w-7 !h-7" />
                        </span>
                    @endif
                    </div>

                    <div
                        class="text-[13px] font-extrabold mt-2.5 transition-colors duration-500 ease-out motion-reduce:transition-none"
                        :class="({{ $i }} <= currentIndex || {{ $canAdvance ? 'true' : 'false' }}) ? '{{ $tone['icon'] }}' : 'text-ink-faint'"
                        x-text="labelFor({{ $i }}, '{{ $stage }}')"
                    >{{ $initialStageLabel }}</div>

                    <div class="text-[11px] text-ink-muted font-mono mt-1" x-show="timestamps['{{ $stage }}']" x-transition.opacity x-text="timestamps['{{ $stage }}']"></div>
                    @if (! empty($stageChangedBy[$stage]))
                        <div class="text-xs text-ink-muted mt-0.5">{{ $stage === 'collection' ? 'Collected from' : 'by' }} <span class="font-semibold text-ink">{{ $stageChangedBy[$stage] }}</span></div>
                    @endif
                    @if ($stage === 'wash' && isset($stageTimestamps['wash']) && $order->washingMachine)
                        <div class="text-xs font-semibold text-ink mt-0.5">{{ $order->washingMachine->name }}</div>
                    @endif
                    @if ($stage === 'collection' && $order->status === 'collection')
                        <div class="text-xs text-ink-muted mt-0.5">Collected by <span class="font-semibold text-ink">{{ $order->collectedByDisplayName() }}</span></div>
                    @endif
                    @if ($canAdvance)
                        <div class="text-xs font-bold text-accent-ink mt-0.5">Next step</div>
                    @endif
                    @unless ($stage === 'completed')
                        <div class="text-xs text-accent-ink font-semibold mt-0.5" x-show="{{ $i }} === currentIndex && isActive" x-transition.opacity>In progress</div>
                    @endunless
                </div>

                @unless ($loop->last)
                    <div class="flex-1 h-[3px] mt-[33px] rounded-full bg-line overflow-hidden">
                        <div
                            class="h-full bg-success transition-all duration-700 ease-in-out motion-reduce:transition-none"
                            :class="({{ $i }} < currentIndex || ({{ $i }} === currentIndex && !isActive)) ? 'w-full' : 'w-0'"
                        ></div>
                    </div>
                @endunless
            </div>
        @endforeach
    </div>
</div>

<div class="flex flex-col gap-5">
    {{-- Row: Work --}}
    <x-dashboard-row title="Work" subtitle="Machine, details, pickup and damage" icon="washer" tone="navy" />
    <div data-row-work class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 items-stretch">

        {{-- Handling --}}
        <section class="{{ $card }}" data-card-handling>
            <h3 class="{{ $cardTitle }}">
                Handling
                @if ($order->washingMachine)
                    <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full {{ $machineState === 'washing' ? 'bg-accent-soft text-accent-ink' : 'bg-success-soft text-success' }}">{{ $machineState === 'washing' ? 'Running' : 'Finished' }}</span>
                @else
                    <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-pill-bg text-pill-ink">Not started</span>
                @endif
            </h3>
            @if ($order->washingMachine)
                <div class="flex items-center gap-4 p-3 rounded-xl bg-surface-2">
                    <x-machine-illustration :status="$machineState" :name="$order->washingMachine->name" :size="64" :interactive="true" />
                    <div class="min-w-0">
                        <div class="font-extrabold text-ink">{{ $order->washingMachine->name }}</div>
                        <div class="text-xs text-ink-muted">
                            @if ($machineState === 'washing' && $washStartedAt)
                                Started {{ $washStartedAt->format('g:i A') }}
                            @elseif ($washDuration)
                                Wash finished {{ $washEndedAt->format('g:i A') }} · {{ $washDuration }} cycle
                            @elseif ($washStartedAt)
                                Started {{ $washStartedAt->format('g:i A') }}
                            @endif
                        </div>
                    </div>
                </div>
            @else
                <p class="p-3 rounded-xl bg-surface-2 text-sm text-ink-muted">The machine is picked when the wash starts.</p>
            @endif
            <dl class="space-y-2 text-sm">
                @if (! empty($stageChangedBy['wash']))
                    <div class="flex justify-between gap-3"><dt class="text-ink-muted">Washed by</dt><dd class="font-semibold text-ink">{{ $stageChangedBy['wash'] }}</dd></div>
                @endif
                <div class="flex justify-between gap-3"><dt class="text-ink-muted">Load</dt><dd class="font-mono font-semibold text-ink">{{ $loadCount }} {{ Str::plural('piece', $loadCount) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-muted">Duration</dt><dd class="font-mono font-semibold text-ink">{{ $washDuration ?? '—' }}</dd></div>
            </dl>
        </section>

        {{-- Order details --}}
        <section class="{{ $card }}" data-card-details>
            <h3 class="{{ $cardTitle }}">Order details</h3>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-ink-muted">Customer</dt><dd class="font-semibold"><a href="{{ route('customers.show', $order->customer) }}" class="text-accent-ink hover:underline">{{ $order->customer->full_name }}</a></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-muted">Source</dt><dd class="font-semibold text-ink">{{ $order->order_source === 'walk_in' ? 'Walk-in' : 'Subscription' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-muted">Created by</dt><dd class="font-semibold text-ink">{{ $order->creator?->name ?? '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-muted">Created</dt><dd class="font-mono text-[13px] text-ink">{{ $order->created_at->format('Y-m-d H:i') }}</dd></div>
                @if ($assignmentEnabled)
                    <div class="flex justify-between gap-3 items-center"><dt class="text-ink-muted">Assigned to</dt>
                        <dd>
                            @if ($order->assignedTo)
                                <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-accent-soft text-accent-ink">{{ $order->assignedTo->name }}</span>
                            @else
                                <span class="text-ink-faint">Unassigned</span>
                            @endif
                        </dd>
                    </div>
                @endif
                @if (! $order->isTerminal() && $estReady)
                    <div class="flex justify-between gap-3"><dt class="text-ink-muted">Est. ready</dt><dd class="font-mono text-[13px] text-ink">{{ $estReady->format('Y-m-d H:i') }}</dd></div>
                @endif
            </dl>

            @if ($order->notes && $order->notes !== 'None')
                <div class="flex items-start gap-2 bg-critical-soft text-critical rounded-xl p-3 text-sm font-semibold leading-relaxed">
                    <x-nav-icon name="alert" class="w-4 h-4 flex-none mt-0.5" />
                    <span>{{ $order->notes }}</span>
                </div>
            @else
                <p class="text-ink-faint text-xs">No notes for this order.</p>
            @endif

            @if ($order->status === 'cancelled' && $order->cancellation_reason)
                <div class="text-sm rounded-xl bg-surface-2 p-3">
                    <div class="text-ink-muted text-xs font-bold mb-0.5">Cancellation reason</div>
                    <div class="text-ink">{{ $order->cancellation_reason }}</div>
                </div>
            @endif

            @if ($order->receipt)
                <a href="{{ route('orders.receipt', $order) }}" target="_blank" class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-xl bg-surface-2 hover:bg-accent-soft transition-colors">
                    <span class="font-mono text-xs text-ink-muted">{{ $order->receipt->receipt_number }}</span>
                    <span class="inline-flex items-center gap-1.5 font-bold text-accent-ink text-sm"><x-nav-icon name="receipt" class="w-3.5 h-3.5" /> Print receipt</span>
                </a>
            @endif

            @can('orders.manage')
                @unless ($order->isTerminal())
                    <div class="mt-auto pt-1" x-data="{ cancelling: @js($errors->hasAny(['refund_method', 'cancellation_reason'])) }">
                        <button type="button" x-show="! cancelling" @click="cancelling = true" class="w-full h-10 rounded-lg border border-red-200 dark:border-critical bg-surface text-critical text-sm font-bold hover:bg-critical-soft">
                            Cancel order
                        </button>

                        @php $paidOnOrder = $order->amountPaid(); @endphp
                        <form x-show="cancelling" x-cloak method="POST" action="{{ route('orders.cancel', $order) }}" class="space-y-2.5 p-3 rounded-xl bg-red-50 border border-red-200 dark:bg-critical-soft dark:border-critical">
                            @csrf
                            <label for="cancellation_reason" class="block text-sm font-bold text-ink">Reason for cancelling</label>
                            <input id="cancellation_reason" type="text" name="cancellation_reason" value="{{ old('cancellation_reason') }}" placeholder="e.g. Customer changed their mind" class="w-full h-10 bg-surface border-line-strong rounded-lg text-sm" required>
                            @error('cancellation_reason') <p class="text-xs text-critical">{{ $message }}</p> @enderror

                            {{-- Money already paid must go back: cash or store credit. --}}
                            @if ($paidOnOrder > 0)
                                <p class="text-sm font-bold text-amber-800 dark:text-amber-200">GMD {{ number_format($paidOnOrder, 2) }} has been paid. How should it go back?</p>
                                <label class="flex items-center gap-2 text-sm text-ink cursor-pointer">
                                    <input type="radio" name="refund_method" value="cash" class="text-accent focus:ring-accent" @checked(old('refund_method') === 'cash') required>
                                    Refund in cash
                                </label>
                                <label class="flex items-center gap-2 text-sm text-ink cursor-pointer">
                                    <input type="radio" name="refund_method" value="store_credit" class="text-accent focus:ring-accent" @checked(old('refund_method') === 'store_credit')>
                                    Add to their store credit
                                </label>
                                @if ($order->payments->sum('credit_applied') > 0)
                                    <p class="text-[11px] text-ink-muted">Any part they paid with store credit always goes back as store credit.</p>
                                @endif
                                @error('refund_method') <p class="text-xs text-critical">{{ $message }}</p> @enderror
                            @endif

                            <div class="flex gap-2">
                                <button type="button" @click="cancelling = false" class="h-10 px-3 rounded-lg border border-line-strong bg-surface text-sm font-bold text-ink">Keep order</button>
                                <button type="submit" class="flex-1 h-10 rounded-lg bg-critical text-white text-sm font-bold hover:opacity-90">Confirm cancellation</button>
                            </div>
                        </form>
                    </div>
                @endunless
            @endcan
        </section>

        {{-- Collection + Damage, stacked --}}
        <div class="flex flex-col gap-4 md:col-span-2 xl:col-span-1">
            <section class="{{ $card }} flex-1" data-card-collection>
                <h3 class="{{ $cardTitle }}">Collection</h3>
                @if ($order->collected_by_type)
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-ink-muted">Collected by</dt><dd class="font-semibold text-ink text-right">{{ $order->collected_by_type === 'customer' ? $order->customer->full_name : $order->collected_by_name }}</dd></div>
                        @if ($order->collected_by_type === 'other' && $order->collected_by_phone)
                            <div class="flex justify-between gap-3"><dt class="text-ink-muted">Phone</dt><dd class="font-mono text-[13px] text-ink">{{ $order->collected_by_phone }}</dd></div>
                        @endif
                        @if (isset($stageTimestamps['collection']))
                            <div class="flex justify-between gap-3"><dt class="text-ink-muted">Collected</dt><dd class="font-mono text-[13px] text-ink">{{ $stageTimestamps['collection']->format('Y-m-d g:i A') }}</dd></div>
                        @endif
                    </dl>
                @else
                    <p class="text-sm text-ink-muted">
                        Not collected yet.
                        {{ $order->status === 'completed' ? 'Ready — waiting for the customer.' : ($order->status === 'cancelled' ? '' : 'It can be collected once it is ready.') }}
                    </p>
                @endif
            </section>

            <section class="{{ $card }} flex-1" data-card-damage>
                <h3 class="{{ $cardTitle }} justify-between">
                    Damage reports
                    @can('damage.report')
                        @if ($order->status !== 'cancelled')
                            <button type="button" @click="$dispatch('open-panel', 'report-damage')" title="Report damage" aria-label="Report damage" class="w-9 h-9 rounded-lg bg-critical-soft text-critical flex items-center justify-center hover:bg-critical hover:text-white transition-colors">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                            </button>
                        @endif
                    @endcan
                </h3>
                @forelse ($order->damageRecords as $damage)
                    <a href="{{ route('damage.show', $damage) }}" class="flex items-center gap-2.5 p-2 rounded-xl bg-red-50 dark:bg-critical-soft hover:shadow-sm transition-shadow">
                        <span class="w-9 h-9 rounded-lg bg-critical-soft text-critical flex items-center justify-center flex-none"><x-nav-icon name="alert" class="w-4 h-4" /></span>
                        <span class="flex-1 min-w-0">
                            <span class="block text-sm font-bold text-ink truncate">{{ $damage->damageType->name ?? '—' }}</span>
                            @if ($damage->item_description)
                                <span class="block text-xs text-ink-muted truncate">{{ $damage->itemLabel() }}</span>
                            @endif
                            @if ($damage->resolution)
                                <span class="block text-xs text-success truncate">Resolved: {{ ucfirst(str_replace('_', ' ', $damage->resolution->resolution_type)) }}</span>
                            @endif
                        </span>
                        <x-status-pill :status="$damage->status" />
                    </a>
                @empty
                    <p class="text-ink-faint text-sm">None reported.</p>
                @endforelse
            </section>
        </div>
    </div>

    {{-- Row: Items & money --}}
    <x-dashboard-row title="Items & money" subtitle="What was brought in and what was paid" icon="wallet" tone="{{ $combinedDue > 0 ? 'critical' : 'success' }}" />
    <div data-row-money class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-stretch">

        <section class="{{ $card }}" data-card-items>
            <h3 class="{{ $cardTitle }}">Line items</h3>
            @foreach ($order->packageLines as $line)
                <div class="border border-line rounded-xl p-3.5 space-y-2">
                    <div class="flex justify-between gap-3">
                        <span class="font-extrabold text-ink">{{ $line->package_name_snapshot }} × {{ $line->quantity }}</span>
                        @if ($order->order_source !== 'subscription')
                            <span class="font-mono font-bold text-ink tabular-nums">GMD {{ number_format((float) $line->package_price_snapshot * $line->quantity, 2) }}</span>
                        @endif
                    </div>
                    @if ($line->clothesLines->isNotEmpty())
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($line->clothesLines as $clothes)
                                <span class="inline-flex items-center font-mono text-xs px-2.5 py-1 rounded-full {{ $clothes->is_extra ? 'bg-accent-soft text-accent-ink' : 'bg-pill-bg text-pill-ink' }}">
                                    {{ $clothes->item_name_snapshot }} × {{ $clothes->quantity }}@if ($clothes->is_extra) · extra @endif
                                </span>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach

            <dl class="border-t border-line pt-3 space-y-2 text-sm mt-auto">
                @if ($cycle)
                    <div class="flex justify-between gap-3 text-ink-muted"><dt>Subscription plan{{ $order->collection?->subscription?->subscriptionPackage?->name ? ' ('.$order->collection->subscription->subscriptionPackage->name.')' : '' }}</dt><dd class="font-mono tabular-nums">GMD {{ number_format($cycle->monthly_price_snapshot, 2) }}</dd></div>
                @else
                    <div class="flex justify-between gap-3 text-ink-muted"><dt>Subtotal</dt><dd class="font-mono tabular-nums">GMD {{ number_format($order->subtotal, 2) }}</dd></div>
                @endif
                @if ($order->discount > 0)
                    <div class="flex justify-between gap-3 text-ink-muted"><dt>Discount ({{ $order->discount_reason }})</dt><dd class="font-mono tabular-nums text-critical">− GMD {{ number_format($order->discount, 2) }}</dd></div>
                @endif
                @if ($order->extra_charge > 0)
                    <div class="flex justify-between gap-3 text-ink-muted"><dt>Extra charge{{ $order->extra_charge_reason ? ' ('.$order->extra_charge_reason.')' : '' }}</dt><dd class="font-mono tabular-nums text-ink">+ GMD {{ number_format($order->extra_charge, 2) }}</dd></div>
                @endif
                @if ($order->cycle_overage_charge > 0)
                    <div class="flex justify-between gap-3 text-ink-muted"><dt>Cycle overage charge</dt><dd class="font-mono tabular-nums text-ink">+ GMD {{ number_format($order->cycle_overage_charge, 2) }}</dd></div>
                @endif
                <div class="flex justify-between items-baseline gap-3 pt-2.5 border-t border-line">
                    <dt class="font-extrabold text-ink">{{ $cycle ? 'Cycle total' : 'Total' }}</dt>
                    <dd class="font-mono tabular-nums text-accent-ink text-2xl font-bold">GMD {{ number_format($grandTotal, 2) }}</dd>
                </div>
            </dl>
        </section>

        <section class="{{ $card }}" data-card-payments>
            <h3 class="{{ $cardTitle }} justify-between flex-wrap">
                <span class="flex items-center gap-2">Payments <x-status-pill :status="$paymentStatus" /></span>
                @can('payments.manage')
                    @if ($payableDue > 0)
                        <button type="button" @click="$dispatch('open-panel', 'record-payment')" class="h-9 px-3 rounded-lg bg-critical-soft text-critical text-[13px] font-bold hover:bg-critical hover:text-white transition-colors">Record payment</button>
                    @endif
                @endcan
            </h3>

            @if ($order->order_source === 'subscription')
                <div class="flex items-center justify-between gap-2 p-3 rounded-xl bg-accent-soft text-sm">
                    <span class="inline-flex items-center gap-1.5 text-accent-ink font-bold"><x-nav-icon name="repeat" class="w-3.5 h-3.5" /> Subscription cycle</span>
                    @if ($cycle)
                        @if ($cycle->isPaid())
                            <span class="font-mono text-xs text-success font-bold">Cycle payment completed</span>
                        @else
                            <a href="{{ route('subscriptions.show', $order->collection->subscription) }}" class="font-mono text-xs text-critical font-bold hover:underline">Cycle balance due: GMD {{ number_format($cycle->balanceDue(), 2) }}</a>
                        @endif
                    @endif
                </div>
            @endif

            @forelse ($order->payments as $payment)
                <div class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl bg-surface-2 text-sm">
                    <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full {{ $methodTone[$payment->method] ?? 'bg-pill-bg text-pill-ink' }}">{{ $payment->methodLabel() }}</span>
                    <span class="flex-1 text-xs text-ink-muted">{{ $payment->created_at->format('M j, g:i A') }}</span>
                    <x-status-pill :status="$payment->status" />
                    <span class="font-mono tabular-nums font-bold text-ink min-w-[6.5rem] text-right">GMD {{ number_format($payment->amount, 2) }}</span>
                </div>
            @empty
                <p class="text-ink-faint text-sm">No payments recorded.</p>
            @endforelse

            <div class="grid grid-cols-2 gap-3 mt-auto pt-3 border-t border-line">
                <div>
                    <div class="text-xs font-bold text-ink-muted">Amount paid</div>
                    <div class="font-mono tabular-nums text-xl font-bold text-success">GMD {{ number_format($combinedPaid, 2) }}</div>
                </div>
                <div>
                    <div class="text-xs font-bold {{ $combinedDue > 0 ? 'text-critical' : 'text-success' }}">{{ $combinedDue > 0 ? 'Balance due' : 'Payment' }}</div>
                    <div class="font-mono tabular-nums text-xl font-bold {{ $combinedDue > 0 ? 'text-critical' : 'text-success' }}">{{ $combinedDue > 0 ? 'GMD '.number_format($combinedDue, 2) : 'Paid in full' }}</div>
                </div>
            </div>
        </section>
    </div>
</div>



    @can('payments.manage')
        @if ($payableDue > 0)
            <x-slide-panel name="record-payment" title="Record payment — {{ $order->order_number }}" :error-fields="['amount', 'credit_applied', 'method', 'method_note']" wide>
                @include('orders._pay-form', ['order' => $order, 'p' => 'record', 'isThis' => true])
            </x-slide-panel>
        @endif
    @endcan

    @can('orders.manage')
        @if ($nextIsWashing)
            <div
                x-data="{
                    open: @js($errors->has('washing_machine_id')),
                    machines: @js($washingMachines->map(fn ($m) => [
                        'id' => $m->id,
                        'name' => $m->name,
                        'busy' => $m->isBusy(),
                        'currentOrderNumber' => $m->currentOrder()?->order_number,
                    ])),
                    get allBusy() { return this.machines.length > 0 && this.machines.every(m => m.busy); },
                    async refresh() {
                        // Best-effort -- if this fails, the panel still shows
                        // the last-known state and submit is still guarded
                        // server-side, so a network hiccup here never blocks
                        // the flow, only the freshness of what's displayed.
                        try {
                            const res = await fetch(@js(route('washingMachines.status')), { headers: { 'Accept': 'application/json' } });
                            if (res.ok) this.machines = await res.json();
                        } catch (e) {}
                    },
                    init() {
                        window.Echo.private('orders').listen('.order.status-changed', (e) => {
                            const machine = this.machines.find(m => m.id === e.washingMachineId);
                            if (! machine) return;
                            machine.busy = e.toStatus === 'wash';
                            machine.currentOrderNumber = machine.busy ? e.orderNumber : null;
                        });
                    }
                }"
                x-on:open-panel.window="$event.detail === 'select-washing-machine' && ((open = true), refresh())"
                x-on:close-panel.window="$event.detail === 'select-washing-machine' && (open = false)"
                x-on:keydown.escape.window="open = false"
            >
                <div
                    x-show="open" x-cloak
                    class="fixed inset-0 bg-ink/40 backdrop-blur-sm z-40 flex items-center justify-center p-4"
                    x-transition.opacity
                    @click.self="open = false"
                >
                    <div
                        data-start-wash
                        class="bg-surface border border-line rounded-2xl shadow-xl w-full max-w-lg p-6"
                        x-transition:enter="transition ease-out duration-200"
                        x-transition:enter-start="opacity-0 scale-95"
                        x-transition:enter-end="opacity-100 scale-100"
                    >
                        <div class="flex items-start justify-between gap-3 mb-4">
                            <div>
                                <h3 class="text-xl font-extrabold text-ink">Start wash</h3>
                                <p class="text-sm text-ink-muted mt-0.5">Select washing machine for <span class="font-mono">{{ $order->order_number }}</span> · {{ $loadCount }} {{ Str::plural('piece', $loadCount) }}</p>
                            </div>
                            <button type="button" @click="open = false" class="w-10 h-10 rounded-lg bg-surface-2 text-ink-muted hover:text-ink flex items-center justify-center flex-none" aria-label="Close">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                            </button>
                        </div>

                        @if ($washingMachines->isEmpty())
                            <p class="text-sm text-ink-muted">
                                No active washing machines yet.
                                @can('catalog.manage')
                                    <a href="{{ route('catalog.machines') }}" class="text-accent-ink hover:underline">Add one in Catalog &rarr; Machines</a>.
                                @endcan
                            </p>
                            <div class="flex justify-end mt-4">
                                <button type="button" @click="open = false" class="text-sm text-ink-muted hover:text-ink">Close</button>
                            </div>
                        @else
                            <template x-if="allBusy">
                                <div>
                                    <p class="text-sm text-ink-muted">All washing machines are currently busy. Wait for one to finish before starting another.</p>
                                    <div class="flex justify-end mt-4">
                                        <button type="button" @click="open = false" class="text-sm text-ink-muted hover:text-ink">Close</button>
                                    </div>
                                </div>
                            </template>
                            <template x-if="! allBusy">
                                <form method="POST" action="{{ route('orders.advance', $order) }}" class="space-y-4">
                                    @csrf
                                    <p class="text-sm text-ink-muted">Machines update live — a busy one can't be picked.</p>

                                    <div class="space-y-2.5">
                                        <template x-for="machine in machines" :key="machine.id">
                                            <label
                                                class="flex items-center gap-3.5 border rounded-2xl px-3.5 py-3 text-sm transition-colors"
                                                :class="machine.busy ? 'opacity-60 cursor-not-allowed border-line bg-surface-2' : 'cursor-pointer border-line-strong bg-surface has-[:checked]:border-2 has-[:checked]:border-accent has-[:checked]:bg-accent-soft'"
                                            >
                                                <input type="radio" name="washing_machine_id" :value="machine.id" class="sr-only peer" :disabled="machine.busy" required>
                                                <span class="w-12 h-12 rounded-xl bg-surface border-2 flex items-center justify-center flex-none" :class="machine.busy ? 'border-line-strong' : 'border-accent'">
                                                    <span class="w-6 h-6 rounded-full border-[3px]" :class="machine.busy ? 'border-violet-600 bg-violet-100' : 'border-ink-faint bg-surface-2'"></span>
                                                </span>
                                                <span class="flex-1 min-w-0">
                                                    <span class="block font-extrabold text-ink text-[15px]" x-text="machine.name"></span>
                                                    <span class="block text-xs text-ink-muted" x-text="machine.busy ? 'Washing ' + machine.currentOrderNumber : 'Free'"></span>
                                                </span>
                                                <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full" :class="machine.busy ? 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200' : 'bg-success-soft text-success'" x-text="machine.busy ? 'In use' : 'Free'"></span>
                                            </label>
                                        </template>
                                    </div>
                                    <x-input-error :messages="$errors->get('washing_machine_id')" class="mt-1.5" />

                                    <div class="flex items-center gap-2.5 pt-1">
                                        <button type="button" @click="open = false" class="h-11 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
                                        <button type="submit" class="flex-1 h-11 rounded-lg bg-accent text-white text-sm font-bold hover:opacity-90">Start wash</button>
                                    </div>
                                </form>
                            </template>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    @endcan

    @can('orders.manage')
        @if ($nextIsCollection)
            <x-slide-panel name="record-collection" title="Record collection — {{ $order->order_number }}" :error-fields="['collected_by_type', 'collected_by_name', 'collected_by_phone', 'payment_timing', 'amount', 'credit_applied', 'method', 'method_note']" wide>
                <div x-data="{ collectedByType: @js(old('collected_by_type', 'customer')) }">
                    <form method="POST" action="{{ route('orders.advance', $order) }}" class="space-y-4">
                        @csrf

                        <div class="flex items-center gap-2.5 font-mono text-[11px] font-bold uppercase tracking-wider text-ink-muted">Who is collecting <span class="flex-1 h-px bg-line"></span></div>
                        <div data-collected-by>
                            <div class="grid grid-cols-2 gap-2.5" role="radiogroup" aria-label="Collected by">
                                <label class="block rounded-xl border border-line-strong bg-surface px-3.5 py-3 cursor-pointer transition-colors has-[:checked]:border-2 has-[:checked]:border-accent has-[:checked]:bg-accent-soft has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
                                    <input type="radio" name="collected_by_type" value="customer" x-model="collectedByType" class="sr-only">
                                    <span class="block text-[15px] font-extrabold text-ink">The customer</span>
                                    <span class="block text-xs text-ink-muted truncate">{{ $order->customer->full_name }}</span>
                                </label>
                                <label class="block rounded-xl border border-line-strong bg-surface px-3.5 py-3 cursor-pointer transition-colors has-[:checked]:border-2 has-[:checked]:border-accent has-[:checked]:bg-accent-soft has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
                                    <input type="radio" name="collected_by_type" value="other" x-model="collectedByType" class="sr-only">
                                    <span class="block text-[15px] font-extrabold text-ink">Someone else</span>
                                    <span class="block text-xs text-ink-muted">Family, driver, friend…</span>
                                </label>
                            </div>
                            <x-input-error :messages="$errors->get('collected_by_type')" class="mt-1.5" />
                        </div>

                        <div x-show="collectedByType === 'other'" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <x-input-label for="collected_by_name" value="Name" />
                                <x-text-input id="collected_by_name" name="collected_by_name" type="text" class="block w-full" value="{{ old('collected_by_name') }}" x-bind:required="collectedByType === 'other'" />
                                <x-input-error :messages="$errors->get('collected_by_name')" class="mt-1.5" />
                            </div>
                            <div>
                                <x-input-label for="collected_by_phone" value="Phone number" />
                                <x-text-input id="collected_by_phone" name="collected_by_phone" type="text" class="block w-full" value="{{ old('collected_by_phone') }}" placeholder="835190199" x-bind:required="collectedByType === 'other'" />
                                <x-input-error :messages="$errors->get('collected_by_phone')" class="mt-1.5" />
                            </div>
                        </div>


                        {{--
                            Payment at collection: Pay now / Pay later.
                            - Something owed and payment REQUIRED ($collectionPayableDue > 0:
                              a walk-in balance, an order's own extra charge, or the last
                              visit of a cycle) -> Pay now selected, Pay later greyed out.
                            - Something owed but optional (a non-final subscription visit
                              with the cycle fee open) -> both; Pay later hides the fields.
                            - Nothing owed -> "Paid in full", no choice.
                            The fields sit in a <fieldset> that's disabled for Pay later,
                            so nothing half-typed is sent. OrderController::advanceToCollection()
                            enforces the same rules server-side.
                        --}}
                        @php
                            // Everything that CAN be paid here (order + cycle); what MUST
                            // be paid is $collectionPayableDue (order, plus the cycle on the last visit).
                            $collectDue = round($collectionOrderDue + $collectionCycleDue, 2);
                            $mustPayAtCollection = $collectionPayableDue > 0;
                            $mustPayReason = match (true) {
                                $isFinalSubscriptionCollection => 'Last collection of this cycle, so everything still owed must be paid in full.',
                                $isSubscription => 'This order has its own extra charge, so it must be paid in full to collect.',
                                default => 'Must be paid in full to collect.',
                            };
                            $initialTiming = $mustPayAtCollection ? 'now' : old('payment_timing', 'now');
                        @endphp

                        <div class="flex items-center gap-2.5 font-mono text-[11px] font-bold uppercase tracking-wider text-ink-muted pt-1">Payment <span class="flex-1 h-px bg-line"></span></div>
                        <div class="space-y-4" x-data="{ timing: @js($initialTiming) }">
                            @if ($collectDue > 0)
                                {{-- What's owed, broken down when both the order and the cycle owe something. --}}
                                <div class="rounded-xl px-3.5 py-3 text-sm space-y-1 {{ $mustPayAtCollection ? 'bg-red-50 border border-red-200 dark:bg-critical-soft dark:border-critical' : 'border border-line bg-surface-2' }}">
                                    @if ($collectionOrderDue > 0)
                                        <div class="flex justify-between gap-3">
                                            <span class="text-ink-muted">{{ $isSubscription ? 'Order extra charge' : 'Order balance' }}</span>
                                            <span class="font-mono tabular-nums text-ink">GMD {{ number_format($collectionOrderDue, 2) }}</span>
                                        </div>
                                    @endif
                                    @if ($collectionCycleDue > 0)
                                        <div class="flex justify-between gap-3">
                                            <span class="text-ink-muted">Subscription cycle balance{{ $isFinalSubscriptionCollection ? '' : ' (optional now)' }}</span>
                                            <span class="font-mono tabular-nums text-ink">GMD {{ number_format($collectionCycleDue, 2) }}</span>
                                        </div>
                                    @endif
                                    <div class="flex justify-between gap-3 border-t border-line pt-1.5 font-semibold">
                                        <span class="text-ink">{{ $mustPayAtCollection ? 'Due to collect' : 'Owed' }}</span>
                                        <span class="font-mono tabular-nums text-critical">GMD {{ number_format($mustPayAtCollection ? $collectionPayableDue : $collectDue, 2) }}</span>
                                    </div>
                                    @if ($mustPayAtCollection && $collectDue > $collectionPayableDue)
                                        <p class="text-xs text-ink-faint">Up to GMD {{ number_format($collectDue, 2) }} can be paid now, including the rest of the cycle.</p>
                                    @endif
                                    @if ($collectionOrderDue > 0 && $collectionCycleDue > 0)
                                        <p class="text-xs text-ink-faint">One payment is split automatically: the order first, then the cycle.</p>
                                    @endif
                                </div>

                                <div>
                                    <x-input-label value="Payment" />
                                    {{-- Option cards: real radios (visually hidden, still keyboard-focusable). --}}
                                    <div class="grid grid-cols-2 gap-3 mt-1.5" role="radiogroup">
                                        <label class="group relative flex items-center gap-3 rounded-xl border border-line-strong bg-surface p-3 cursor-pointer shadow-sm transition hover:border-accent has-[:checked]:border-accent has-[:checked]:bg-accent-soft has-[:checked]:ring-1 has-[:checked]:ring-accent has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
                                            <input type="radio" name="payment_timing" value="now" x-model="timing" class="sr-only">
                                            {{-- Green for paying now; solid once picked. --}}
                                            <span class="flex-none w-9 h-9 rounded-lg bg-emerald-500/15 text-emerald-600 flex items-center justify-center transition-colors group-has-[:checked]:bg-emerald-500 group-has-[:checked]:text-white" aria-hidden="true">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z" /></svg>
                                            </span>
                                            <span class="min-w-0 pr-5">
                                                <span class="block text-sm font-semibold text-ink group-has-[:checked]:text-accent-ink">Pay now</span>
                                            </span>
                                            <span class="absolute top-2.5 right-2.5 w-4 h-4 rounded-full border-2 border-line-strong flex items-center justify-center transition-colors group-has-[:checked]:border-accent group-has-[:checked]:bg-accent" aria-hidden="true">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-2.5 h-2.5 text-white opacity-0 group-has-[:checked]:opacity-100" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="4"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                            </span>
                                        </label>

                                        @if ($mustPayAtCollection)
                                            {{-- Locked: payment is required for this collection. --}}
                                            <label class="relative flex items-center gap-3 rounded-xl border border-dashed border-line-strong bg-surface-2 p-3 cursor-not-allowed" title="{{ $mustPayReason }}">
                                                <input type="radio" name="payment_timing" value="later" class="sr-only" disabled>
                                                <span class="flex-none w-9 h-9 rounded-lg bg-surface text-ink-faint flex items-center justify-center" aria-hidden="true">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" /></svg>
                                                </span>
                                                <span class="min-w-0">
                                                    <span class="block text-sm font-semibold text-ink-faint">Pay later</span>
                                                </span>
                                            </label>
                                        @else
                                            <label class="group relative flex items-center gap-3 rounded-xl border border-line-strong bg-surface p-3 cursor-pointer shadow-sm transition hover:border-accent has-[:checked]:border-accent has-[:checked]:bg-accent-soft has-[:checked]:ring-1 has-[:checked]:ring-accent has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
                                                <input type="radio" name="payment_timing" value="later" x-model="timing" class="sr-only">
                                                {{-- Amber for deferring; solid once picked. --}}
                                                <span class="flex-none w-9 h-9 rounded-lg bg-amber-500/15 text-amber-600 flex items-center justify-center transition-colors group-has-[:checked]:bg-amber-500 group-has-[:checked]:text-white" aria-hidden="true">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                                                </span>
                                                <span class="min-w-0 pr-5">
                                                    <span class="block text-sm font-semibold text-ink group-has-[:checked]:text-accent-ink">Pay later</span>
                                                </span>
                                                <span class="absolute top-2.5 right-2.5 w-4 h-4 rounded-full border-2 border-line-strong flex items-center justify-center transition-colors group-has-[:checked]:border-accent group-has-[:checked]:bg-accent" aria-hidden="true">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-2.5 h-2.5 text-white opacity-0 group-has-[:checked]:opacity-100" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="4"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                                </span>
                                            </label>
                                        @endif
                                    </div>
                                    @if ($mustPayAtCollection)
                                        <p class="flex items-center gap-1.5 text-xs text-ink-muted mt-2">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 flex-none text-ink-faint" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" /></svg>
                                            {{ $mustPayReason }}
                                        </p>
                                    @endif
                                    <x-input-error :messages="$errors->get('payment_timing')" class="mt-1.5" />
                                </div>

                                <fieldset x-show="timing === 'now'" :disabled="timing !== 'now'" class="space-y-4">
                                    @include('orders._payment-fields', [
                                        'prefix' => 'collect',
                                        'amountRequired' => true,
                                        'dueOverride' => $collectDue,
                                    ])
                                </fieldset>

                                <p x-show="timing === 'later'" x-cloak class="rounded-lg bg-surface-2 px-3 py-2.5 text-sm text-ink-muted">
                                    No payment is recorded now. The cycle balance stays open and must be paid in full by the last collection.
                                </p>
                            @else
                                <p class="rounded-xl bg-success-soft px-3.5 py-3 text-sm text-success font-bold">
                                    Paid in full — nothing to collect.
                                </p>
                            @endif
                        </div>

                        <div class="flex items-center gap-2.5 pt-1">
                            <button type="button" @click="open = false" class="h-11 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
                            <button type="submit" data-confirm-collection class="flex-1 h-11 rounded-lg bg-accent text-white text-sm font-bold hover:opacity-90">Confirm collection</button>
                        </div>
                    </form>
                </div>
            </x-slide-panel>
        @endif
    @endcan

    @can('damage.report')
        @if ($order->status !== 'cancelled')
            <x-slide-panel name="report-damage" title="Report damage" :error-fields="['damage_type_id', 'item_description', 'quantity', 'description', 'photo']" wide>
                <form method="POST" action="{{ route('damage.store', $order) }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf

                    <fieldset>
                        <legend class="block text-sm font-bold text-ink mb-2">What kind of damage?</legend>
                        <div data-damage-types class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            @foreach ($damageTypes as $type)
                                <label class="flex items-center min-h-12 px-3 py-2 rounded-xl border-2 border-line bg-surface text-sm font-bold text-ink cursor-pointer has-[:checked]:border-critical has-[:checked]:bg-critical-soft has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
                                    <input type="radio" name="damage_type_id" value="{{ $type->id }}" class="sr-only" required @checked(old('damage_type_id') == $type->id)>
                                    {{ $type->name }}
                                </label>
                            @endforeach
                        </div>
                        <x-input-error :messages="$errors->get('damage_type_id')" class="mt-1.5" />
                    </fieldset>

                    @include('damage._item-fields', ['order' => $order, 'p' => 'rd'])

                    <div>
                        <x-input-label for="rd_description" value="What happened (optional)" />
                        <textarea id="rd_description" name="description" rows="4" placeholder="Describe the damage and when it was noticed" class="block w-full bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-lg shadow-sm text-sm">{{ old('description') }}</textarea>
                        <x-input-error :messages="$errors->get('description')" class="mt-1.5" />
                    </div>

                    <div x-data="{ file: '' }">
                        <span class="block text-sm font-medium text-ink mb-1">Photo (optional)</span>
                        <label for="rd_photo" class="flex flex-col items-center justify-center gap-1.5 h-32 rounded-xl border-[1.5px] border-dashed border-line-strong bg-surface-2 text-ink-muted text-sm cursor-pointer hover:border-accent has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
                            <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h3l2-3h6l2 3h3v13H4z"/><circle cx="12" cy="13" r="4"/></svg>
                            <span x-show="! file"><strong class="text-accent-ink">Take or choose a photo</strong> · JPG or PNG</span>
                            <span x-show="file" x-cloak class="font-semibold text-ink" x-text="file"></span>
                            <input id="rd_photo" name="photo" type="file" accept="image/*" class="sr-only" @change="file = $event.target.files[0]?.name || ''">
                        </label>
                        <x-input-error :messages="$errors->get('photo')" class="mt-1.5" />
                    </div>

                    <p class="rounded-xl bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200 px-3 py-2.5 text-sm">
                        Reported at stage <strong>{{ $statusNames[$order->status] ?? ucfirst($order->status) }}</strong>. The report starts as <strong>Pending review</strong>; a manager decides the outcome on the Damage page.
                    </p>

                    <div class="flex items-center gap-2.5 pt-1">
                        <button type="button" @click="open = false" class="h-11 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
                        <button type="submit" class="flex-1 h-11 rounded-lg bg-critical text-white text-sm font-bold hover:opacity-90">Submit report</button>
                    </div>
                </form>
            </x-slide-panel>
        @endif
    @endcan
</x-app-layout>
