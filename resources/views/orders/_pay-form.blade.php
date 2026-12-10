{{--
    The Record payment form, shared by the orders list and the order page.
    Expects: $order, $p (id prefix), $isThis (whether old() input belongs to
    this form -- the list has one form per order).
--}}
@php
    // Record Payment pays this order's own balance first and only then its
    // subscription cycle (PaymentController::record()), so "Full balance"
    // is whatever one payment here can actually settle.
    $panelDue = $order->combinedBalanceDue();
    $ownDue = $order->status !== 'cancelled' ? $order->balanceDue() : 0;
    $payableNow = $ownDue > 0 ? $ownDue : $panelDue;
    $cycle = $order->subscriptionCycle();
    $grandTotal = (float) $order->total_amount + (float) ($cycle?->monthly_price_snapshot ?? 0);
    $paidSoFar = max(0, round($grandTotal - $panelDue, 2));
    $credit = (float) $order->customer->store_credit_balance;
    $stageNames = ['received' => 'Received', 'wash' => 'In wash', 'completed' => 'Ready', 'collection' => 'Collected', 'cancelled' => 'Cancelled'];
@endphp
<form method="POST" action="{{ route('orders.payments.record', $order) }}" class="space-y-5" data-pay-panel
    x-data="{ amount: {{ Js::from($isThis ? old('amount', $payableNow) : $payableNow) }}, method: {{ Js::from($isThis ? old('method', 'cash') : 'cash') }}, due: {{ Js::from($payableNow) }} }">
    @csrf
    <input type="hidden" name="order_id" value="{{ $order->id }}">

    <div class="flex items-center gap-3 p-3 border border-line rounded-xl">
        <span class="w-10 h-10 shrink-0 rounded-full bg-[#0b1e3f] text-white text-xs font-extrabold flex items-center justify-center">{{ collect(explode(' ', $order->customer->full_name))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('') }}</span>
        <span class="flex-1 min-w-0">
            <span class="block font-extrabold text-ink truncate">{{ $order->customer->full_name }}</span>
            <span class="block text-xs text-ink-muted">{{ $stageNames[$order->status] ?? ucfirst($order->status) }} · {{ $order->order_source === 'subscription' ? 'Subscription pickup' : 'Walk-in order' }}</span>
        </span>
        @if ($order->priority() === 'high')
            <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200">Express</span>
        @endif
    </div>

    <div class="grid grid-cols-3 gap-2.5">
        <div class="rounded-xl bg-surface-2 p-3">
            <span class="block text-xs font-bold text-ink-muted">{{ $cycle ? 'Order + plan' : 'Order total' }}</span>
            <span class="block font-mono font-bold text-ink mt-1">GMD {{ number_format($grandTotal, 2) }}</span>
        </div>
        <div class="rounded-xl bg-success-soft p-3">
            <span class="block text-xs font-bold text-success">Paid so far</span>
            <span class="block font-mono font-bold text-success mt-1">GMD {{ number_format($paidSoFar, 2) }}</span>
        </div>
        <div class="rounded-xl bg-critical-soft border border-red-200 dark:border-red-900 p-3">
            <span class="block text-xs font-bold text-critical">Balance due</span>
            <span class="block font-mono font-bold text-critical mt-1">GMD {{ number_format($panelDue, 2) }}</span>
        </div>
    </div>

    @if ($credit > 0)
        <div class="flex items-center gap-3 p-3 rounded-xl bg-amber-50 border border-amber-200 dark:bg-amber-950/40 dark:border-amber-900">
            <span class="flex-1">
                <span class="block text-sm font-bold text-amber-800 dark:text-amber-200">Store credit available</span>
                <span class="block font-mono text-xs text-amber-800 dark:text-amber-200">GMD {{ number_format($credit, 2) }}</span>
            </span>
            <label for="{{ $p }}_credit_applied" class="text-sm font-bold text-amber-800 dark:text-amber-200">Use</label>
            <input id="{{ $p }}_credit_applied" name="credit_applied" type="number" step="0.01" min="0" max="{{ min($credit, $payableNow) }}" value="{{ $isThis ? old('credit_applied') : '' }}" placeholder="0"
                class="w-28 h-10 bg-surface border-amber-300 text-ink rounded-lg font-mono text-sm focus:border-accent focus:ring-accent">
        </div>
        @if ($isThis)
            <x-input-error :messages="$errors->get('credit_applied')" class="-mt-3" />
        @endif
    @endif

    <div>
        <x-input-label for="{{ $p }}_amount" value="Amount collected (GMD)" />
        <input id="{{ $p }}_amount" name="amount" type="number" step="0.01" min="0" required x-model="amount"
            class="block w-full h-12 mt-1 bg-surface border-2 border-accent text-ink rounded-lg font-mono text-lg font-bold focus:ring-accent">
        <div class="flex flex-wrap gap-2 mt-2">
            @foreach ([[$payableNow, 'Full balance · '.number_format($payableNow, 2)], [round($payableNow / 2, 2), 'Half · '.number_format($payableNow / 2, 2)]] as [$value, $label])
                <button type="button" @click="amount = {{ Js::from($value) }}"
                    :class="Number(amount) === {{ Js::from((float) $value) }} ? 'border-accent bg-accent-soft text-accent-ink' : 'border-line-strong bg-surface text-ink'"
                    class="h-9 px-3 rounded-full border text-[13px] font-bold">{{ $label }}</button>
            @endforeach
        </div>
        @if ($payableNow < $panelDue)
            <p class="text-xs text-ink-muted mt-1.5">This pays the order's own GMD {{ number_format($payableNow, 2) }} first; the plan balance is paid after that.</p>
        @endif
        @if ($isThis)
            <x-input-error :messages="$errors->get('amount')" class="mt-1.5" />
        @endif
    </div>

    <div>
        <span class="block text-sm font-medium text-ink mb-1">Method</span>
        <input type="hidden" name="method" :value="method">
        <div class="grid grid-cols-4 gap-2" role="group" aria-label="Payment method">
            @foreach (['cash' => 'Cash', 'wave' => 'Wave', 'aps' => 'APS', 'other' => 'Other'] as $value => $label)
                <button type="button" @click="method = '{{ $value }}'" :aria-pressed="method === '{{ $value }}'"
                    :class="method === '{{ $value }}' ? 'border-2 border-accent bg-accent-soft text-accent-ink' : 'border border-line-strong bg-surface text-ink'"
                    class="h-11 rounded-lg text-sm font-bold">{{ $label }}</button>
            @endforeach
        </div>
        <div x-show="method === 'other'" x-cloak class="mt-3">
            <x-input-label for="{{ $p }}_method_note" value="Specify payment method" />
            <x-text-input id="{{ $p }}_method_note" name="method_note" type="text" class="block w-full" value="{{ $isThis ? old('method_note') : '' }}" />
        </div>
        @if ($isThis)
            <x-input-error :messages="$errors->get('method')" class="mt-1.5" />
            <x-input-error :messages="$errors->get('method_note')" class="mt-1.5" />
        @endif
    </div>

    <p class="rounded-xl bg-surface-2 px-3 py-2.5 text-sm text-ink-muted"
        x-text="(due - Number(amount || 0)) > 0.004 ? 'After this payment GMD ' + (due - Number(amount || 0)).toFixed(2) + ' will still be due.' : 'This pays it in full.'"></p>

    <div class="flex items-center gap-2.5 pt-1">
        <button type="button" @click="open = false" class="h-11 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
        <button type="submit" class="flex-1 h-11 rounded-lg bg-accent text-white text-sm font-bold hover:opacity-90" x-text="'Record GMD ' + Number(amount || 0).toFixed(2)">Record payment</button>
    </div>
</form>
