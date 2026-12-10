{{--
    The expense form, shared by "New expense" and each row's Edit.
    Needs: $expense (null when new), $categories, $tone (category id → [dot class]).
--}}
@php
    $editing = $expense !== null;
    $mine = $editing ? (int) old('editing_expense_id') === $expense->id : ! old('editing_expense_id');
    $p = $editing ? 'exp_edit_'.$expense->id : 'exp_new';
    $value = fn ($field, $current) => $mine && old($field) !== null ? old($field) : $current;
    $category = (string) $value('expense_category_id', $expense?->expense_category_id ?? '');
    $date = $value('expense_date', $expense?->expense_date?->format('Y-m-d') ?? now()->format('Y-m-d'));
    $quickDays = [
        now()->format('Y-m-d') => 'Today',
        now()->subDay()->format('Y-m-d') => 'Yesterday',
        now()->subDays(2)->format('Y-m-d') => '2 days ago',
    ];
@endphp
<form method="POST" action="{{ $editing ? route('expenses.update', $expense) : route('expenses.store') }}" class="space-y-5" data-expense-form
    x-data="{ category: @js($category), date: @js($date) }">
    @csrf
    @if ($editing)
        @method('PUT')
        <input type="hidden" name="editing_expense_id" value="{{ $expense->id }}">
    @endif

    <fieldset>
        <legend class="text-sm font-bold text-ink mb-2">Category</legend>
        <input type="hidden" name="expense_category_id" :value="category">
        <div class="grid grid-cols-2 gap-2">
            @foreach ($categories as $option)
                <button type="button" @click="category = @js((string) $option->id)" data-category-option="{{ $option->id }}"
                    :class="category === @js((string) $option->id) ? 'border-accent bg-accent-soft' : 'border-line bg-surface hover:bg-surface-2'"
                    class="flex items-center gap-2.5 text-left border-2 rounded-xl px-3 py-2.5 transition-colors">
                    <span class="w-2.5 h-2.5 rounded-sm flex-none {{ $tone($option->id)[0] }}"></span>
                    <span class="text-sm font-bold text-ink truncate">{{ $option->name }}</span>
                </button>
            @endforeach
            <button type="button" @click="$dispatch('open-panel', 'expense-category-create')" class="flex items-center justify-center border-2 border-dashed border-line-strong rounded-xl px-3 py-2.5 text-sm font-bold text-ink-muted hover:border-accent hover:text-accent-ink">+ New category</button>
        </div>
        @if ($mine)
            <x-input-error :messages="$errors->get('expense_category_id')" class="mt-1.5" />
        @endif
    </fieldset>

    <div>
        <x-input-label for="{{ $p }}_description" value="What was it for?" />
        <x-text-input id="{{ $p }}_description" name="description" type="text" class="block w-full" value="{{ $value('description', $expense?->description ?? '') }}" required />
        @if ($mine)
            <x-input-error :messages="$errors->get('description')" class="mt-1.5" />
        @endif
    </div>

    <div>
        <x-input-label for="{{ $p }}_amount" value="Amount" />
        <label class="flex items-center h-14 rounded-xl border border-line-strong bg-surface px-3.5 focus-within:border-accent focus-within:ring-1 focus-within:ring-accent">
            <span class="font-mono font-bold text-ink-muted mr-2.5">GMD</span>
            <input id="{{ $p }}_amount" name="amount" type="number" step="0.01" min="0.01" value="{{ $value('amount', $expense?->amount ?? '') }}" required
                class="flex-1 min-w-0 border-0 bg-transparent p-0 font-mono text-2xl font-extrabold text-ink focus:ring-0">
        </label>
        @if ($mine)
            <x-input-error :messages="$errors->get('amount')" class="mt-1.5" />
        @endif
    </div>

    <div>
        <x-input-label for="{{ $p }}_date" value="Date" />
        <div class="flex flex-wrap gap-2">
            @foreach ($quickDays as $day => $label)
                <button type="button" @click="date = @js($day)"
                    :class="date === @js($day) ? 'border-accent bg-accent-soft text-accent-ink' : 'border-line text-ink hover:bg-surface-2'"
                    class="h-10 px-3.5 rounded-lg border-2 text-sm font-bold transition-colors">{{ $label }}</button>
            @endforeach
            <input id="{{ $p }}_date" name="expense_date" type="date" x-model="date" required
                class="h-10 bg-surface border-line-strong text-ink rounded-lg text-sm focus:border-accent focus:ring-accent">
        </div>
        @if ($mine)
            <x-input-error :messages="$errors->get('expense_date')" class="mt-1.5" />
        @endif
    </div>

    <div class="flex items-center justify-end gap-2.5">
        <button type="button" @click="open = false" class="h-10 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
        <button type="submit" class="h-10 px-4 rounded-lg bg-[#0b1e3f] text-sm font-bold text-white hover:opacity-90">{{ $editing ? 'Save changes' : 'Add expense' }}</button>
    </div>
</form>
