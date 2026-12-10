<?php

use App\Models\Order;
use App\Models\Setting;
use App\Models\SubscriptionCycle;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    /** Order statuses as the list names them, in the order an order moves. */
    public const STATUSES = [
        'received' => 'Received',
        'wash' => 'In wash',
        'completed' => 'Ready',
        'collection' => 'Collected',
        'cancelled' => 'Cancelled',
    ];

    #[Url(as: 'q')]
    public string $search = '';

    /** A status from STATUSES, or 'unpaid' for orders that still owe money. */
    #[Url(as: 'status')]
    public ?string $status = null;

    #[Url(as: 'sort')]
    public string $sort = 'queue';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function updatingSort(): void
    {
        $this->resetPage();
    }

    /** Clicking the tile that is already on shows everything again. */
    public function pickTile(?string $status): void
    {
        $valid = $status === null || $status === 'unpaid' || array_key_exists($status, self::STATUSES);
        $this->status = ($valid && $this->status !== $status) ? $status : null;
        $this->resetPage();
    }

    #[Computed]
    public function assignmentEnabled(): bool
    {
        return Setting::get('order.assignment_enabled', 'false') === 'true';
    }

    /**
     * Same boundary as OrderController::ensureOrderAccessible() -- everyone
     * without orders.assign sees only their own assigned orders once
     * assignment is on, full stop. Deliberately not orders.manage: that's
     * needed just to process an order and plenty of legitimate floor staff
     * have it without needing to see everyone else's queue too.
     */
    #[Computed]
    public function scopedToSelf(): bool
    {
        return $this->assignmentEnabled && ! auth()->user()->can('orders.assign');
    }

    /**
     * orders.view, not orders.manage -- the assignable pool has to include
     * view-only staff, since they're exactly who the "only see what's
     * assigned to me" scoping above is for.
     */
    #[Computed]
    public function assignableStaff()
    {
        return $this->assignmentEnabled
            ? User::where('is_active', true)->permission('orders.view')->orderBy('name')->get()
            : collect();
    }

    /** Every order this user may see -- the base for the list and the tiles. */
    private function visibleOrders(): Builder
    {
        return Order::query()->when($this->scopedToSelf, fn ($q) => $q->where('assigned_to', auth()->id()));
    }

    /**
     * Counts for the status tiles, plus how much the unpaid orders owe.
     * The money sums each subscription cycle once, however many of its
     * visits are unpaid, so it never double-counts a shared monthly fee.
     */
    #[Computed]
    public function tiles(): array
    {
        $byStatus = $this->visibleOrders()
            ->selectRaw('status, COUNT(*) AS n')
            ->groupBy('status')
            ->pluck('n', 'status');

        $owingQuery = $this->visibleOrders()->owing();

        $ownDue = (float) (clone $owingQuery)
            ->where('status', '!=', 'cancelled')
            ->selectRaw('SUM(GREATEST(0, orders.total_amount - COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.order_id = orders.id AND p.status != ?), 0))) AS due', ['refunded'])
            ->value('due');

        $cycleIds = DB::table('collections')
            ->whereIn('id', (clone $owingQuery)->whereNotNull('collection_id')->select('collection_id'))
            ->whereNotNull('subscription_cycle_id')
            ->distinct()
            ->pluck('subscription_cycle_id');

        $cycleDue = SubscriptionCycle::whereIn('id', $cycleIds)->get()->sum(fn ($cycle) => $cycle->balanceDue());

        return [
            'all' => (int) $byStatus->sum(),
            'status' => collect(self::STATUSES)->mapWithKeys(fn ($label, $key) => [$key => (int) ($byStatus[$key] ?? 0)])->all(),
            'unpaid' => (clone $owingQuery)->count(),
            'unpaidTotal' => round($ownDue + $cycleDue, 2),
        ];
    }

    #[Computed]
    public function orders()
    {
        return $this->visibleOrders()
            ->with(['customer', 'payments', 'packageLines.laundryPackage', 'packageLines.clothesLines', 'receipt', 'assignedTo', 'collection.subscriptionCycle'])
            ->when($this->status === 'unpaid', fn ($q) => $q->owing())
            ->when($this->status && $this->status !== 'unpaid', fn ($q) => $q->where('status', $this->status))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%'.$this->search.'%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('order_number', 'like', $term)
                        ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', $term));
                });
            })
            ->when($this->sort === 'newest', fn ($q) => $q->latest()->latest('id'))
            ->when($this->sort === 'due', function ($q) {
                [$sql, $bindings] = Order::combinedDueSql();
                $q->orderByRaw("$sql DESC", $bindings)->latest();
            })
            ->when(! in_array($this->sort, ['newest', 'due'], true), function ($q) {
                // Work queue: status tier first, Express only as the
                // tiebreaker within a tier -- otherwise a Collected Express
                // order (nothing left to do) would outrank a Received order
                // (needs to be started). received (0) needs someone to start
                // it; completed/collection/cancelled (2) have nothing left
                // for floor staff to act on; everything else (1) is being
                // worked.
                $q->orderByRaw("CASE
                    WHEN orders.status = 'received' THEN 0
                    WHEN orders.status IN ('completed', 'collection', 'cancelled') THEN 2
                    ELSE 1
                END")
                    ->orderByDesc(DB::raw("EXISTS (
                        SELECT 1 FROM order_package_lines opl
                        INNER JOIN laundry_packages lp ON lp.id = opl.laundry_package_id
                        WHERE opl.order_id = orders.id AND lp.priority = 'high' AND orders.order_source != 'subscription'
                    )"))
                    ->latest();
            })
            ->paginate(15);
    }
};
?>

