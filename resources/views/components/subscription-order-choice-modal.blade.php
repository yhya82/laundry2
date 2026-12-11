@props(['customer', 'cycleState', 'live' => false, 'subscription' => null, 'packages' => null, 'hasOutstandingBalance' => false])

@php
    // Renew is only offered when the customer owes nothing -- renew()
    // refuses it server-side otherwise.
    $canRenew = $cycleState === 'exhausted' && $subscription && ! $hasOutstandingBalance && Auth::user()->can('subscriptions.manage');
    $option = 'flex w-full items-center gap-3 rounded-2xl border-2 bg-surface p-3.5 text-left transition-colors';
    $iconBox = 'flex h-11 w-11 flex-none items-center justify-center rounded-xl';
    $chevron = '<svg class="h-[18px] w-[18px] flex-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>';
@endphp

<div
    x-data="{ open: {{ $live ? 'true' : 'false' }} }"
    x-on:open-panel.window="$event.detail === 'new-order-choice' && (open = true)"
    x-on:close-panel.window="$event.detail === 'new-order-choice' && (open = false)"
    x-on:keydown.escape.window="open = false"
>
    <div x-show="open" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-[#0b1e3f]/50 p-4 backdrop-blur-sm" x-transition.opacity @click.self="open = false">
        <div role="dialog" aria-modal="true" aria-label="Create order" class="w-full max-w-[440px] overflow-hidden rounded-2xl bg-surface shadow-2xl" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100">
            <div class="flex items-center justify-between gap-3 bg-[#0b1e3f] px-5 py-4 text-white">
                <h3 class="truncate text-base font-extrabold">New order for {{ $customer->full_name }}</h3>
                <button type="button" @click="open = false" class="flex h-8 w-8 flex-none items-center justify-center rounded-lg bg-white/10 hover:bg-white/20" aria-label="Close">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
            </div>

            <div class="grid gap-2.5 px-4 py-4">
                @if ($cycleState === 'exhausted')
                    <div class="flex items-center gap-2 rounded-xl bg-amber-50 px-3 py-2 text-[13px] font-bold text-amber-800 dark:bg-amber-500/15 dark:text-amber-200"><span class="h-2 w-2 rounded-full bg-amber-500"></span>Cycle finished</div>
                @else
                    <div class="flex items-center gap-2 rounded-xl bg-success-soft px-3 py-2 text-[13px] font-bold text-success"><span class="h-2 w-2 rounded-full bg-success"></span>Cycle running</div>
                @endif

                @if ($cycleState === 'open')
                    @if ($live)
                        <button type="button" wire:click="useExistingSubscription" class="{{ $option }} border-[#0b1e3f] text-ink dark:border-accent">
                            <span class="{{ $iconBox }} bg-success-soft text-success"><x-nav-icon name="repeat" class="h-5 w-5" /></span>
                            <span class="flex-1 text-base font-extrabold">Use Subscription</span>
                            {!! $chevron !!}
                        </button>
                    @else
                        <a href="{{ route('orders.create', ['customer' => $customer->id]) }}" class="{{ $option }} border-[#0b1e3f] text-ink dark:border-accent">
                            <span class="{{ $iconBox }} bg-success-soft text-success"><x-nav-icon name="repeat" class="h-5 w-5" /></span>
                            <span class="flex-1 text-base font-extrabold">Use Subscription</span>
                            {!! $chevron !!}
                        </a>
                    @endif
                @elseif ($hasOutstandingBalance && Auth::user()->can('subscriptions.manage'))
                    <x-renew-blocked-notice :customer="$customer" />
                @elseif ($canRenew)
                    {{-- In the Terminal ($live) Renew opens the same slide-over as a new
                         subscription (openRenewal); elsewhere, the renew pop-up. --}}
                    <button type="button"
                        @if ($live) wire:click="openRenewal" @click="open = false" @else @click="open = false; $dispatch('open-panel', 'renew-cycle-choice-{{ $subscription->id }}')" @endif
                        data-renew-button
                        class="{{ $option }} border-[#0b1e3f] text-ink dark:border-accent">
                        <span class="{{ $iconBox }} bg-success-soft text-success"><x-nav-icon name="repeat" class="h-5 w-5" /></span>
                        <span class="flex-1 text-base font-extrabold">Renew</span>
                        {!! $chevron !!}
                    </button>
                @endif

                @if ($live)
                    <button type="button" wire:click="$set('forceWalkIn', true)" class="{{ $option }} border-line text-ink hover:border-line-strong">
                        <span class="{{ $iconBox }} bg-accent-soft text-accent-ink"><x-nav-icon name="clipboard" class="h-5 w-5" /></span>
                        <span class="flex-1 text-base font-extrabold">Walk-in Order</span>
                        <span class="text-ink-muted">{!! $chevron !!}</span>
                    </button>
                @else
                    <a href="{{ route('orders.create', ['customer' => $customer->id, 'mode' => 'walk_in']) }}" class="{{ $option }} border-line text-ink hover:border-line-strong">
                        <span class="{{ $iconBox }} bg-accent-soft text-accent-ink"><x-nav-icon name="clipboard" class="h-5 w-5" /></span>
                        <span class="flex-1 text-base font-extrabold">Walk-in Order</span>
                        <span class="text-ink-muted">{!! $chevron !!}</span>
                    </a>
                @endif
            </div>
        </div>
    </div>
</div>

@if ($canRenew && ! $live)
    {{-- (Not in the Terminal: there Renew uses the subscription slide-over.)
         Deliberately a sibling of (not nested inside) the choice modal above --
         nested inside it, the Renew button's "open = false" (closing the
         choice modal) would apply display:none to that whole subtree and hide
         this modal's markup right along with it, even though its own local
         `open` had just flipped true from the same click. A distinct panel
         name -- not the default "renew-cycle-{id}" -- avoids colliding with
         another renew-cycle-modal instance already on the same page (the
         customer profile's Current Cycle card renders its own for the same
         subscription). --}}
    <x-renew-cycle-modal :subscription="$subscription" :packages="$packages" name="renew-cycle-choice-{{ $subscription->id }}" :redirect-to-terminal="$live" />
@endif
