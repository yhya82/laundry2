<?php

use App\Models\Customer;
use App\Services\CustomerBalanceService;
use App\Support\BalanceSettler;
use App\Support\Money;
use App\Support\PhoneNumber;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The dashboard's Outstanding Balance card and its Collect pop-up:
 * search the customers who owe (5 at a time), pick one, take a payment.
 * Payments go through BalanceSettler -- the same oldest-first spreading and
 * rules as the Terminal's "Pay balance".
 *
 * With :for-customer set (the customer profile's "Pay all") there is no card
 * and no list: the pop-up opens straight on that customer, and closing it
 * after a payment reloads the profile so its balances are fresh.
 */
new class extends Component
{
    public const LIST_LIMIT = 5;

    #[Locked]
    public ?int $forCustomer = null;

    /** No card either (the customers list's per-row Collect buttons). */
    #[Locked]
    public bool $bare = false;

    public bool $open = false;

    public string $search = '';

    public ?int $customerId = null;

    public string $method = 'cash';

    public ?string $amount = null;

    public string $methodNote = '';

    public bool $confirmed = false;

    /** @var array{name: string, paid: float, change: float, remaining: float}|null */
    public ?array $done = null;

    #[Computed]
    public function canTakePayments(): bool
    {
        return (bool) auth()->user()?->can('payments.manage');
    }

    /** @return \Illuminate\Support\Collection<int, float> */
    #[Computed]
    public function debtorTotals()
    {
        return app(CustomerBalanceService::class)->debtorTotals();
    }

    #[Computed]
    public function totalOwed(): float
    {
        return round($this->debtorTotals->sum(), 2);
    }

    /** Up to 5 customers who owe, matching the search, biggest debt first. */
    #[Computed]
    public function matches()
    {
        $totals = $this->debtorTotals;

        if ($totals->isEmpty()) {
            return collect();
        }

        $term = trim($this->search);

        return Customer::query()
            ->whereIn('id', $totals->keys())
            ->when($term !== '', function ($query) use ($term) {
                $query->where(function ($q) use ($term) {
                    $q->where('full_name', 'like', '%'.$term.'%')->orWhere('phone', 'like', '%'.$term.'%');
                    PhoneNumber::whereMatches($q, 'phone', $term);
                });
            })
            ->get()
            ->sortByDesc(fn (Customer $customer) => $totals[$customer->id] ?? 0)
            ->take(self::LIST_LIMIT)
            ->values();
    }

    #[Computed]
    public function customer(): ?Customer
    {
        return $this->customerId ? Customer::find($this->customerId) : null;
    }

    /** What the picked customer owes, oldest first (exact, not the SQL summary). */
    #[Computed]
    public function items()
    {
        return $this->customer ? app(CustomerBalanceService::class)->outstandingItems($this->customer) : collect();
    }

    #[Computed]
    public function owed(): float
    {
        return round($this->items->sum('due'), 2);
    }

    public static function isTransfer(string $method): bool
    {
        return in_array($method, ['wave', 'aps'], true);
    }

    public static function methodLabel(string $method): string
    {
        return ['cash' => 'Cash', 'wave' => 'Wave', 'aps' => 'APS', 'other' => 'Other'][$method] ?? 'Cash';
    }

    /** What gets recorded: the whole balance for Wave / APS, cash capped at the balance. */
    #[Computed]
    public function recordAmount(): float
    {
        if ($this::isTransfer($this->method)) {
            return $this->owed;
        }

        $typed = max(0, (float) ($this->amount ?? 0));

        return $this->method === 'cash' ? min($typed, $this->owed) : $typed;
    }

    #[Computed]
    public function change(): float
    {
        return $this->method === 'cash' ? max(0, round((float) ($this->amount ?? 0) - $this->owed, 2)) : 0.0;
    }

    #[On('open-collect')] // the welcome card's "Collect a payment" button
    public function openModal(?int $customerId = null): void
    {
        if (! $this->canTakePayments) {
            return;
        }

        $this->backToList();
        $this->search = '';
        $this->open = true;

        // Straight to one customer: the profile's own one, or the row whose
        // Collect button was pressed on the customers list.
        if ($this->forCustomer || $customerId) {
            $this->pick($this->forCustomer ?? $customerId);
        }
    }

    public function closeModal(): void
    {
        $paid = $this->done !== null;

        $this->open = false;
        $this->backToList();

        // Reload the page behind so its balances are fresh.
        if ($paid && $this->forCustomer) {
            $this->redirect(route('customers.show', $this->forCustomer));
        } elseif ($paid && $this->bare) {
            $this->redirect(url()->previous(route('customers.index')));
        }
    }

    public function backToList(): void
    {
        $this->customerId = null;
        $this->done = null;
        $this->resetPaymentFields();
    }

    public function pick(int $customerId): void
    {
        if (! $this->canTakePayments || ! $this->debtorTotals->has($customerId)) {
            return;
        }

        $this->resetPaymentFields();
        $this->customerId = $customerId;
    }

    public function updatedMethod(): void
    {
        $this->confirmed = false;
        $this->resetErrorBag();
    }

    public function record(BalanceSettler $settler): void
    {
        abort_unless($this->canTakePayments, 403);

        $customer = $this->customer;

        if (! $customer) {
            return;
        }

        $transfer = $this::isTransfer($this->method);

        $this->validate([
            'method' => ['required', 'in:cash,wave,aps,other'],
            // Wave / APS have no amount: they pay the whole balance.
            'amount' => [$transfer ? 'nullable' : 'required', 'numeric', 'gt:0', Money::maxRule()],
            'methodNote' => ['required_if:method,other', 'nullable', 'string', 'max:255'],
            'confirmed' => $transfer ? ['accepted'] : ['boolean'],
        ], [
            'amount.required' => 'Enter the amount received.',
            'amount.gt' => 'Enter the amount received.',
            'methodNote.required_if' => 'Say how they paid.',
            'confirmed.accepted' => 'Check the box to confirm the '.$this::methodLabel($this->method).' payment.',
        ]);

        if ($this->method === 'other' && (float) $this->amount > $this->owed) {
            $this->addError('amount', 'That\'s more than they owe (GMD '.number_format($this->owed, 2).').');

            return;
        }

        $change = $this->change;

        try {
            $result = $settler->settle($customer, [
                'amount' => $this->recordAmount,
                'method' => $this->method,
                'method_note' => $this->method === 'other' ? $this->methodNote : null,
            ]);
        } catch (\RuntimeException $e) {
            $this->addError('settle', $e->getMessage());

            return;
        }

        $this->done = [
            'name' => $customer->full_name,
            'paid' => $result['paid'],
            'change' => $change,
            'remaining' => $result['remaining'],
        ];
        $this->customerId = null;
        $this->resetPaymentFields();
        unset($this->debtorTotals, $this->totalOwed, $this->matches);
    }

    protected function resetPaymentFields(): void
    {
        $this->method = 'cash';
        $this->amount = null;
        $this->methodNote = '';
        $this->confirmed = false;
        $this->resetErrorBag();
        unset($this->customer, $this->items, $this->owed, $this->recordAmount, $this->change);
    }
};
?>

@php
    $initials = fn (string $name) => Str::upper(collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($p) => Str::substr($p, 0, 1))->implode(''));
