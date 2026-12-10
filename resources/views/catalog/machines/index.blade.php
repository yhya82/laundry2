<x-app-layout>
    <x-slot name="header">Washing Machines</x-slot>

    @php
        $states = [
            'washing' => ['Washing', 'bg-accent-soft text-accent-ink', 'bg-accent', 'border-accent', 'one order each'],
            'idle' => ['Idle', 'bg-success-soft text-success', 'bg-success', 'border-success', 'ready for the next wash'],
            'retired' => ['Retired', 'bg-surface-2 text-ink-muted', 'bg-line-strong', 'border-line-strong', 'kept for history'],
        ];
        // Whoever was logged in when an order moved into "wash"
        // (order_status_history.changed_by), not orders.assigned_to: that's
        // the separate, optional order-ownership feature (Setting
        // order.assignment_enabled), usually off, and often unset even when
        // an order is actively being washed.
        $washEntry = fn ($order) => $order->statusHistory->where('to_status', 'wash')->sortByDesc('created_at')->first();
        $machineInfo = function ($machine) use ($washEntry) {
            $current = $machine->orders->firstWhere('status', 'wash');
            $status = ! $machine->is_active ? 'retired' : ($current ? 'washing' : 'idle');
            $last = $machine->orders->reject(fn ($o) => $current && $o->id === $current->id)->first();
            $started = $current ? $washEntry($current) : null;

            return [
                'current' => $current,
                'status' => $status,
                'washedBy' => $started?->changedBy?->name,
                'since' => ($started?->created_at ?? $current?->updated_at)?->diffForHumans(short: true, syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE),
                'startedAt' => $started?->created_at,
                'last' => $last ? ($washEntry($last)?->created_at ?? $last->created_at)->diffForHumans() : null,
            ];
        };
    @endphp

    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-ink-muted max-w-2xl">An active machine washes one order at a time. Retire a machine instead of deleting it: its history stays and it stops being offered until you turn it back on.</p>
            @can('catalog.manage')
                <button type="button" x-data @click="$dispatch('open-panel', 'machine-create')" data-add-machine class="inline-flex items-center h-10 px-4 rounded-lg bg-[#0b1e3f] text-sm font-bold text-white hover:opacity-90">+ Add machine</button>
            @endcan
        </div>

        {{-- Filter tiles: click one to show only those machines, click it again to show all. --}}
        <div data-machine-tiles class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
            @foreach ([null => ['All machines', '', 'bg-[#0b1e3f] dark:bg-ink', 'border-[#0b1e3f] dark:border-ink', 'in the shop']] + $states as $key => [$label, $pill, $bar, $ring, $sub])
                @php
                    $key = $key ?: null;
                    $on = $status === $key;
                    $count = $key ? ($counts[$key] ?? 0) : $washingMachines->count();
                @endphp
                <a href="{{ route('catalog.machines', $key && ! $on ? ['status' => $key] : []) }}" data-tile="{{ $key ?? 'all' }}" @if ($on) aria-current="true" @endif
                    class="block rounded-2xl px-3.5 py-3 bg-surface transition-shadow {{ $on ? 'border-2 shadow-md '.$ring : 'border border-line hover:shadow-sm' }}">
                    <span class="block w-7 h-1.5 rounded-full mb-2 {{ $bar }}"></span>
                    <span class="block text-xs font-bold text-ink-muted">{{ $label }}</span>
                    <span class="block text-2xl font-extrabold text-ink leading-tight">{{ $count }}</span>
                    <span class="block text-xs text-ink-muted">{{ $sub }}</span>
                </a>
            @endforeach
        </div>

        @if ($status)
            <p data-status-filter class="text-sm text-ink-muted -mt-1">
                Showing <strong class="text-ink">{{ $states[$status][0] }}</strong> only ·
                <a href="{{ route('catalog.machines') }}" class="font-bold text-accent hover:underline">Show all</a>
            </p>
        @endif

        <div data-machine-grid class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3.5">
            @forelse ($shown as $machine)
                @php
                    $info = $machineInfo($machine);
                    [$label, $pill] = $states[$info['status']];
                @endphp
                <button type="button" @click="$dispatch('open-panel', 'machine-{{ $machine->id }}')" data-machine="{{ $machine->id }}"
                    class="bg-surface border border-line rounded-2xl p-4 text-left flex flex-col gap-3 hover:shadow-md transition-shadow {{ $info['status'] === 'retired' ? 'opacity-70' : '' }}">
                    <span class="flex items-center justify-between gap-2">
                        <span class="font-extrabold text-ink truncate">{{ $machine->name }}</span>
                        <span class="inline-flex items-center text-xs font-bold px-2.5 py-0.5 rounded-full {{ $pill }}">{{ $label }}</span>
                    </span>
                    <span class="flex justify-center rounded-xl bg-surface-2 py-3">
                        <x-machine-illustration :status="$info['status']" :name="$machine->name" :size="88" />
                    </span>
                    @if ($info['current'])
                        <span data-machine-current class="block rounded-xl bg-accent-soft px-3 py-2.5 text-sm">
                            <span class="flex items-center justify-between gap-2">
                                <span class="font-mono font-bold text-accent-ink">{{ $info['current']->order_number }}</span>
                                @if ($info['since'])
                                    <span class="text-xs text-ink-muted">{{ $info['since'] }}</span>
                                @endif
                            </span>
                            <span class="block font-semibold text-ink truncate mt-0.5">{{ $info['current']->customer->full_name }}</span>
                            @if ($info['washedBy'])
                                <span class="block text-xs text-ink-muted">Started by {{ $info['washedBy'] }}</span>
                            @endif
                        </span>
                    @elseif ($info['status'] === 'idle')
                        <span class="block rounded-xl bg-success-soft px-3 py-2.5 text-sm text-success font-semibold">Free{{ $info['last'] ? ' · last wash '.$info['last'] : '' }}</span>
                    @else
                        <span class="block rounded-xl bg-surface-2 px-3 py-2.5 text-sm text-ink-muted">Not offered at the Terminal</span>
                    @endif
                </button>
            @empty
                <div class="col-span-full bg-surface border border-line rounded-2xl p-10 text-center text-ink-faint text-sm">
                    {{ $status ? 'No machines here.' : 'No washing machines yet — add one to get started.' }}
                </div>
            @endforelse
        </div>
    </div>

    @can('catalog.manage')
        <x-slide-panel name="machine-create" title="Add machine" :error-fields="['name']">
            <form method="POST" action="{{ route('catalog.machines.store') }}" class="space-y-4">
                @csrf
                <div>
                    <x-input-label for="machine_name" value="Name" />
                    <x-text-input id="machine_name" name="name" type="text" class="block w-full" value="{{ old('name') }}" placeholder="e.g. Machine 1" required autofocus />
                    <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
                </div>
                <div class="flex items-center justify-end gap-2.5">
                    <button type="button" @click="open = false" class="h-10 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
                    <button type="submit" class="h-10 px-4 rounded-lg bg-[#0b1e3f] text-sm font-bold text-white hover:opacity-90">Add machine</button>
                </div>
            </form>
        </x-slide-panel>
    @endcan

    @foreach ($washingMachines as $machine)
        @php
            $info = $machineInfo($machine);
            $current = $info['current'];
            $history = $machine->orders->reject(fn ($o) => $current && $o->id === $current->id)->take(8);
            [$label, $pill] = $states[$info['status']];
        @endphp
        <x-slide-panel name="machine-{{ $machine->id }}" title="{{ $machine->name }}">
            <div class="space-y-5" data-machine-panel="{{ $machine->id }}">
                <div class="flex items-center gap-4 rounded-2xl bg-surface-2 p-3.5">
                    <div class="flex-none">
                        <x-machine-illustration :status="$info['status']" :name="$machine->name" :size="92" />
                    </div>
                    <div>
                        <span class="inline-flex items-center text-xs font-bold px-2.5 py-0.5 rounded-full {{ $pill }}">{{ $label }}</span>
                        <p class="text-sm text-ink-muted mt-2">
                            @if ($current)
                                Busy{{ $info['since'] ? ' for '.$info['since'] : '' }}. It's offered again once this order moves to Ready.
                            @elseif ($info['status'] === 'idle')
                                Free and offered when a wash starts.
                            @else
                                Retired: not offered until you activate it again.
                            @endif
                        </p>
                    </div>
                </div>

                <section>
                    <h4 class="font-mono text-xs uppercase tracking-wide text-ink-faint mb-2">Current order</h4>
                    @if ($current)
                        <a href="{{ route('orders.show', $current) }}" class="block border-2 border-accent-soft rounded-xl px-3.5 py-3 hover:border-accent">
                            <span class="flex items-center justify-between">
                                <span class="font-mono font-bold text-accent-ink">{{ $current->order_number }}</span>
                                <span class="text-xs font-bold px-2.5 py-0.5 rounded-full bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200">In wash</span>
                            </span>
                            <span class="block font-bold text-ink mt-1">{{ $current->customer->full_name }}</span>
                            @if ($info['washedBy'])
                                <span class="block text-xs text-ink-muted mt-0.5">Started by {{ $info['washedBy'] }}{{ $info['startedAt'] ? ' · '.$info['startedAt']->format('H:i') : '' }}</span>
                            @endif
                        </a>
                    @else
                        <p class="text-sm text-ink-faint">Not currently washing anything.</p>
                    @endif
                </section>

                <section>
                    <h4 class="font-mono text-xs uppercase tracking-wide text-ink-faint mb-2">Recent washes</h4>
                    @if ($history->isNotEmpty())
                        <div class="border border-line rounded-xl overflow-hidden divide-y divide-line">
                            @foreach ($history as $order)
                                @php $by = $washEntry($order)?->changedBy?->name; @endphp
                                <a href="{{ route('orders.show', $order) }}" class="flex items-center gap-3 px-3.5 py-2.5 hover:bg-surface-2">
                                    <span class="flex-1 min-w-0">
                                        <span class="block font-mono text-sm font-bold text-ink">{{ $order->order_number }}</span>
                                        <span class="block text-xs text-ink-muted truncate">{{ $order->customer->full_name }}{{ $by ? ' · by '.$by : '' }}</span>
                                    </span>
                                    <span class="text-xs text-ink-muted whitespace-nowrap">{{ $order->created_at->diffForHumans() }}</span>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <p class="text-sm text-ink-faint">No past orders on this machine yet.</p>
                    @endif
                </section>

                @can('catalog.manage')
                    <section class="border-t border-line pt-4 space-y-3">
                        <form method="POST" action="{{ route('catalog.machines.update', $machine) }}">
                            @csrf @method('PUT')
                            <label for="machine_rename_{{ $machine->id }}" class="block text-sm font-bold text-ink mb-1.5">Name</label>
                            <span class="flex items-center gap-2">
                                <input id="machine_rename_{{ $machine->id }}" type="text" name="name" value="{{ $machine->name }}" class="flex-1 min-w-0 h-10 bg-surface border-line-strong text-ink rounded-lg shadow-sm text-sm focus:border-accent focus:ring-accent">
                                <button type="submit" class="h-10 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Rename</button>
                            </span>
                        </form>
                        <form method="POST" action="{{ route('catalog.machines.toggleActive', $machine) }}">
                            @csrf
                            <button type="submit" class="w-full h-10 rounded-lg text-sm font-bold transition-colors {{ $machine->is_active ? 'border border-red-200 dark:border-red-900 text-critical hover:bg-critical hover:text-white' : 'bg-success text-white hover:opacity-90' }}">
                                {{ $machine->is_active ? 'Retire machine' : 'Activate machine' }}
                            </button>
                        </form>
                        <p class="text-xs text-ink-muted">A retired machine keeps its history. You can turn it back on any time.</p>
                    </section>
                @endcan
            </div>
        </x-slide-panel>
    @endforeach
</x-app-layout>
