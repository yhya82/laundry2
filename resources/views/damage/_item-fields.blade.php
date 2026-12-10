{{--
    "Which item" + "How many" for a damage report. The item is picked from
    the order's line items; the count has − / + buttons and can't go past
    the pieces of that item still free to report (StoreDamageRecordRequest
    checks the same). An order with no line items keeps a free-text item.

    Expects: $order, $p (id prefix).
--}}
@php
    $damageItems = $order->damageItemQuantities();
    $oldItem = old('item_description');
    $startItem = array_key_exists((string) $oldItem, $damageItems) ? $oldItem : '';
@endphp

@if ($damageItems !== [])
    <div
        class="grid grid-cols-1 sm:grid-cols-[1fr_auto] gap-3 items-start"
        x-data="{
            items: {{ Js::from($damageItems) }},
            item: {{ Js::from($startItem) }},
            qty: {{ Js::from(max(1, (int) old('quantity', 1))) }},
            get max() { return this.item ? this.items[this.item].available : 1; },
            set(n) { this.qty = Math.min(Math.max(1, n || 1), Math.max(1, this.max)); },
        }"
        x-effect="set(qty)"
    >
        <div>
            <x-input-label for="{{ $p }}_item_description" value="Which item" />
            <select id="{{ $p }}_item_description" name="item_description" x-model="item" data-damage-item class="block w-full h-11 bg-surface border-line-strong text-ink rounded-lg shadow-sm text-sm focus:border-accent focus:ring-accent" required>
                <option value="">Pick an item on this order…</option>
                @foreach ($damageItems as $name => ['total' => $total, 'available' => $available])
                    <option value="{{ $name }}" @selected($startItem === $name) @disabled($available === 0)>{{ $name }} × {{ $total }}{{ $available === 0 ? ' — all reported' : ($available < $total ? ' — '.$available.' left to report' : '') }}</option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('item_description')" class="mt-1.5" />
        </div>

        <div>
            <x-input-label for="{{ $p }}_quantity" value="How many" />
            <div class="flex items-center h-11 rounded-lg border border-line-strong bg-surface overflow-hidden" data-damage-qty>
                <button type="button" @click="set(qty - 1)" :disabled="qty <= 1" aria-label="One fewer" class="w-11 h-full flex items-center justify-center text-ink hover:bg-surface-2 disabled:text-ink-faint disabled:hover:bg-transparent">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>
                </button>
                <input id="{{ $p }}_quantity" name="quantity" type="number" min="1" :max="max" x-model.number="qty" @change="set(qty)"
                    class="w-14 h-full border-0 border-x border-line text-center font-mono font-bold text-ink focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                <button type="button" @click="set(qty + 1)" :disabled="qty >= max" aria-label="One more" class="w-11 h-full flex items-center justify-center text-ink hover:bg-surface-2 disabled:text-ink-faint disabled:hover:bg-transparent">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                </button>
            </div>
        </div>

        <p class="sm:col-span-2 -mt-1.5 text-xs text-ink-muted" x-show="item" x-cloak>
            Up to <strong class="text-ink" x-text="max"></strong> <span x-text="item"></span> can be reported on this order.
        </p>
        <p class="sm:col-span-2 -mt-1.5 text-xs text-ink-muted" x-show="! item">Only the items on this order's line items.</p>
        <x-input-error :messages="$errors->get('quantity')" class="sm:col-span-2 -mt-1.5" />
    </div>
@else
    <div>
        <x-input-label for="{{ $p }}_item_description" value="Which item" />
        <x-text-input id="{{ $p }}_item_description" name="item_description" type="text" class="block w-full" value="{{ old('item_description') }}" placeholder="e.g. Blue kaftan" required />
        <x-input-error :messages="$errors->get('item_description')" class="mt-1.5" />
    </div>
@endif
