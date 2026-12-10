<x-app-layout>
    <x-slot name="header">Expenses</x-slot>

    @php
        // One colour per category, kept by id so it never shifts when another is added.
        $palette = [
            ['bg-accent', 'bg-accent-soft text-accent-ink', 'border-accent'],
            ['bg-amber-500', 'bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-200', 'border-amber-500'],
            ['bg-violet-600', 'bg-violet-50 text-violet-700 dark:bg-violet-950 dark:text-violet-200', 'border-violet-600'],
            ['bg-teal-600', 'bg-teal-50 text-teal-700 dark:bg-teal-950 dark:text-teal-200', 'border-teal-600'],
            ['bg-pink-600', 'bg-pink-50 text-pink-700 dark:bg-pink-950 dark:text-pink-200', 'border-pink-600'],
            ['bg-success', 'bg-success-soft text-success', 'border-success'],
        ];
        $tone = fn ($categoryId) => $palette[((int) $categoryId) % count($palette)];
        $money = fn ($n) => 'GMD '.number_format((float) $n, 2);
        $monthTotal = (float) $thisMonth->sum('total');
        $change = $lastMonthTotal > 0 ? round(($monthTotal - $lastMonthTotal) / $lastMonthTotal * 100) : null;
        $picked = request('category');
        $link = fn (array $change) => route('expenses.index', array_filter(array_merge([
            'category' => $picked, 'range' => $range, 'from' => $range ? null : request('from'), 'to' => $range ? null : request('to'),
        ], $change)));
        $ranges = ['month' => 'This month', 'last' => 'Last month', 'year' => 'This year'];
        $noDates = ! $range && ! request('from') && ! request('to');
    @endphp

    <div class="space-y-4">
        @can('expenses.manage')
            <div data-expense-actions class="flex flex-wrap justify-end gap-2">
                <button type="button" x-data @click="$dispatch('open-panel', 'expense-category-create')" class="inline-flex items-center h-10 px-4 rounded-lg border border-line-strong bg-surface text-sm font-bold text-ink hover:bg-surface-2">+ New category</button>
                <button type="button" x-data @click="$dispatch('open-panel', 'expense-create')" data-new-expense class="inline-flex items-center h-10 px-4 rounded-lg bg-[#0b1e3f] text-sm font-bold text-white hover:opacity-90">+ New expense</button>
            </div>
        @endcan

        {{-- This month --}}
        <div data-expense-summary class="grid grid-cols-1 lg:grid-cols-3 gap-3">
            <div class="rounded-2xl bg-[#0b1e3f] text-white px-4 py-3.5">
                <span class="block text-xs font-bold text-[#9fb0cc]">Spent this month</span>
                <span data-month-total class="block font-mono text-2xl font-extrabold tabular-nums mt-0.5">{{ $money($monthTotal) }}</span>
                <span class="block text-xs {{ $change !== null && $change > 0 ? 'text-red-300' : 'text-[#c7d2e5]' }}">
                    @if ($change === null)
                        Nothing recorded last month
                    @elseif ($change === 0.0 || $change == 0)
                        Same as last month ({{ $money($lastMonthTotal) }})
                    @else
                        {{ abs($change) }}% {{ $change > 0 ? 'more' : 'less' }} than last month ({{ $money($lastMonthTotal) }})
                    @endif
                </span>
            </div>
            <div class="lg:col-span-2 rounded-2xl bg-surface border border-line px-4 py-3.5">
                <span class="block text-xs font-bold text-ink-muted">Where it went this month</span>
                @if ($monthTotal > 0)
                    <span data-where-bar class="flex h-3 rounded-full overflow-hidden bg-surface-2 my-2.5">
                        @foreach ($categories as $category)
                            @if ($share = (float) ($thisMonth[$category->id]->total ?? 0))
                                <span class="{{ $tone($category->id)[0] }}" style="width: {{ $share / $monthTotal * 100 }}%" title="{{ $category->name }}: {{ $money($share) }}"></span>
                            @endif
                        @endforeach
                    </span>
                    <span class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-muted">
                        @foreach ($categories as $category)
                            @if ($share = (float) ($thisMonth[$category->id]->total ?? 0))
                                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm {{ $tone($category->id)[0] }}"></span>{{ $category->name }} <strong class="text-ink">{{ round($share / $monthTotal * 100) }}%</strong></span>
                            @endif
                        @endforeach
                    </span>
                @else
                    <span class="block text-sm text-ink-faint mt-2">No expenses recorded this month yet.</span>
                @endif
            </div>
        </div>

        {{-- Category tiles: the filter. --}}
        <div data-expense-tiles class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-2.5">
            @php $on = ! $picked; @endphp
            <a href="{{ $link(['category' => null]) }}" data-tile="all" @if ($on) aria-current="true" @endif
                class="block rounded-2xl px-3.5 py-3 bg-surface transition-shadow {{ $on ? 'border-2 shadow-md border-[#0b1e3f] dark:border-ink' : 'border border-line hover:shadow-sm' }}">
                <span class="block w-7 h-1.5 rounded-full mb-2 bg-[#0b1e3f] dark:bg-ink"></span>
                <span class="block text-xs font-bold text-ink-muted">All categories</span>
                <span class="block font-mono text-base font-extrabold text-ink tabular-nums">{{ $money($monthTotal) }}</span>
                <span class="block text-xs text-ink-muted">{{ (int) $thisMonth->sum('n') }} this month</span>
            </a>
            @foreach ($categories as $category)
                @php
                    $on = (string) $picked === (string) $category->id;
                    [$dot, , $ring] = $tone($category->id);
                    $row = $thisMonth[$category->id] ?? null;
                @endphp
                <a href="{{ $link(['category' => $on ? null : $category->id]) }}" data-tile="{{ $category->id }}" @if ($on) aria-current="true" @endif
                    class="block rounded-2xl px-3.5 py-3 bg-surface transition-shadow {{ $on ? 'border-2 shadow-md '.$ring : 'border border-line hover:shadow-sm' }}">
                    <span class="block w-7 h-1.5 rounded-full mb-2 {{ $dot }}"></span>
                    <span class="block text-xs font-bold text-ink-muted truncate">{{ $category->name }}</span>
                    <span class="block font-mono text-base font-extrabold text-ink tabular-nums">{{ $money($row->total ?? 0) }}</span>
                    <span class="block text-xs text-ink-muted">{{ (int) ($row->n ?? 0) }} this month</span>
                </a>
            @endforeach
        </div>

        <section aria-label="Expense list" class="bg-surface border border-line rounded-2xl overflow-hidden">
            <form method="GET" class="flex flex-wrap items-center gap-2.5 px-4 py-3.5 border-b border-line">
                @if ($picked)
                    <input type="hidden" name="category" value="{{ $picked }}">
                @endif
                <div class="flex gap-1 bg-surface-2 rounded-xl p-1" role="group" aria-label="Quick dates">
                    @foreach ($ranges as $key => $label)
                        <a href="{{ $link(['range' => $key, 'from' => null, 'to' => null]) }}" data-range="{{ $key }}"
                            class="h-8 px-3 inline-flex items-center rounded-lg text-sm font-bold {{ $range === $key ? 'bg-surface text-ink shadow-sm' : 'text-ink-muted hover:text-ink' }}">{{ $label }}</a>
                    @endforeach
                    <a href="{{ route('expenses.index', array_filter(['category' => $picked])) }}" data-range="all"
                        class="h-8 px-3 inline-flex items-center rounded-lg text-sm font-bold {{ $noDates ? 'bg-surface text-ink shadow-sm' : 'text-ink-muted hover:text-ink' }}">All time</a>
                </div>
                <label class="flex items-center gap-1.5 text-sm text-ink-muted">From
                    <input type="date" name="from" value="{{ $from }}" onchange="this.form.submit()" class="h-10 bg-surface border-line-strong rounded-lg text-sm">
                </label>
                <label class="flex items-center gap-1.5 text-sm text-ink-muted">To
                    <input type="date" name="to" value="{{ $to }}" onchange="this.form.submit()" class="h-10 bg-surface border-line-strong rounded-lg text-sm">
                </label>
                <span class="flex-1"></span>
                <span class="text-sm text-ink-muted">Showing <strong class="text-ink">{{ $picked ? ($categories->firstWhere('id', (int) $picked)?->name ?? 'All categories') : 'All categories' }}</strong> · {{ $expenses->total() }} {{ str('expense')->plural($expenses->total()) }}</span>
            </form>

            {{-- Desktop table --}}
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-sm min-w-[52rem]">
                    <thead class="bg-surface-2">
                        <tr>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Date</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Category</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Description</th>
                            <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Recorded by</th>
                            <th class="text-right font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Amount</th>
                            <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($expenses as $expense)
                            @php [$dot, $pill] = $tone($expense->expense_category_id); @endphp
                            <tr data-row="{{ $expense->id }}" class="border-t border-line hover:bg-surface-2">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="block text-[13px] font-bold text-ink">{{ $expense->expense_date->isToday() ? 'Today' : ($expense->expense_date->isYesterday() ? 'Yesterday' : $expense->expense_date->format('D j M')) }}</span>
                                    <span class="block font-mono text-[11px] text-ink-muted">{{ $expense->expense_date->format('Y-m-d') }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full {{ $pill }}"><span class="w-1.5 h-1.5 rounded-sm {{ $dot }}"></span>{{ $expense->category->name }}</span>
                                </td>
                                <td class="px-4 py-3 font-semibold text-ink">{{ $expense->description }}</td>
                                <td class="px-4 py-3 text-[13px] text-ink-muted">{{ $expense->recorder?->name ?? '—' }}</td>
                                <td class="px-4 py-3 text-right font-mono font-bold text-ink tabular-nums whitespace-nowrap">{{ $money($expense->amount) }}</td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    @can('expenses.manage')
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button" @click="$dispatch('open-panel', 'expense-edit-{{ $expense->id }}')" title="Edit" aria-label="Edit expense" class="w-9 h-9 rounded-lg border border-line-strong text-ink-muted flex items-center justify-center hover:bg-surface-2 hover:text-ink">
                                                <x-nav-icon name="edit" class="w-4 h-4" />
                                            </button>
                                            <form method="POST" action="{{ route('expenses.destroy', $expense) }}" onsubmit="return confirm('Remove this expense?')">
                                                @csrf @method('DELETE')
                                                <button type="submit" title="Delete" aria-label="Delete expense" class="w-9 h-9 rounded-lg border border-red-200 dark:border-red-900 text-critical flex items-center justify-center hover:bg-critical hover:text-white transition-colors">
                                                    <x-nav-icon name="trash" class="w-4 h-4" />
                                                </button>
                                            </form>
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-10 text-center text-ink-faint text-sm">No expenses match these filters.</td></tr>
                        @endforelse
                    </tbody>
                    @if ($expenses->isNotEmpty())
                        <tfoot>
                            <tr class="border-t border-line bg-surface-2">
                                <td colspan="4" class="px-4 py-3 font-mono text-xs font-bold uppercase tracking-wide text-ink-muted">Page total</td>
                                <td class="px-4 py-3 text-right font-mono font-bold text-ink tabular-nums">{{ $money($expenses->sum('amount')) }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>

            {{-- Phone cards --}}
            <div class="md:hidden divide-y divide-line">
                @forelse ($expenses as $expense)
                    @php [$dot, $pill] = $tone($expense->expense_category_id); @endphp
                    <div class="p-4">
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <span class="font-semibold text-ink">{{ $expense->description }}</span>
                            <span class="font-mono font-bold text-ink whitespace-nowrap">{{ $money($expense->amount) }}</span>
                        </div>
                        <div class="flex items-center justify-between text-xs text-ink-muted">
                            <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-sm {{ $dot }}"></span>{{ $expense->category->name }} · {{ $expense->expense_date->format('Y-m-d') }}</span>
                            @can('expenses.manage')
                                <span class="flex items-center gap-3">
                                    <button type="button" @click="$dispatch('open-panel', 'expense-edit-{{ $expense->id }}')" class="font-bold text-accent-ink">Edit</button>
                                    <form method="POST" action="{{ route('expenses.destroy', $expense) }}" onsubmit="return confirm('Remove this expense?')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="font-bold text-critical">Delete</button>
                                    </form>
                                </span>
                            @endcan
                        </div>
                    </div>
                @empty
                    <div class="p-10 text-center text-ink-faint text-sm">No expenses match these filters.</div>
                @endforelse
                @if ($expenses->isNotEmpty())
                    <div class="p-4 bg-surface-2 flex items-center justify-between text-sm font-bold">
                        <span class="text-ink-muted text-xs uppercase tracking-wide">Page total</span>
                        <span class="font-mono text-ink">{{ $money($expenses->sum('amount')) }}</span>
                    </div>
                @endif
            </div>

            @if ($expenses->hasPages())
                <div class="px-4 py-3 border-t border-line">{{ $expenses->links() }}</div>
            @endif
        </section>
    </div>

    @can('expenses.manage')
        <x-slide-panel name="expense-create" title="New expense" :open="$errors->hasAny(['expense_category_id', 'description', 'amount', 'expense_date']) && ! old('editing_expense_id')">
            @include('expenses._form', ['expense' => null])
        </x-slide-panel>

        @foreach ($expenses as $expense)
            <x-slide-panel name="expense-edit-{{ $expense->id }}" title="Edit expense" :open="$errors->any() && (int) old('editing_expense_id') === $expense->id">
                @include('expenses._form', ['expense' => $expense])
            </x-slide-panel>
        @endforeach

        <x-slide-panel name="expense-category-create" title="New expense category" :error-fields="['name']">
            <form method="POST" action="{{ route('expenses.categories.store') }}" class="space-y-4">
                @csrf
                <div>
                    <x-input-label for="category_name" value="Name" />
                    <x-text-input id="category_name" name="name" type="text" class="block w-full" placeholder="e.g. Utilities" required autofocus />
                    <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
                </div>
                <div class="flex items-center justify-end gap-2.5">
                    <button type="button" @click="open = false" class="h-10 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
                    <button type="submit" class="h-10 px-4 rounded-lg bg-[#0b1e3f] text-sm font-bold text-white hover:opacity-90">Add category</button>
                </div>
            </form>
        </x-slide-panel>
    @endcan
</x-app-layout>
