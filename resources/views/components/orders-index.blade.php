<?php

use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'status')]
    public ?string $status = null;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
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

    #[Computed]
    public function orders()
    {
        return Order::with(['customer', 'payments', 'packageLines.laundryPackage', 'receipt', 'assignedTo', 'collection.subscriptionCycle'])
            ->when($this->scopedToSelf, fn ($q) => $q->where('assigned_to', auth()->id()))
            ->when($this->status, fn ($q) => $q->where('status', $this->status))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%'.$this->search.'%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('order_number', 'like', $term)
                        ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', $term));
                });
            })
            // Status tier first, Express only as the tiebreaker within a
            // tier -- otherwise a Collected Express order (nothing left to
            // do) would outrank a Received order (needs to be started),
            // just for having shipped in an Express package once.
            // received (0) needs someone to start it -- the most
            // time-sensitive thing in the queue; completed/collection/
            // cancelled (2) have nothing left for floor staff to act on --
            // completed just needs a pickup, same as collection -- so both
            // sit at the bottom with cancelled; everything else (1) is
            // actively being worked.
            ->orderByRaw("CASE
                WHEN orders.status = 'received' THEN 0
                WHEN orders.status IN ('completed', 'collection', 'cancelled') THEN 2
                ELSE 1
            END")
            ->orderByDesc(DB::raw("EXISTS (
                SELECT 1 FROM order_package_lines opl
                INNER JOIN laundry_packages lp ON lp.id = opl.laundry_package_id
                WHERE opl.order_id = orders.id AND lp.priority = 'high' AND orders.order_source != 'subscription'
            )"))
            ->latest()
            ->paginate(15);
    }
};
?>

<div
    x-data="{
        init() {
            window.Echo.private('orders').listen('.order.status-changed', (e) => {
                document.querySelectorAll('[data-order-status=\'' + e.orderId + '\']').forEach((el) => {
                    window.applyStatusPill(el, e.toStatus);
                });
            });
        }
    }"
