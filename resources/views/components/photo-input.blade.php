{{--
    A photo field that shows what you picked straight away: a preview, the
    file name and size, and a clear "ready" or error state before Save. The
    browser checks type, size and dimensions with the same limits as
    StoreClothingItemRequest; a bad file is cleared so it's never sent. The
    server still checks everything on save.

    Props: id, name (default "image"), current (URL of the existing photo, or
    null), messages (server-side errors for this field).
--}}
@props(['id', 'name' => 'image', 'current' => null, 'messages' => []])

<div
    x-data="{
        current: @js($current),
        preview: @js($current),
        fileName: '',
        fileSize: '',
        error: '',
        checking: false,
        types: ['image/jpeg', 'image/png', 'image/webp'],
        maxBytes: 4 * 1024 * 1024,
        pick(event) {
            const file = event.target.files[0];
            this.error = '';
            if (! file) { this.reset(); return; }

            if (! this.types.includes(file.type)) {
                return this.fail('That file isn\'t a JPG, PNG or WebP photo.');
            }
            if (file.size > this.maxBytes) {
                return this.fail('That photo is ' + this.human(file.size) + '. Use one under 4 MB.');
            }

            const url = URL.createObjectURL(file);
            const img = new Image();
            this.checking = true;
            img.onload = () => {
                this.checking = false;
                if (img.width < 50 || img.height < 50 || img.width > 6000 || img.height > 6000) {
                    URL.revokeObjectURL(url);
                    return this.fail('The photo must be between 50 and 6000 pixels wide and tall (this one is ' + img.width + '×' + img.height + ').');
                }
                this.preview = url;
                this.fileName = file.name;
                this.fileSize = this.human(file.size) + ' · ' + img.width + '×' + img.height;
            };
            img.onerror = () => { this.checking = false; this.fail('That file couldn\'t be read as an image.'); };
            img.src = url;
        },
        fail(message) {
            this.error = message;
            this.$refs.input.value = '';
            this.preview = this.current;
            this.fileName = '';
            this.fileSize = '';
        },
        reset() {
            this.$refs.input.value = '';
            this.preview = this.current;
            this.fileName = '';
            this.fileSize = '';
            this.error = '';
        },
        human(bytes) {
            return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
        },
    }"
    {{ $attributes->merge(['class' => 'space-y-1.5']) }}
>
    <div class="flex items-center gap-3 rounded-xl border border-dashed p-3 transition-colors"
        :class="error ? 'border-critical bg-critical-soft' : (fileName ? 'border-emerald-500 bg-emerald-500/10' :'border-line-strong bg-surface-2')">
        {{-- Preview (or a placeholder) --}}
        <div class="w-16 h-16 rounded-lg bg-surface ring-1 ring-line flex-none overflow-hidden flex items-center justify-center">
            <template x-if="preview">
                <img :src="preview" alt="Photo preview" class="w-full h-full object-cover">
            </template>
            <template x-if="! preview">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-ink-faint" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" /></svg>
            </template>
        </div>

        <div class="flex-1 min-w-0">
            {{-- Status line --}}
            <template x-if="checking">
                <p class="text-sm text-ink-muted">Checking photo…</p>
            </template>
            <template x-if="! checking && fileName">
                <div>
                    <p class="text-sm font-medium text-emerald-600 flex items-center gap-1">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                        Photo ready
                    </p>
                    <p class="text-xs text-ink truncate" x-text="fileName"></p>
                    <p class="text-xs text-ink-faint" x-text="fileSize + ' · uploads when you click Save'"></p>
                </div>
            </template>
            <template x-if="! checking && ! fileName">
                <div>
                    <p class="text-sm text-ink" x-text="current ? 'Current photo' : 'No photo yet'"></p>
                    <p class="text-xs text-ink-faint">JPG, PNG or WebP, up to 4 MB.</p>
                </div>
            </template>

            <div class="mt-2 flex items-center gap-2">
                <label for="{{ $id }}" class="cursor-pointer inline-flex items-center px-2.5 py-1 rounded-lg bg-accent-soft text-accent-ink text-xs font-semibold hover:bg-accent hover:text-white transition-colors">
                    <span x-text="fileName || current ? 'Change photo' : 'Choose photo'"></span>
                </label>
                <button type="button" x-show="fileName" x-cloak @click="reset()" class="text-xs font-semibold text-ink-muted hover:text-critical">Remove</button>
            </div>
        </div>

        <input x-ref="input" id="{{ $id }}" name="{{ $name }}" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pick($event)">
    </div>

    <p x-show="error" x-cloak x-text="error" class="text-xs text-critical"></p>
    <x-input-error :messages="$messages" class="!text-xs" />
</div>