@endphp
<section @if ($forCustomer) data-profile-collect class="contents" @elseif ($bare) data-list-collect class="contents" @else aria-labelledby="ob-title" data-outstanding-card class="bg-surface border border-line border-t-4 border-t-critical rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow flex flex-col gap-3 h-full" @endif>
    @unless ($forCustomer || $bare)
    <div class="flex items-center gap-2.5">
        <span class="w-9 h-9 rounded-xl bg-critical-soft text-critical flex items-center justify-center flex-none">
            <x-nav-icon name="wallet" class="w-4.5 h-4.5" />
        </span>
        <h3 id="ob-title" class="font-mono text-[13px] leading-tight uppercase tracking-wide text-ink font-bold">Outstanding Balance</h3>
    </div>

    @if ($this->totalOwed > 0)
        <div>
            <div class="text-2xl font-extrabold text-critical tabular-nums" data-outstanding-total>GMD {{ number_format($this->totalOwed, 0) }}</div>
            <div class="text-sm text-ink-muted mt-0.5">owed by {{ $this->debtorTotals->count() }} {{ Str::plural('customer', $this->debtorTotals->count()) }}</div>
        </div>
        @if ($this->canTakePayments)
            <button type="button" wire:click="openModal" data-collect-button class="mt-auto h-11 rounded-lg bg-accent text-white text-sm font-bold shadow-sm hover:opacity-90 transition-opacity">Collect</button>
        @else
            <p class="mt-auto text-xs text-ink-muted">Ask a manager to take these payments.</p>
        @endif
    @else
        <div>
            <div class="text-2xl font-extrabold text-success tabular-nums">GMD 0</div>
            <div class="text-sm text-ink-muted mt-0.5">All paid up.</div>
        </div>
    @endif
    @endunless

    @if ($open)
        <div class="fixed inset-0 z-50 bg-ink/40 backdrop-blur-sm flex items-start justify-center p-4 pt-[10vh]" wire:click.self="closeModal" x-data x-on:keydown.escape.window="$wire.closeModal()">
            <div role="dialog" aria-modal="true" aria-labelledby="collect-title" data-collect-modal class="w-full max-w-lg bg-surface border border-line border-t-4 border-t-accent rounded-2xl shadow-xl overflow-hidden">
                <div class="flex items-center gap-2.5 px-5 py-4 border-b border-line">
                    @if ($customerId && ! $forCustomer)
                        <button type="button" wire:click="backToList" class="w-9 h-9 rounded-lg border border-line-strong text-ink-muted hover:text-ink hover:bg-surface-2 transition-colors" aria-label="Back to the list">←</button>
                    @endif
                    <h3 id="collect-title" class="flex-1 text-lg font-bold text-ink">
                        {{ $done ? 'Payment recorded' : ($customerId ? 'Take payment' : 'Collect a payment') }}
                    </h3>
                    <button type="button" wire:click="closeModal" class="w-9 h-9 rounded-lg text-ink-faint hover:text-ink hover:bg-surface-2 transition-colors" aria-label="Close">✕</button>
                </div>

                @if ($done)
                    {{-- Step 3: recorded --}}
                    <div class="px-5 py-7 flex flex-col items-center text-center gap-2" data-collect-done>
                        <span class="w-12 h-12 rounded-full bg-success-soft text-success flex items-center justify-center">
                            <x-nav-icon name="check" class="w-6 h-6" />
                        </span>
                        <p class="text-lg font-extrabold text-ink">GMD {{ number_format($done['paid'], 2) }} recorded</p>
                        <p class="text-sm text-ink-muted">
                            {{ $done['name'] }}
                            @if ($done['change'] > 0) · change GMD {{ number_format($done['change'], 2) }} @endif
                            · {{ $done['remaining'] > 0 ? 'GMD '.number_format($done['remaining'], 2).' still owed' : 'all paid up' }}
                        </p>
                        <div class="flex gap-2.5 mt-3">
                            @unless ($forCustomer)
                                <button type="button" wire:click="backToList" class="h-11 px-4 rounded-lg border border-line-strong bg-surface text-sm font-bold text-ink hover:bg-surface-2 transition-colors">Collect another</button>
                            @endunless
                            <button type="button" wire:click="closeModal" class="h-11 px-4 rounded-lg bg-accent text-white text-sm font-bold hover:opacity-90 transition-opacity">Done</button>
                        </div>
                    </div>
                @elseif ($customerId && $this->customer)
                    {{-- Step 2: take the payment --}}
                    @php $transfer = $this::isTransfer($method); @endphp
                    <form wire:submit="record">
                        <div class="px-5 py-4 space-y-4">
                            <div class="flex items-center gap-3 p-3 rounded-xl bg-critical-soft">
                                <span class="w-10 h-10 rounded-full bg-surface text-critical flex items-center justify-center text-sm font-extrabold flex-none" aria-hidden="true">{{ $initials($this->customer->full_name) }}</span>
                                <div class="flex-1 min-w-0">
                                    <div class="font-bold text-ink truncate">{{ $this->customer->full_name }}</div>
                                    <div class="text-xs text-critical">
                                        {{ $this->items->count() }} unpaid {{ Str::plural('item', $this->items->count()) }}@if ($oldest = $this->items->first()) · oldest {{ $oldest['date']?->format('j M') }}@endif
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-[11px] text-critical">Owes</div>
                                    <div class="font-mono font-bold text-critical tabular-nums" data-collect-owed>GMD {{ number_format($this->owed, 2) }}</div>
                                </div>
                            </div>

                            <fieldset>
                                <legend class="text-sm font-bold text-ink mb-2">1. Payment method</legend>
                                <div class="grid grid-cols-4 gap-2">
                                    @foreach (['cash', 'wave', 'aps', 'other'] as $m)
                                        <label class="flex items-center justify-center h-11 rounded-lg border border-line-strong bg-surface text-sm font-semibold text-ink cursor-pointer transition-colors hover:border-accent has-[:checked]:border-2 has-[:checked]:border-accent has-[:checked]:bg-accent-soft has-[:checked]:text-accent-ink has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
                                            <input type="radio" wire:model.live="method" value="{{ $m }}" class="sr-only">
                                            {{ $this::methodLabel($m) }}
                                        </label>
                                    @endforeach
                                </div>
                                @error('method') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror
                            </fieldset>

                            @if ($method === 'other')
                                <div>
                                    <label for="collect-note" class="block text-sm font-bold text-ink mb-1">How did they pay?</label>
                                    <input id="collect-note" type="text" wire:model="methodNote" class="w-full h-11 bg-surface border-line-strong rounded-lg shadow-sm text-sm focus:border-accent focus:ring-accent">
                                    @error('methodNote') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror
                                </div>
                            @endif

                            @if ($transfer)
                                <div class="rounded-xl border border-line-strong p-3.5 space-y-2.5" data-collect-transfer>
                                    <div class="flex justify-between text-sm">
                                        <span>{{ $this::methodLabel($method) }} amount</span>
                                        <span class="font-mono font-bold tabular-nums">GMD {{ number_format($this->owed, 2) }}</span>
                                    </div>
                                    <label class="flex items-center gap-2.5 min-h-[44px] text-sm font-semibold text-ink cursor-pointer">
                                        <input type="checkbox" wire:model.live="confirmed" class="w-5 h-5 rounded border-line-strong text-accent focus:ring-accent">
                                        Check this to confirm payment
                                    </label>
                                    @error('confirmed') <p class="text-critical text-xs">{{ $message }}</p> @enderror
                                </div>
                            @else
                                <div>
                                    <label for="collect-amount" class="block text-sm font-bold text-ink mb-2">2. Amount received</label>
                                    <input id="collect-amount" type="number" step="0.01" min="0" inputmode="decimal" wire:model.live.debounce.300ms="amount" placeholder="0.00" class="w-full h-12 bg-surface border-line-strong rounded-lg shadow-sm text-lg font-bold font-mono focus:border-accent focus:ring-accent @error('amount') border-critical @enderror">
                                    @error('amount')
                                        <p class="text-critical text-xs mt-1">{{ $message }}</p>
                                    @else
                                        <div class="flex justify-between gap-2 text-xs text-ink-muted mt-1.5">
                                            @php $typed = (float) ($amount ?? 0); @endphp
                                            <span>
                                                @if ($typed <= 0)
                                                    Part payments are fine.
                                                @elseif ($typed > $this->owed && $method === 'cash')
                                                    GMD {{ number_format($this->owed, 2) }} will be recorded.
                                                @elseif ($typed > $this->owed)
                                                    Other can't be more than GMD {{ number_format($this->owed, 2) }}.
                                                @elseif ($typed < $this->owed)
                                                    GMD {{ number_format($this->owed - $typed, 2) }} will still be owed.
                                                @else
                                                    Pays it all.
                                                @endif
                                            </span>
                                            @if ($this->change > 0)
                                                <span class="font-bold text-success" data-collect-change>Change: GMD {{ number_format($this->change, 2) }}</span>
                                            @endif
                                        </div>
                                    @enderror
                                </div>
                            @endif

                            @error('settle') <p role="alert" class="rounded-xl border border-critical bg-critical-soft p-3 text-sm text-critical">{{ $message }}</p> @enderror
                        </div>
                        <div class="flex items-center gap-2.5 px-5 py-3.5 border-t border-line bg-surface-2">
                            <span class="flex-1 text-xs text-ink-muted">Pays the oldest debt first.</span>
                            <button type="submit" wire:loading.attr="disabled" wire:target="record" @disabled($transfer && ! $confirmed)
                                class="h-11 px-5 rounded-lg bg-accent text-white text-sm font-bold shadow-sm hover:opacity-90 transition-opacity disabled:bg-surface disabled:text-ink-faint disabled:shadow-none disabled:cursor-not-allowed">
                                <span wire:loading.remove wire:target="record">Record payment</span>
                                <span wire:loading wire:target="record">Recording…</span>
                            </button>
                        </div>
                    </form>
                @else
                    {{-- Step 1: search the people who owe --}}
                    <div class="px-5 pt-4 pb-1.5">
                        <label for="collect-search" class="sr-only">Search customers who owe</label>
                        <input id="collect-search" type="search" wire:model.live.debounce.300ms="search" autocomplete="off" autofocus placeholder="Search by name or phone…" class="w-full h-11 bg-surface border-line-strong rounded-lg shadow-sm text-sm focus:border-accent focus:ring-accent">
                        <p class="mt-2.5 mb-1 text-[11px] font-bold uppercase tracking-wide text-ink-muted">
                            {{ trim($search) !== '' ? 'Who owe and match' : 'Owe the most · '.$this->matches->count().' of '.$this->debtorTotals->count() }}
                        </p>
                    </div>
                    <div class="px-3 pb-2" data-collect-list>
                        @forelse ($this->matches as $row)
                            <button type="button" wire:key="debtor-{{ $row->id }}" wire:click="pick({{ $row->id }})" class="w-full flex items-center gap-3 min-h-[3.5rem] px-2 py-1.5 rounded-lg text-left hover:bg-surface-2 transition-colors">
                                <span class="w-9 h-9 rounded-full bg-accent-soft text-accent-ink flex items-center justify-center text-xs font-extrabold flex-none" aria-hidden="true">{{ $initials($row->full_name) }}</span>
                                <span class="flex-1 min-w-0">
                                    <span class="block text-sm font-bold text-accent-ink underline truncate">{{ $row->full_name }}</span>
                                    <span class="block font-mono text-xs text-ink-muted">{{ $row->phone }} · {{ $row->customer_type === 'subscription' ? 'Subscriber' : 'Walk-in' }}</span>
                                </span>
                                <span class="font-mono text-sm font-bold text-critical tabular-nums">GMD {{ number_format($this->debtorTotals[$row->id] ?? 0, 2) }}</span>
                            </button>
                        @empty
                            <p class="m-2 p-4 rounded-lg bg-surface-2 text-sm text-ink-muted text-center">
                                {{ trim($search) !== '' ? 'No one who owes matches “'.$search.'”.' : 'Nobody owes anything.' }}
                            </p>
                        @endforelse
                    </div>
                    <a href="{{ route('customers.index') }}" wire:navigate class="block px-5 py-3.5 border-t border-line bg-surface-2 text-sm font-bold text-accent-ink hover:underline">Go to all customers →</a>
                @endif
            </div>
        </div>
    @endif
</section>