>
    <div class="flex items-center justify-between mb-5 gap-4">
        @can('terminal.use')
            <a href="{{ route('orders.create') }}" class="inline-flex items-center justify-center px-5 py-2.5 bg-accent border border-transparent rounded-lg font-semibold text-sm text-white hover:opacity-90 whitespace-nowrap">
                + New Order
            </a>
        @endcan

        <div class="flex items-center gap-2">
            <div class="flex gap-2">
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search order number or customer…" class="w-full bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-lg shadow-sm text-sm">
                <select wire:model.live="status" class="bg-surface border-line-strong text-ink rounded-lg shadow-sm text-sm focus:border-accent focus:ring-accent">
                    <option value="">All statuses</option>
                    @foreach (['received' => 'Received', 'wash' => 'Wash', 'completed' => 'Completed', 'collection' => 'Collected', 'cancelled' => 'Cancelled'] as $value => $label)
                        <option value="{{ $value }}" @selected($this->status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    <div wire:loading.class="opacity-60" wire:target="search, status" class="transition-opacity">
    <div class="bg-surface border border-line rounded-2xl overflow-hidden hidden md:block">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-surface-2">
                    <tr>
                        <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Order</th>
                        <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Customer</th>
                        <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Priority</th>
                        <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Status</th>
                        <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Payment</th>
                        <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Total</th>
                        <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Created</th>
                        @if ($this->assignmentEnabled)
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Assigned</th>
                        @endif
                        <th class="text-right font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->orders as $order)
                        @php
                            // Computed once per row instead of at each call
                            // site -- both are live aggregate queries under
                            // the hood, not free attribute reads.
                            $paymentStatus = $order->combinedPaymentStatus();
                            $due = $order->combinedBalanceDue();
                            $isCycleOrder = $order->order_source === 'subscription';
                        @endphp
                        <tr wire:key="order-row-{{ $order->id }}" class="border-t border-line hover:bg-surface-2">
                            <td class="px-4 py-3">
                                <a href="{{ route('orders.show', $order) }}" class="font-mono font-medium text-ink hover:text-accent-ink">{{ $order->order_number }}</a>
                            </td>
                            <td class="px-4 py-3 text-ink">{{ $order->customer->full_name }}</td>
                            <td class="px-4 py-3"><x-status-pill :status="$order->priority()" :label="$order->priority() === 'high' ? 'Express' : null" /></td>
                            <td class="px-4 py-3"><x-status-pill :status="$order->status" data-order-status="{{ $order->id }}" /></td>
                            <td class="px-4 py-3">
                                <x-status-pill :status="$paymentStatus" />
                                @if ($paymentStatus !== 'paid' && $due > 0)
                                    <span class="block text-ink font-bold text-sm font-mono mt-0.5">GMD {{ number_format($due, 2) }} due</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono tabular-nums text-ink">
                                @if ($isCycleOrder)
                                    Subscription
                                @else
                                    GMD {{ number_format($order->total_amount, 2) }}
                                @endif
                            </td>
                            <td class="px-4 py-3 text-ink-faint font-mono text-xs">{{ $order->created_at->format('Y-m-d H:i') }}</td>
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
                                <div class="flex items-center justify-end gap-2">
                                    @if ($paymentStatus !== 'paid' && $due > 0)
                                        @can('payments.manage')
                                            <button type="button" @click="$dispatch('open-panel', 'record-payment-{{ $order->id }}')" title="Record Payment" class="h-8 px-3 rounded-lg bg-accent text-white flex items-center justify-center text-xs font-semibold hover:opacity-90 transition-opacity">
                                                Pay
                                            </button>
                                        @endcan
                                    @endif
                                    @if ($order->receipt)
                                        <a href="{{ route('orders.receipt', $order) }}" target="_blank" title="Print Receipt" class="w-8 h-8 rounded-lg bg-accent-soft text-accent-ink flex items-center justify-center hover:bg-accent hover:text-white transition-colors">
                                            <x-nav-icon name="receipt" class="w-4 h-4" />
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-4 py-10 text-center text-ink-faint text-sm">{{ $this->scopedToSelf ? 'No orders have been assigned to you yet.' : 'No orders yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="md:hidden space-y-3">
        @forelse ($this->orders as $order)
            @php
                $paymentStatus = $order->combinedPaymentStatus();
                $due = $order->combinedBalanceDue();
                $isCycleOrder = $order->order_source === 'subscription';
            @endphp
            <div wire:key="order-card-{{ $order->id }}" class="bg-surface border border-line rounded-2xl p-4">
                <a href="{{ route('orders.show', $order) }}" class="block">
                    <div class="flex items-center justify-between mb-2">
                        <span class="font-mono font-medium text-ink">{{ $order->order_number }}</span>
                        <div class="flex items-center gap-1.5">
                            @if ($order->priority() === 'high')
                                <x-status-pill :status="$order->priority()" label="Express" />
                            @endif
                            <x-status-pill :status="$order->status" data-order-status="{{ $order->id }}" />
                            <x-status-pill :status="$paymentStatus" />
                        </div>
                    </div>
                    <div class="flex items-center justify-between text-sm text-ink-muted">
                        <span>{{ $order->customer->full_name }}</span>
                        <span class="font-mono tabular-nums text-ink">{{ $isCycleOrder ? 'Subscription' : 'GMD '.number_format($order->total_amount, 2) }}</span>
                    </div>
                    @if ($paymentStatus !== 'paid' && $due > 0)
                        <div class="text-critical text-xs font-mono mt-1">GMD {{ number_format($due, 2) }} due</div>
                    @endif
                    <div class="text-ink-faint font-mono text-xs mt-1">{{ $order->created_at->format('Y-m-d H:i') }}</div>
                </a>
                @if ($this->assignmentEnabled)
                    <div class="border-t border-line mt-3 pt-3">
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
                            <span class="text-ink-faint text-xs">Assigned: {{ $order->assignedTo?->name ?? '—' }}</span>
                        @endcan
                    </div>
                @endif
                @php $showPayButton = $paymentStatus !== 'paid' && $due > 0 && auth()->user()->can('payments.manage'); @endphp
                @if ($showPayButton || $order->receipt)
                    <div class="flex items-stretch border-t border-line mt-3 pt-3 gap-3">
                        @if ($showPayButton)
                            <button type="button" @click="$dispatch('open-panel', 'record-payment-{{ $order->id }}')" class="flex-1 flex items-center justify-center gap-1.5 text-xs font-semibold text-accent-ink hover:underline">
                                <x-nav-icon name="wallet" class="w-3.5 h-3.5" />
                                Record Payment
                            </button>
                        @endif
                        @if ($order->receipt)
                            <a href="{{ route('orders.receipt', $order) }}" target="_blank" class="flex-1 flex items-center justify-center gap-1.5 text-xs font-semibold text-accent-ink hover:underline">
                                <x-nav-icon name="receipt" class="w-3.5 h-3.5" />
                                Print Receipt
                            </a>
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <div class="bg-surface border border-line rounded-2xl p-10 text-center text-ink-faint text-sm">{{ $this->scopedToSelf ? 'No orders have been assigned to you yet.' : 'No orders yet.' }}</div>
        @endforelse
    </div>
    </div>

    <div class="mt-4">{{ $this->orders->links() }}</div>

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
                    title="Record Payment — {{ $order->order_number }}"
                    :open="old('order_id') == $order->id && $errors->any()"
                >
                    <form method="POST" action="{{ route('orders.payments.record', $order) }}" class="space-y-4">
                        @csrf
                        <input type="hidden" name="order_id" value="{{ $order->id }}">
                        <p class="text-sm text-ink-muted">Balance due: <span class="font-mono text-critical font-bold">GMD {{ number_format($panelDue, 2) }}</span></p>

                        @include('orders._payment-fields', ['order' => $order, 'prefix' => 'idx-'.$order->id, 'amountRequired' => true, 'orderDue' => $panelDue])

                        <div class="flex items-center gap-3">
                            <x-primary-button>Record Payment</x-primary-button>
                            <button type="button" @click="open = false" class="text-sm text-ink-muted hover:text-ink">Cancel</button>
                        </div>
                    </form>
                </x-slide-panel>
            @endif
        @endforeach
    @endcan
</div>
