{{--
    An on/off setting: a real checkbox (name=1 when on, absent when off --
    exactly what the old tick boxes sent) drawn as a switch. "model" binds it
    to an Alpine variable of the surrounding form, e.g. for a live preview.
--}}
@props(['name', 'checked' => false, 'label', 'help' => null, 'model' => null])
<label class="flex cursor-pointer items-start justify-between gap-4 rounded-2xl border border-line px-4 py-3.5 transition-colors hover:border-line-strong" data-switch="{{ $name }}">
    <span class="min-w-0">
        <span class="block text-[15px] font-bold text-ink">{{ $label }}</span>
        @if ($help)
            <span class="mt-0.5 block text-[13px] leading-relaxed text-ink-muted">{{ $help }}</span>
        @endif
    </span>
    <span class="relative mt-0.5 h-[30px] w-[52px] flex-none">
        <input type="checkbox" name="{{ $name }}" value="1" role="switch" class="peer sr-only" @checked($checked) @if ($model) x-model="{{ $model }}" @endif>
        <span class="absolute inset-0 rounded-full bg-slate-300 transition-colors peer-checked:bg-emerald-600 peer-focus-visible:ring-2 peer-focus-visible:ring-accent peer-focus-visible:ring-offset-2 dark:bg-slate-600" aria-hidden="true"></span>
        <span class="absolute left-[3px] top-[3px] h-6 w-6 rounded-full bg-white shadow transition-transform peer-checked:translate-x-[22px]" aria-hidden="true"></span>
    </span>
</label>
