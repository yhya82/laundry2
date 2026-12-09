<x-app-layout>
    <x-slot name="header">New Order — Laundry Terminal</x-slot>
    <x-slot name="headerActions">
        <a href="{{ route('orders.index') }}" wire:navigate class="inline-flex items-center gap-2 h-9 px-3 rounded-lg border border-white/40 text-sm font-semibold text-white hover:bg-white/15 transition-colors">
            <x-nav-icon name="clipboard" class="w-4 h-4 text-amber-400" />
            All Orders
        </a>
        {{-- Opens the terminal's full-screen Services & packages list. --}}
        <button type="button" x-data x-on:click="$dispatch('open-services')" data-services-button class="inline-flex items-center gap-2 h-9 px-3 rounded-lg border border-white/40 text-sm font-semibold text-white hover:bg-white/15 transition-colors">
            <x-nav-icon name="box" class="w-4 h-4 text-amber-400" />
            Services &amp; packages
        </button>
    </x-slot>

    <livewire:laundry-terminal :customer-id="$customerId" :force-walk-in="$forceWalkIn" />
</x-app-layout>