@php
    // Pill colours per order status. The live listener below repaints a pill
    // with these same classes when another screen moves the order on.
    $statusTones = [
        'received' => 'bg-accent-soft text-accent-ink',
        'wash' => 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200',
        'completed' => 'bg-success-soft text-success',
        'collection' => 'bg-pill-bg text-pill-ink',
        'cancelled' => 'bg-surface-2 text-ink-faint',
    ];
    $statusDots = [
        'received' => 'bg-accent', 'wash' => 'bg-violet-600', 'completed' => 'bg-success',
        'collection' => 'bg-ink-faint', 'cancelled' => 'bg-line-strong',
    ];
    $payTones = [
        'paid' => ['Paid', 'bg-success-soft text-success'],
        'partial' => ['Partly paid', 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200'],
        'unpaid' => ['Unpaid', 'bg-critical-soft text-critical'],
    ];
    $avatarTones = ['bg-accent', 'bg-success', 'bg-amber-600', 'bg-[#0b1e3f]', 'bg-violet-600'];
    $tiles = $this->tiles;
    $tileDefs = [
        [null, 'All orders', $tiles['all'], '15 per page', 'bg-accent'],
        ['received', 'Received', $tiles['status']['received'], 'waiting to start', 'bg-accent'],
        ['wash', 'In wash', $tiles['status']['wash'], 'being worked on', 'bg-violet-600'],
        ['completed', 'Ready', $tiles['status']['completed'], 'waiting for pickup', 'bg-success'],
        ['collection', 'Collected', $tiles['status']['collection'], 'handed back', 'bg-ink-faint'],
        ['cancelled', 'Cancelled', $tiles['status']['cancelled'], 'no work left', 'bg-line-strong'],
    ];
    $sortOptions = ['queue' => 'Work queue', 'newest' => 'Newest first', 'due' => 'Most due'];
@endphp

<div
    x-data="{
        tones: {{ Js::from($statusTones) }},
        dots: {{ Js::from($statusDots) }},
        labels: {{ Js::from($this::STATUSES) }},
        init() {
            window.Echo.private('orders').listen('.order.status-changed', (e) => {
                document.querySelectorAll('[data-order-status=\'' + e.orderId + '\']').forEach((el) => {
                    el.className = 'inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full whitespace-nowrap ' + (this.tones[e.toStatus] || this.tones.collection);
                    el.innerHTML = '<span class=\'w-1.5 h-1.5 rounded-full ' + (this.dots[e.toStatus] || '') + '\'></span>';
                    el.append(this.labels[e.toStatus] || e.toStatus);
                });
            });
        }
    }"
    class="space-y-4"
