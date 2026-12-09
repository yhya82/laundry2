@csrf

@php
    // Create vs edit: $customer is null (or unset) when creating.
    $editing = isset($customer) && $customer;
    $typeValue = old('customer_type', $customer->customer_type ?? 'walk_in');
    $section = 'flex items-center gap-2 text-xs font-extrabold uppercase tracking-wider text-ink-muted';
    $types = [
        'walk_in' => ['Walk-in', 'Pays for each order'],
        'subscription' => ['Subscription', 'Monthly plan with pickups'],
    ];
@endphp

<div class="flex flex-col gap-5" x-data="{ type: @js($typeValue) }" data-customer-form>
    @if ($editing)
        {{-- Who you're editing, at a glance --}}
        <div class="flex flex-wrap gap-x-2 gap-y-1 px-3 py-2.5 rounded-lg bg-surface-2 text-[13px] text-ink-muted">
            <span>Customer since {{ $customer->created_at->format('M j, Y') }}</span>
            <span aria-hidden="true">·</span>
            <span>Store credit <strong class="font-mono text-ink">GMD {{ number_format($customer->store_credit_balance, 2) }}</strong></span>
            @if (($owes ?? 0) > 0)
                <span aria-hidden="true">·</span>
                <span class="text-critical">Owes <strong class="font-mono">GMD {{ number_format($owes, 2) }}</strong></span>
            @endif
        </div>
    @endif

    {{-- Who they are --}}
    <div class="{{ $section }}">Who they are <span class="flex-1 h-px bg-line"></span></div>
    <div>
        <x-input-label for="full_name" value="Full name" />
        <x-text-input id="full_name" name="full_name" type="text" class="block w-full h-11" value="{{ old('full_name', $customer->full_name ?? '') }}" required autofocus />
        <x-input-error :messages="$errors->get('full_name')" class="mt-1.5" />
    </div>
    <div>
        <x-input-label for="phone" value="Phone" />
        <div class="flex">
            <span class="inline-flex items-center px-3 rounded-l-lg border border-r-0 border-line-strong bg-surface-2 font-mono text-sm text-ink-muted">+220</span>
            <x-text-input id="phone" name="phone" type="tel" inputmode="numeric" class="block w-full h-11 !rounded-l-none font-mono" value="{{ Str::replaceFirst('+220', '', old('phone', $customer->phone ?? '')) }}" placeholder="835190199" required />
        </div>
        @unless ($editing)
            <p class="mt-1.5 text-xs text-ink-muted">Old 7-digit numbers are turned into the new 9-digit form when saved.</p>
        @endunless
        <x-input-error :messages="$errors->get('phone')" class="mt-1.5" />
    </div>

    {{-- Service they need --}}
    <div class="{{ $section }}">Service they need <span class="flex-1 h-px bg-line"></span></div>
    <fieldset>
        <legend class="sr-only">Customer type</legend>
        <div class="grid grid-cols-2 gap-2.5">
            @foreach ($types as $value => [$label, $hint])
                <label class="relative flex flex-col min-h-[4.5rem] pl-11 pr-3 py-3 rounded-xl border cursor-pointer transition-colors has-[:checked]:border-2 has-[:checked]:border-accent has-[:checked]:bg-accent-soft border-line-strong hover:border-accent has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
                    <input type="radio" name="customer_type" value="{{ $value }}" x-model="type" @checked($typeValue === $value) class="absolute left-3.5 top-4 w-[18px] h-[18px] text-accent border-line-strong focus:ring-accent">
                    <span class="text-[15px] font-extrabold text-ink">{{ $label }}</span>
                    <span class="text-xs text-ink-muted mt-0.5">{{ $hint }}</span>
                </label>
            @endforeach
        </div>
        <x-input-error :messages="$errors->get('customer_type')" class="mt-1.5" />
    </fieldset>
    <p x-show="type === 'subscription'" x-cloak class="-mt-2 px-3 py-2.5 rounded-lg bg-accent-soft text-accent-ink text-[13px]">
        {{ $editing ? 'Their plan is managed on the profile, not here.' : "Next you'll pick their plan and first pickup." }}
    </p>

    {{-- Extra details --}}
    <div class="{{ $section }}">Extra details <span class="font-semibold normal-case tracking-normal">(optional)</span><span class="flex-1 h-px bg-line"></span></div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" name="email" type="email" class="block w-full h-11" value="{{ old('email', $customer->email ?? '') }}" placeholder="name@example.com" />
            <x-input-error :messages="$errors->get('email')" class="mt-1.5" />
        </div>
        <div>
            <x-input-label for="address" value="Address" />
            <x-text-input id="address" name="address" type="text" class="block w-full h-11" value="{{ old('address', $customer->address ?? '') }}" placeholder="Area, street" />
            <x-input-error :messages="$errors->get('address')" class="mt-1.5" />
        </div>
    </div>
    <div>
        <x-input-label for="notes" value="Notes" />
        <textarea id="notes" name="notes" rows="3" placeholder="e.g. Prefers pickups after 4pm" class="block w-full bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-lg shadow-sm text-sm">{{ old('notes', $customer->notes ?? '') }}</textarea>
        <x-input-error :messages="$errors->get('notes')" class="mt-1.5" />
    </div>

    @unless ($editing)
        @can('terminal.use')
            {{-- CustomerController::store() sends them on to an order, or to
                 subscription set-up for a subscription customer. --}}
            <label class="flex items-center gap-2.5 min-h-[2.75rem] px-3 rounded-lg bg-surface-2 text-sm font-semibold text-ink cursor-pointer">
                <input type="checkbox" name="start_order" value="1" @checked(old('start_order')) class="w-5 h-5 rounded border-line-strong text-accent focus:ring-accent">
                <span x-text="type === 'subscription' ? 'Set up their subscription right after' : 'Start an order right after'">Start an order right after</span>
            </label>
        @endcan
    @endunless
</div>

<div class="flex items-center gap-3 mt-6 pt-4 border-t border-line">
    @if (! empty($panel))
        <button type="button" @click="open = false" class="h-11 px-4 rounded-lg border border-line-strong bg-surface text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
    @else
        <a href="{{ $editing ? route('customers.show', $customer) : route('customers.index') }}" class="inline-flex items-center h-11 px-4 rounded-lg border border-line-strong bg-surface text-sm font-bold text-ink hover:bg-surface-2">Cancel</a>
    @endif
    <span class="flex-1"></span>
    <x-primary-button class="h-11">{{ $editing ? 'Save changes' : 'Create customer' }}</x-primary-button>
</div>
