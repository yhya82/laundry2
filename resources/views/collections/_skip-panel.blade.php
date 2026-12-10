{{--
    The Skip pickup panel, shared by the Collections list and the
    subscription page. Needs: $collection, $combineOptions (the other
    still-scheduled pickups in its cycle), $who (customer name) and
    $line (package · visit · when).
--}}
@php
    $mine = (int) old('cancel_collection_id') === $collection->id;
    $date = $collection->scheduled_date;
    $badge = match (true) {
        $date === null => 'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-200',
        $date->isToday() => 'bg-amber-500 text-white',
        default => 'bg-accent-soft text-accent-ink',
    };
@endphp
<x-slide-panel name="cancel-{{ $collection->id }}" title="Skip pickup" :open="$errors->any() && $mine">
    <form method="POST" action="{{ route('collections.cancel', $collection) }}" data-skip-panel class="space-y-5"
        x-data="{ into: @js($mine ? (string) old('combined_into_collection_id', '') : '') }">
        @csrf
        <input type="hidden" name="cancel_collection_id" value="{{ $collection->id }}">

        <div class="flex items-center gap-3 border border-line rounded-2xl p-3.5">
            <span class="w-11 h-12 shrink-0 rounded-xl flex flex-col items-center justify-center leading-none {{ $badge }}">
                <span class="text-base font-extrabold">{{ $date?->format('d') ?? 'Any' }}</span>
                <span class="text-[10px] font-bold uppercase mt-0.5">{{ $date?->format('M') ?? 'time' }}</span>
            </span>
            <div class="min-w-0 flex-1">
                <div class="font-bold text-ink truncate">{{ $who }}</div>
                <div class="text-xs text-ink-muted">{{ $line }}</div>
            </div>
        </div>

        <fieldset class="space-y-2">
            <legend class="text-sm font-bold text-ink mb-1">Combine into another pickup</legend>
            <p class="text-xs text-ink-muted mb-2">Optional. That visit will cover both. Only pickups still scheduled in this cycle are listed.</p>
            <input type="hidden" name="combined_into_collection_id" :value="into">
            @foreach (collect([null])->concat($combineOptions) as $option)
                @php $value = $option ? (string) $option->id : ''; @endphp
                <button type="button" @click="into = @js($value)" data-combine-option="{{ $value ?: 'none' }}"
                    :class="into === @js($value) ? 'border-accent bg-accent-soft' : 'border-line bg-surface hover:bg-surface-2'"
                    class="w-full flex items-center gap-3 text-left border-2 rounded-xl px-3.5 py-2.5 transition-colors">
                    <span class="w-4 h-4 shrink-0 rounded-full border-2" :class="into === @js($value) ? 'border-[5px] border-accent' : 'border-line-strong'"></span>
                    <span>
                        <span class="block text-sm font-bold text-ink">{{ $option ? ($option->scheduled_date?->format('D j M') ?? 'Anytime pickup') : 'Don’t combine' }}</span>
                        <span class="block text-xs text-ink-muted">{{ $option ? ($option->scheduled_date ? $option->scheduled_date->diffForHumans(today()) : 'No fixed date') : 'Just skip this visit' }}</span>
                    </span>
                </button>
            @endforeach
            @if ($mine)
                <x-input-error :messages="$errors->get('combined_into_collection_id')" class="mt-1.5" />
            @endif
        </fieldset>

        <div>
            <x-input-label for="cancel_reason_{{ $collection->id }}" value="Reason" />
            <textarea id="cancel_reason_{{ $collection->id }}" name="reason" rows="3" placeholder="e.g. Customer is travelling this week" class="w-full bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-lg shadow-sm text-sm" required>{{ $mine ? old('reason') : '' }}</textarea>
            @if ($mine)
                <x-input-error :messages="$errors->get('reason')" class="mt-1.5" />
            @endif
        </div>

        <p class="text-sm text-ink-muted bg-surface-2 rounded-xl px-3.5 py-2.5"
            x-text="into === '' ? 'This pickup will be marked Cancelled. Nothing else changes.' : 'This pickup will be marked Cancelled and combined into the one you picked.'"></p>

        <div class="flex items-center justify-end gap-2.5">
            <button type="button" @click="open = false" class="h-10 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Keep pickup</button>
            <button type="submit" class="h-10 px-4 rounded-lg bg-[#0b1e3f] text-sm font-bold text-white hover:opacity-90">Skip pickup</button>
        </div>
    </form>
</x-slide-panel>