>
    {{-- Status tiles: click one to filter the list; they follow the order's journey. --}}
    <div data-order-tiles class="grid grid-cols-2 sm:grid-cols-4 xl:grid-cols-7 gap-2.5">
        @foreach ($tileDefs as [$key, $label, $value, $sub, $bar])
            @php $on = $this->status === $key; @endphp
            <button type="button" wire:click="pickTile({{ Js::from($key) }})" data-tile="{{ $key ?? 'all' }}" @if ($on) aria-pressed="true" @endif
                class="text-left rounded-2xl px-3.5 py-3 bg-surface transition-shadow {{ $on ? 'border-2 border-accent shadow-md' : 'border border-line hover:shadow-sm' }}">
                <span class="block w-7 h-1.5 rounded-full mb-2 {{ $bar }}"></span>
                <span class="block text-xs font-bold text-ink-muted">{{ $label }}</span>
                <span class="block text-2xl font-extrabold text-ink leading-tight">{{ number_format($value) }}</span>
                <span class="block text-xs text-ink-muted">{{ $sub }}</span>
            </button>
        @endforeach
        @php $on = $this->status === 'unpaid'; @endphp
        <button type="button" wire:click="pickTile('unpaid')" data-tile="unpaid" @if ($on) aria-pressed="true" @endif
            class="text-left rounded-2xl px-3.5 py-3 bg-red-50 dark:bg-red-950/40 transition-shadow {{ $on ? 'border-2 border-critical shadow-md' : 'border border-red-200 dark:border-red-900 hover:shadow-sm' }}">
            <span class="block w-7 h-1.5 rounded-full mb-2 bg-critical"></span>
            <span class="block text-xs font-bold text-critical">Unpaid</span>
            <span class="block text-2xl font-extrabold text-critical leading-tight">{{ number_format($tiles['unpaid']) }}</span>
            <span class="block text-xs text-ink-muted font-mono" data-unpaid-total>GMD {{ number_format($tiles['unpaidTotal'], 2) }} due</span>
        </button>
    </div>

    @if ($this->status)
        <p data-status-filter class="text-sm text-ink-muted -mt-1">
            Showing <strong class="text-ink">{{ $this->status === 'unpaid' ? 'Unpaid' : $this::STATUSES[$this->status] ?? $this->status }}</strong> only ·
            <button type="button" wire:click="pickTile(null)" class="font-bold text-accent hover:underline">Show all</button>
        </p>
    @endif

    <section aria-label="Order list" class="bg-surface border border-line rounded-2xl overflow-hidden">
        <div class="flex flex-wrap items-center gap-2.5 px-4 py-3.5 border-b border-line">
            <label class="relative flex-[1_1_28rem] min-w-0">
                <span class="sr-only">Search orders</span>
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-ink-faint" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search order number or customer…" data-order-search
                    class="w-full h-10 pl-9 pr-3 bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-lg text-sm">
            </label>
            <span class="flex-1 hidden lg:block"></span>
            <label class="flex items-center gap-1.5 text-sm text-ink-muted">Sort
                <select wire:model.live="sort" data-order-sort class="h-10 bg-surface border-line-strong text-ink rounded-lg text-sm font-semibold focus:border-accent focus:ring-accent">
                    @foreach ($sortOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            @can('terminal.use')
                <a href="{{ route('orders.create') }}" class="inline-flex items-center justify-center h-10 px-4 bg-accent rounded-lg font-bold text-sm text-white hover:opacity-90 whitespace-nowrap">+ New order</a>
            @endcan
        </div>

        <div wire:loading.class="opacity-60" wire:target="search, status, sort, pickTile" class="transition-opacity">
            {{-- Desktop table --}}
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-sm min-w-[60rem]">
                    <thead class="bg-surface-2">
                        <tr>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Order</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Customer</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Status</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Payment</th>
                            <th class="text-right font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Total</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Created</th>
                            @if ($this->assignmentEnabled)
                                <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Assigned</th>
                            @endif
                            <th class="text-right font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->orders as $order)
                            @php
                                // Computed once per row -- both are live
                                // aggregate queries, not free attribute reads.
                                $paymentStatus = $order->combinedPaymentStatus();
                                $due = $order->combinedBalanceDue();
                                $owing = $paymentStatus !== 'paid' && $due > 0;
                                $isCycleOrder = $order->order_source === 'subscription';
                                $express = $order->priority() === 'high';
                                $itemCount = $order->packageLines->sum(fn ($line) => $line->clothesLines->sum('quantity'));
                                $packages = $order->packageLines->pluck('package_name_snapshot')->filter()->unique()->join(', ');
                                $summary = trim(($itemCount ? $itemCount.' '.str('item')->plural($itemCount) : '').($isCycleOrder ? ' · Subscription pickup' : ($packages ? ' · '.$packages : '')), ' ·');
                                $initials = collect(explode(' ', $order->customer->full_name))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
                                [$payLabel, $payTone] = $payTones[$paymentStatus] ?? $payTones['unpaid'];
                            @endphp
                            <tr wire:key="order-row-{{ $order->id }}" data-row="{{ $order->id }}"
                                class="border-t border-line {{ $order->status === 'cancelled' ? 'opacity-60' : ($owing ? 'bg-red-50 dark:bg-red-950/30' : 'hover:bg-surface-2') }}">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-1.5">
                                        <a href="{{ route('orders.show', $order) }}" class="font-mono text-[13px] font-bold text-ink hover:text-accent-ink">{{ $order->order_number }}</a>
                                        @if ($express)
                                            <span data-express class="inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200">
                                                <svg class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13 2L4 14h7l-1 8 9-12h-7z"/></svg>Express
                                            </span>
                                        @endif
                                    </div>
                                    @if ($summary !== '')
                                        <div class="text-xs text-ink-muted mt-0.5">{{ $summary }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <a href="{{ route('customers.show', $order->customer) }}" class="flex items-center gap-2.5 text-ink hover:text-accent-ink">
                                        <span class="w-8 h-8 shrink-0 rounded-full text-white text-xs font-extrabold flex items-center justify-center {{ $avatarTones[$order->customer_id % count($avatarTones)] }}">{{ $initials }}</span>
                                        <span class="min-w-0">
                                            <span class="block font-bold truncate">{{ $order->customer->full_name }}</span>
                                            @if ($order->customer->phone)
                                                <span class="block font-mono text-xs text-ink-muted">{{ $order->customer->phone }}</span>
                                            @endif
                                        </span>
                                    </a>
                                </td>
                                <td class="px-4 py-3">
                                    <span data-order-status="{{ $order->id }}" class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full whitespace-nowrap {{ $statusTones[$order->status] ?? $statusTones['collection'] }}"><span class="w-1.5 h-1.5 rounded-full {{ $statusDots[$order->status] ?? '' }}"></span>{{ $this::STATUSES[$order->status] ?? ucfirst($order->status) }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex text-xs font-bold px-2.5 py-1 rounded-full whitespace-nowrap {{ $payTone }}">{{ $payLabel }}</span>
                                    @if ($owing)
                                        <span data-due class="block font-mono text-xs font-bold text-critical mt-1">GMD {{ number_format($due, 2) }} due</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right font-mono font-bold tabular-nums">
                                    @if ($isCycleOrder)
                                        <span class="text-xs text-accent-ink">Subscription</span>
                                    @else
                                        <span class="text-ink">GMD {{ number_format($order->total_amount, 2) }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="block text-[13px] font-semibold text-ink">{{ $order->created_at->diffForHumans(short: true) }}</span>
                                    <span class="block font-mono text-[11px] text-ink-muted">{{ $order->created_at->format('M j, H:i') }}</span>
                                </td>
                                @if ($this->assignmentEnabled)
                                    <td class="px-4 py-3">
                                        @can('orders.assign')
                                            <div x-data="{ open: false }" class="relative" @click.outside="open = false">
                                                <button type="button" @click="open = !open" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold whitespace-nowrap {{ $order->assignedTo ? 'bg-accent-soft text-accent-ink' : 'bg-pill-bg text-pill-ink' }}">
                                                    {{ $order->assignedTo?->name ?? 'Unassigned' }}
                                                    <x-nav-icon name="arrow-right" class="w-2.5 h-2.5 rotate-90" />
                                                </button>
                                                <div x-show="open" x-cloak x-transition class="absolute z-20 mt-1 w-44 bg-surface border border-line rounded-xl shadow-lg py-1">
                                                    @if ($order->assigned_to)
                                                        <form method="POST" action="{{ route('orders.assign', $order) }}">
                                                            @csrf @method('PUT')
                                                            <button type="submit" class="w-full text-left px-3 py-1.5 text-xs text-ink-faint hover:bg-surface-2">Unassign</button>
                                                        </form>
                                                    @endif
                                                    @foreach ($this->assignableStaff as $staff)
                                                        <form method="POST" action="{{ route('orders.assign', $order) }}">
                                                            @csrf @method('PUT')
                                                            <input type="hidden" name="assigned_to" value="{{ $staff->id }}">
                                                            <button type="submit" class="w-full text-left px-3 py-1.5 text-xs {{ $order->assigned_to === $staff->id ? 'text-accent-ink font-semibold' : 'text-ink' }} hover:bg-surface-2">{{ $staff->name }}</button>
                                                        </form>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @else
                                            <span class="text-ink-faint text-xs">{{ $order->assignedTo?->name ?? '—' }}</span>
                                        @endcan
                                    </td>
                                @endif
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-end gap-1.5">
                                        @if ($owing)
                                            @can('payments.manage')
                                                <button type="button" data-row-pay @click="$dispatch('open-panel', 'record-payment-{{ $order->id }}')" class="h-9 px-3 rounded-lg bg-critical-soft text-critical text-xs font-bold hover:bg-critical hover:text-white transition-colors">Pay</button>
                                            @endcan
                                        @endif
                                        @if ($order->receipt)
                                            <a href="{{ route('orders.receipt', $order) }}" target="_blank" title="Print receipt" aria-label="Print receipt" class="w-9 h-9 rounded-lg bg-accent-soft text-accent-ink flex items-center justify-center hover:bg-accent hover:text-white transition-colors">
                                                <x-nav-icon name="receipt" class="w-4 h-4" />
                                            </a>
                                        @endif
                                        <a href="{{ route('orders.show', $order) }}" title="Open order" aria-label="Open order {{ $order->order_number }}" class="w-9 h-9 rounded-lg bg-accent text-white flex items-center justify-center hover:opacity-90">
                                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-4 py-10 text-center text-ink-faint text-sm">{{ $this->scopedToSelf ? 'No orders have been assigned to you yet.' : 'No orders match.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Phone cards --}}
            <div class="md:hidden divide-y divide-line">
                @forelse ($this->orders as $order)
                    @php
                        $paymentStatus = $order->combinedPaymentStatus();
                        $due = $order->combinedBalanceDue();
                        $owing = $paymentStatus !== 'paid' && $due > 0;
                        $isCycleOrder = $order->order_source === 'subscription';
                        [$payLabel, $payTone] = $payTones[$paymentStatus] ?? $payTones['unpaid'];
                    @endphp
                    <div wire:key="order-card-{{ $order->id }}" class="p-4 {{ $owing ? 'bg-red-50 dark:bg-red-950/30' : '' }} {{ $order->status === 'cancelled' ? 'opacity-60' : '' }}">
                        <a href="{{ route('orders.show', $order) }}" class="block">
                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                <span class="font-mono text-[13px] font-bold text-ink">{{ $order->order_number }}</span>
                                <span data-order-status="{{ $order->id }}" class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full whitespace-nowrap {{ $statusTones[$order->status] ?? $statusTones['collection'] }}"><span class="w-1.5 h-1.5 rounded-full {{ $statusDots[$order->status] ?? '' }}"></span>{{ $this::STATUSES[$order->status] ?? ucfirst($order->status) }}</span>
                            </div>
                            <div class="flex items-center justify-between text-sm">
                                <span class="font-semibold text-ink">{{ $order->customer->full_name }}</span>
                                <span class="font-mono font-bold text-ink">{{ $isCycleOrder ? 'Subscription' : 'GMD '.number_format($order->total_amount, 2) }}</span>
                            </div>
                            <div class="flex items-center gap-2 mt-1.5">
                                @if ($order->priority() === 'high')
                                    <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200">Express</span>
                                @endif
                                <span class="text-[11px] font-bold px-2 py-0.5 rounded-full {{ $payTone }}">{{ $payLabel }}</span>
                                @if ($owing)
                                    <span class="font-mono text-xs font-bold text-critical">GMD {{ number_format($due, 2) }} due</span>
                                @endif
                                <span class="flex-1"></span>
                                <span class="font-mono text-[11px] text-ink-muted">{{ $order->created_at->diffForHumans(short: true) }}</span>
                            </div>
                        </a>
                        @if ($this->assignmentEnabled)
                            <div class="text-xs text-ink-faint mt-2">Assigned: {{ $order->assignedTo?->name ?? '—' }}</div>
                        @endif
                        @php $showPayButton = $owing && auth()->user()->can('payments.manage'); @endphp
                        @if ($showPayButton || $order->receipt)
                            <div class="flex gap-2 mt-3">
                                @if ($showPayButton)
                                    <button type="button" @click="$dispatch('open-panel', 'record-payment-{{ $order->id }}')" class="flex-1 h-10 rounded-lg bg-critical-soft text-critical text-sm font-bold">Pay</button>
                                @endif
                                @if ($order->receipt)
                                    <a href="{{ route('orders.receipt', $order) }}" target="_blank" class="flex-1 h-10 rounded-lg bg-accent-soft text-accent-ink text-sm font-bold flex items-center justify-center gap-1.5">
                                        <x-nav-icon name="receipt" class="w-4 h-4" /> Receipt
                                    </a>
                                @endif
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="p-10 text-center text-ink-faint text-sm">{{ $this->scopedToSelf ? 'No orders have been assigned to you yet.' : 'No orders match.' }}</div>
                @endforelse
            </div>
        </div>

        @if ($this->orders->total() > 0)
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-t border-line text-sm text-ink-muted">
                <span data-order-footer>Showing {{ $this->orders->firstItem() }}–{{ $this->orders->lastItem() }} of {{ number_format($this->orders->total()) }} {{ str('order')->plural($this->orders->total()) }}</span>
                @if ($this->orders->hasPages())
                    <div>{{ $this->orders->links() }}</div>
                @endif
            </div>
        @endif
    </section>

    @can('payments.manage')
        @foreach ($this->orders as $order)
            @php $panelDue = $order->combinedBalanceDue(); @endphp
            @if ($panelDue > 0)
                {{--
                    error-fields on x-slide-panel would auto-open every order's
                    panel at once (they all share field names like "amount") --
                    old('order_id') scopes the auto-reopen-on-error to just the
                    one order whose form was actually submitted.
                --}}
                <x-slide-panel
                    name="record-payment-{{ $order->id }}"
                    title="Record payment — {{ $order->order_number }}"
                    :open="old('order_id') == $order->id && $errors->any()"
                    wide
                >
                    @include('orders._pay-form', ['order' => $order, 'p' => 'idx-'.$order->id, 'isThis' => old('order_id') == $order->id])
                </x-slide-panel>
            @endif
        @endforeach
    @endcan
</div>
