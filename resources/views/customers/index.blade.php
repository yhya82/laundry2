<x-app-layout>
    <x-slot name="header">Customers</x-slot>

    {{-- Why a delete was refused (still owes money / live subscription). --}}
    @error('customer')
        <div class="mb-4 flex items-start gap-2.5 rounded-xl border border-critical bg-critical-soft px-4 py-3" role="alert">
            <x-nav-icon name="alert" class="w-5 h-5 flex-none text-critical" />
            <p class="text-sm text-critical">{{ $message }}</p>
        </div>
    @enderror

    @php
        // Filter tiles: each links to the list filtered (keeps search + sort).
        $tileDefs = [
            null => ['All customers', $tiles['all'], '+'.$tiles['newThisMonth'].' this month', 'people', 'bg-accent-soft text-accent-ink', 'border-accent'],
            'walk_in' => ['Walk-in', $tiles['walk_in'], 'pay per order', 'user', 'bg-pill-bg text-pill-ink', 'border-ink-muted'],
            'subscription' => ['Subscription', $tiles['subscription'], $tiles['onActivePlan'].' on an active plan', 'repeat', 'bg-accent-soft text-accent-ink', 'border-accent'],
            'owes' => ['Owe money', $tiles['owes'], 'GMD '.number_format($tiles['owedTotal'], 2).' in total', 'wallet', 'bg-critical text-white', 'border-critical'],
        ];
        $avatarColours = ['bg-accent', 'bg-success', 'bg-amber-600', 'bg-[#0b1e3f]', 'bg-violet-600'];
        $initials = fn (string $name) => Str::upper(collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($p) => Str::substr($p, 0, 1))->implode(''));
        $sortValue = $sort === 'owes' ? 'owes' : ($sort === 'created_at' ? 'newest' : 'name');
    @endphp

    {{-- Filter tiles --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5" data-customer-tiles>
        @foreach ($tileDefs as $key => [$label, $value, $sub, $icon, $iconClass, $onBorder])
            @php
                $on = $type === ($key ?: null);
                $red = $key === 'owes';
            @endphp
            <a href="{{ request()->fullUrlWithQuery(['type' => $key ?: null, 'page' => null]) }}"
               @if ($on) aria-current="true" @endif
               class="flex items-center gap-3 rounded-2xl px-4 py-3.5 shadow-sm min-w-0 transition-colors {{ $red ? 'bg-red-50 dark:bg-critical-soft' : 'bg-surface' }} {{ $on ? 'border-2 '.$onBorder : 'border '.($red ? 'border-red-200 dark:border-critical' : 'border-line').' hover:border-line-strong' }}">
                <span class="w-[42px] h-[42px] rounded-xl flex items-center justify-center flex-none {{ $iconClass }}"><x-nav-icon :name="$icon" class="w-5 h-5" /></span>
                <span class="min-w-0">
                    <span class="block text-xs font-bold {{ $red ? 'text-critical' : 'text-ink-muted' }}">{{ $label }}</span>
                    <span class="block text-[22px] leading-tight font-extrabold tabular-nums {{ $red ? 'text-critical' : 'text-ink' }}">{{ $value }}</span>
                    <span class="block text-xs text-ink-muted truncate">{{ $sub }}</span>
                </span>
            </a>
        @endforeach
    </div>

    <section aria-label="Customer list" class="bg-surface border border-line rounded-2xl shadow-sm overflow-hidden">
        {{-- Toolbar: search, sort, actions --}}
        <form method="GET" class="flex flex-wrap items-center gap-2.5 px-4 py-3.5 border-b border-line">
            @if ($type)
                <input type="hidden" name="type" value="{{ $type }}">
            @endif
            <label class="relative flex-[1_1_26rem] min-w-0">
                <span class="sr-only">Search customers</span>
                <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-ink-faint" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                <input
                    type="search"
                    name="q"
                    value="{{ request('q') }}"
                    placeholder="Search by name or phone…"
                    class="w-full h-10 pl-9 bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-lg shadow-sm text-sm"
                >
            </label>
            <label class="flex items-center gap-2 text-[13px] text-ink-muted">
                Sort
                <select name="sort" onchange="this.form.direction.value = this.selectedOptions[0].dataset.direction; this.form.submit()" class="h-10 bg-surface border-line-strong text-ink rounded-lg shadow-sm text-[13px] font-semibold focus:border-accent focus:ring-accent">
                    <option value="full_name" data-direction="asc" @selected($sortValue === 'name')>Name A–Z</option>
                    <option value="created_at" data-direction="desc" @selected($sortValue === 'newest')>Newest first</option>
                    <option value="owes" data-direction="desc" @selected($sortValue === 'owes')>Owes most</option>
                </select>
                <input type="hidden" name="direction" value="{{ $direction }}">
            </label>
            <x-terminal-button size="md" />
            @can('customers.manage')
                <x-panel-trigger panel="customer-create">+ New customer</x-panel-trigger>
            @endcan
            @if (in_array($type, ['walk_in', 'subscription', 'owes'], true))
                <p class="basis-full text-xs text-ink-muted" data-type-filter>
                    Showing {{ ['subscription' => 'subscription customers', 'walk_in' => 'walk-in customers', 'owes' => 'customers who owe money'][$type] }} only ·
                    <a href="{{ request()->fullUrlWithoutQuery(['type', 'page']) }}" class="font-semibold text-accent-ink hover:underline">Show all</a>
                </p>
            @endif
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-sm min-w-[860px]">
                <thead class="bg-surface-2">
                    <tr>
                        <th class="text-left font-mono text-[11px] uppercase tracking-wide text-ink-muted px-4 py-3">Customer</th>
                        <th class="text-left font-mono text-[11px] uppercase tracking-wide text-ink-muted px-4 py-3">Type</th>
                        <th class="text-right font-mono text-[11px] uppercase tracking-wide text-ink-muted px-4 py-3">Balance</th>
                        <th class="text-right font-mono text-[11px] uppercase tracking-wide text-ink-muted px-4 py-3">Store credit</th>
                        <th class="text-left font-mono text-[11px] uppercase tracking-wide text-ink-muted px-4 py-3">Added</th>
                        <th class="text-right font-mono text-[11px] uppercase tracking-wide text-ink-muted px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($customers as $customer)
                        @php $owes = (float) ($debtors[$customer->id] ?? 0); @endphp
                        <tr class="border-t border-line {{ $owes > 0 ? 'bg-red-50 hover:bg-red-100 dark:bg-critical-soft' : 'hover:bg-surface-2' }}">
                            <td class="px-4 py-3">
                                <a href="{{ route('customers.show', $customer) }}" class="flex items-center gap-3 group">
                                    <span class="w-[38px] h-[38px] rounded-full text-white flex items-center justify-center text-[13px] font-extrabold flex-none {{ $avatarColours[$customer->id % count($avatarColours)] }}" aria-hidden="true">{{ $initials($customer->full_name) }}</span>
                                    <span class="min-w-0">
                                        <span class="block font-extrabold text-ink group-hover:text-accent-ink truncate">{{ $customer->full_name }}</span>
                                        <span class="block font-mono text-xs text-ink-muted">{{ str_replace('+220', '+220 ', $customer->phone) }}</span>
                                    </span>
                                </a>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center text-xs font-bold px-2.5 py-1 rounded-full {{ $customer->customer_type === 'subscription' ? 'bg-accent-soft text-accent-ink' : 'bg-pill-bg text-pill-ink' }}">
                                    {{ $customer->customer_type === 'subscription' ? 'Subscription' : 'Walk-in' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right font-mono font-bold tabular-nums {{ $owes > 0 ? 'text-critical' : 'text-ink-faint' }}" data-balance>
                                {{ $owes > 0 ? 'GMD '.number_format($owes, 2) : '—' }}
                            </td>
                            <td class="px-4 py-3 text-right font-mono font-bold tabular-nums {{ $customer->store_credit_balance > 0 ? 'text-amber-700' : 'text-ink-faint' }}">
                                {{ $customer->store_credit_balance > 0 ? 'GMD '.number_format($customer->store_credit_balance, 2) : '—' }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-ink-muted whitespace-nowrap">{{ $customer->created_at->format('M j, Y') }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-1.5">
                                    @if ($owes > 0)
                                        @can('payments.manage')
                                            <button type="button" onclick="Livewire.dispatch('open-collect', { customerId: {{ $customer->id }} })" data-row-collect class="h-9 px-3 rounded-lg bg-critical-soft text-critical text-xs font-bold hover:bg-critical hover:text-white transition-colors">Collect</button>
                                        @endcan
                                    @endif
                                    @can('terminal.use')
                                        <a href="{{ route('orders.create', ['customer' => $customer->id]) }}" title="Create order" aria-label="Create order for {{ $customer->full_name }}" class="w-9 h-9 rounded-lg bg-accent-soft text-accent-ink flex items-center justify-center hover:opacity-80">
                                            <x-nav-icon name="clipboard" class="w-4 h-4" />
                                        </a>
                                    @endcan
                                    @can('customers.manage')
                                        <button type="button" @click="$dispatch('open-panel', 'customer-edit-{{ $customer->id }}')" title="Edit" aria-label="Edit {{ $customer->full_name }}" class="w-9 h-9 rounded-lg bg-accent text-white flex items-center justify-center hover:opacity-90">
                                            <x-nav-icon name="edit" class="w-4 h-4" />
                                        </button>
                                        <form method="POST" action="{{ route('customers.destroy', $customer) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Delete '.$customer->full_name.'? This can be restored later if needed.') }})">
                                            @csrf @method('DELETE')
                                            <button type="submit" title="Delete" aria-label="Delete {{ $customer->full_name }}" class="w-9 h-9 rounded-lg bg-critical-soft text-critical flex items-center justify-center hover:bg-critical hover:text-white transition-colors">
                                                <x-nav-icon name="trash" class="w-4 h-4" />
                                            </button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-ink-muted text-sm">
                                {{ request('q') ? 'No customers match "'.request('q').'".' : ($type ? 'No customers here.' : 'No customers yet.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($customers->total() > 0)
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-t border-line text-[13px] text-ink-muted">
                <span>Showing {{ $customers->firstItem() }}–{{ $customers->lastItem() }} of {{ $customers->total() }} customers</span>
                @if ($customers->hasPages())
                    <div>{{ $customers->onEachSide(1)->links() }}</div>
                @endif
            </div>
        @endif
    </section>

    @can('payments.manage')
        <livewire:dashboard-collect :bare="true" />
    @endcan

    @can('customers.manage')
        <x-slide-panel name="customer-create" title="New customer" wide :error-fields="['full_name', 'phone', 'email', 'customer_type', 'address', 'notes']">
            <form method="POST" action="{{ route('customers.store') }}">
                @include('customers._form', ['panel' => true, 'customer' => null])
            </form>
        </x-slide-panel>

        @foreach ($customers as $customer)
            <x-slide-panel name="customer-edit-{{ $customer->id }}" title="Edit {{ $customer->full_name }}" wide :open="$errors->any() && old('editing_customer_id') == $customer->id">
                <form method="POST" action="{{ route('customers.update', $customer) }}">
                    @method('PUT')
                    <input type="hidden" name="editing_customer_id" value="{{ $customer->id }}">
                    @include('customers._form', ['panel' => true, 'owes' => (float) ($debtors[$customer->id] ?? 0)])
                </form>
            </x-slide-panel>
        @endforeach
    @endcan
</x-app-layout>
