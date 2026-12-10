<x-app-layout>
    <x-slot name="header">Clothes</x-slot>
    <x-slot name="headerActions">
        @can('catalog.manage')
            <button type="button" x-data @click="$dispatch('open-panel', 'category-create')" data-new-category class="inline-flex items-center gap-2 h-9 px-3 rounded-lg border border-white/40 text-sm font-semibold text-white hover:bg-white/15 transition-colors">+ New category</button>
            @if ($categories->isNotEmpty())
                <button type="button" x-data @click="$dispatch('open-panel', 'item-create')" data-new-item class="inline-flex items-center gap-2 h-9 px-3 rounded-lg bg-white text-[#0b1e3f] text-sm font-bold hover:bg-white/90 transition-colors">+ New item</button>
            @endif
        @endcan
    </x-slot>

    @php
        // One colour per category, kept by id so it never shifts when another is added.
        $palette = [
            ['bg-accent', 'bg-accent-soft', 'text-accent-ink'],
            ['bg-violet-600', 'bg-violet-100 dark:bg-violet-950', 'text-violet-700 dark:text-violet-200'],
            ['bg-teal-600', 'bg-teal-50 dark:bg-teal-950', 'text-teal-700 dark:text-teal-200'],
            ['bg-pink-600', 'bg-pink-50 dark:bg-pink-950', 'text-pink-700 dark:text-pink-200'],
            ['bg-amber-500', 'bg-amber-50 dark:bg-amber-950', 'text-amber-700 dark:text-amber-200'],
            ['bg-success', 'bg-success-soft', 'text-success'],
        ];
        $tone = fn ($categoryId) => $palette[((int) $categoryId) % count($palette)];
        $filterLink = fn ($categoryId) => route('catalog.categories', array_filter(['category' => $categoryId, 'q' => $search ?: null]));
    @endphp

    <div class="flex flex-col lg:flex-row gap-5 items-start">
        {{-- Categories: pick one to show only its clothes. --}}
        <aside data-category-rail aria-label="Categories" class="w-full lg:w-80 lg:flex-none bg-surface border border-line rounded-2xl p-2.5">
            <div class="flex items-center justify-between px-2.5 pt-1.5 pb-2.5">
                <h2 class="font-mono text-xs font-bold uppercase tracking-wide text-ink-faint">Categories</h2>
                <span class="text-xs text-ink-muted">{{ $categories->count() }}</span>
            </div>

            <a href="{{ $filterLink(null) }}" data-category-filter="all" @if (! $current) aria-current="true" @endif
                class="flex items-center gap-2.5 rounded-xl px-2.5 py-2.5 {{ $current ? 'hover:bg-surface-2' : 'bg-accent-soft' }}">
                <span class="w-2.5 h-2.5 rounded-sm bg-[#0b1e3f] dark:bg-ink flex-none"></span>
                <span class="flex-1 min-w-0">
                    <span class="block text-sm font-bold {{ $current ? 'text-ink' : 'text-accent-ink' }}">All clothes</span>
                    <span class="block text-xs text-ink-muted">Every category</span>
                </span>
                <span class="text-xs font-bold bg-surface-2 text-ink-muted rounded-full px-2 py-0.5">{{ $totalItems }}</span>
            </a>

            @forelse ($categories as $category)
                @php
                    $on = $current?->id === $category->id;
                    [$dot] = $tone($category->id);
                @endphp
                <div class="flex items-center gap-1 rounded-xl {{ $on ? 'bg-accent-soft' : 'hover:bg-surface-2' }}">
                    <a href="{{ $filterLink($on ? null : $category->id) }}" data-category-filter="{{ $category->id }}" @if ($on) aria-current="true" @endif
                        class="flex-1 min-w-0 flex items-center gap-2.5 px-2.5 py-2.5">
                        <span class="w-2.5 h-2.5 rounded-sm flex-none {{ $dot }}"></span>
                        <span class="flex-1 min-w-0">
                            <span class="block text-sm font-bold truncate {{ $on ? 'text-accent-ink' : 'text-ink' }}">{{ $category->name }}</span>
                            @if ($category->description)
                                <span class="block text-xs text-ink-muted truncate">{{ $category->description }}</span>
                            @endif
                        </span>
                        <span class="text-xs font-bold bg-surface-2 text-ink-muted rounded-full px-2 py-0.5">{{ $category->clothing_items_count }}</span>
                    </a>
                    @can('catalog.manage')
                        <button type="button" @click="$dispatch('open-panel', 'category-edit-{{ $category->id }}')" title="Edit" aria-label="Edit {{ $category->name }}" class="w-8 h-8 rounded-lg text-ink-muted flex items-center justify-center hover:bg-surface hover:text-ink">
                            <x-nav-icon name="edit" class="w-4 h-4" />
                        </button>
                        <form method="POST" action="{{ route('catalog.categories.destroy', $category) }}" onsubmit="return confirm('Delete this category?')" class="mr-1">
                            @csrf @method('DELETE')
                            <button type="submit" title="Delete" aria-label="Delete {{ $category->name }}" class="w-8 h-8 rounded-lg text-critical flex items-center justify-center hover:bg-critical hover:text-white transition-colors">
                                <x-nav-icon name="trash" class="w-4 h-4" />
                            </button>
                        </form>
                    @endcan
                </div>
            @empty
                <p class="px-2.5 py-6 text-center text-sm text-ink-faint">No categories yet.</p>
            @endforelse
            <x-input-error :messages="$errors->get('category')" class="px-2.5 pt-2" />
        </aside>

        {{-- Clothes --}}
        <section aria-label="Clothes" class="flex-1 min-w-0 w-full space-y-4">
            <form method="GET" class="flex flex-wrap items-center gap-2.5">
                @if ($current)
                    <input type="hidden" name="category" value="{{ $current->id }}">
                @endif
                <label class="relative flex-[1_1_22rem] min-w-0">
                    <span class="sr-only">Search clothes</span>
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-ink-faint" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                    <input type="search" name="q" value="{{ $search }}" placeholder="Search clothes…" data-clothes-search
                        class="w-full h-10 pl-9 pr-3 bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-lg text-sm">
                </label>
                @if ($search !== '')
                    <a href="{{ route('catalog.categories', array_filter(['category' => $current?->id])) }}" class="text-sm text-ink-muted hover:text-ink">Clear</a>
                @endif
                <p data-clothes-showing class="text-sm text-ink-muted">Showing <strong class="text-ink">{{ $current?->name ?? 'All clothes' }}</strong> · {{ $clothingItems->total() }} {{ str('item')->plural($clothingItems->total()) }}</p>
            </form>

            <div data-clothes-grid class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-3">
                @foreach ($clothingItems as $item)
                    @php [$dot, $tint, $ink] = $tone($item->clothes_category_id); @endphp
                    <div data-item="{{ $item->id }}" class="bg-surface border border-line rounded-2xl overflow-hidden flex flex-col">
                        <div data-item-photo class="relative aspect-[4/3] flex items-center justify-center {{ $tint }}">
                            @if ($itemImageUrl = \App\Support\MediaUrl::temporary($item->image_path))
                                <img src="{{ $itemImageUrl }}" alt="{{ $item->name }}" loading="lazy" class="absolute inset-0 w-full h-full object-contain p-2 pt-8">
                            @else
                                <span data-item-letter class="w-14 h-14 rounded-2xl bg-surface text-2xl font-extrabold flex items-center justify-center {{ $ink }}">{{ Str::substr($item->name, 0, 1) }}</span>
                            @endif
                            <span class="absolute left-2.5 top-2.5 text-[11px] font-bold bg-surface/95 text-ink-muted rounded-full px-2 py-0.5">{{ $item->category->name ?? '—' }}</span>
                        </div>
                        <div class="flex items-center gap-1 pl-3.5 pr-2 py-2">
                            <span class="flex-1 min-w-0 text-sm font-bold text-ink truncate">{{ $item->name }}</span>
                            @can('catalog.manage')
                                <button type="button" @click="$dispatch('open-panel', 'item-edit-{{ $item->id }}')" title="Edit" aria-label="Edit {{ $item->name }}" class="w-8 h-8 rounded-lg text-ink-muted flex items-center justify-center hover:bg-surface-2 hover:text-ink">
                                    <x-nav-icon name="edit" class="w-4 h-4" />
                                </button>
                                <form method="POST" action="{{ route('catalog.categories.items.destroy', [$item->category, $item]) }}" onsubmit="return confirm('Remove this item?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" title="Remove" aria-label="Remove {{ $item->name }}" class="w-8 h-8 rounded-lg text-critical flex items-center justify-center hover:bg-critical hover:text-white transition-colors">
                                        <x-nav-icon name="trash" class="w-4 h-4" />
                                    </button>
                                </form>
                            @endcan
                        </div>
                    </div>
                @endforeach

                @can('catalog.manage')
                    @if ($categories->isNotEmpty())
                        <button type="button" @click="$dispatch('open-panel', 'item-create')" class="min-h-[10rem] rounded-2xl border-2 border-dashed border-line-strong flex flex-col items-center justify-center gap-1 text-sm font-bold text-ink-muted hover:border-accent hover:text-accent-ink">
                            <span class="text-2xl leading-none text-accent">+</span>
                            New item
                        </button>
                    @endif
                @endcan
            </div>

            @if ($clothingItems->isEmpty())
                <p class="text-center text-sm text-ink-faint py-6">{{ $search !== '' ? 'No clothes match that search.' : 'No clothing items yet.' }}</p>
            @endif

            @if ($clothingItems->hasPages())
                <div>{{ $clothingItems->links() }}</div>
            @endif
        </section>
    </div>

    @can('catalog.manage')
        <x-slide-panel name="category-create" title="New category" :error-fields="['name', 'description']">
            <form method="POST" action="{{ route('catalog.categories.store') }}" class="space-y-4">
                @csrf
                <div>
                    <x-input-label for="name" value="Name" />
                    <x-text-input id="name" name="name" type="text" class="block w-full" value="{{ old('name') }}" required autofocus />
                    <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
                </div>
                <div>
                    <x-input-label for="description" value="Description (optional)" />
                    <x-text-input id="description" name="description" type="text" class="block w-full" value="{{ old('description') }}" />
                    <x-input-error :messages="$errors->get('description')" class="mt-1.5" />
                </div>
                <div class="flex items-center justify-end gap-2.5">
                    <button type="button" @click="open = false" class="h-10 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
                    <button type="submit" class="h-10 px-4 rounded-lg bg-[#0b1e3f] text-sm font-bold text-white hover:opacity-90">Add category</button>
                </div>
            </form>
        </x-slide-panel>

        @foreach ($categories as $category)
            <x-slide-panel name="category-edit-{{ $category->id }}" title="Edit {{ $category->name }}" :open="$errors->any() && old('editing_category_id') == $category->id">
                <form method="POST" action="{{ route('catalog.categories.update', $category) }}" class="space-y-4">
                    @csrf @method('PUT')
                    <input type="hidden" name="editing_category_id" value="{{ $category->id }}">
                    <div>
                        <x-input-label for="cat_edit_name_{{ $category->id }}" value="Name" />
                        <x-text-input id="cat_edit_name_{{ $category->id }}" name="name" type="text" class="block w-full" value="{{ $category->name }}" required autofocus />
                        <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
                    </div>
                    <div>
                        <x-input-label for="cat_edit_desc_{{ $category->id }}" value="Description (optional)" />
                        <x-text-input id="cat_edit_desc_{{ $category->id }}" name="description" type="text" class="block w-full" value="{{ $category->description }}" />
                        <x-input-error :messages="$errors->get('description')" class="mt-1.5" />
                    </div>
                    <div class="flex items-center justify-end gap-2.5">
                        <button type="button" @click="open = false" class="h-10 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
                        <button type="submit" class="h-10 px-4 rounded-lg bg-[#0b1e3f] text-sm font-bold text-white hover:opacity-90">Save changes</button>
                    </div>
                </form>
            </x-slide-panel>
        @endforeach

        @if ($categories->isNotEmpty())
            @php $pickedCategory = (string) (old('clothes_category_id') ?: ($current?->id ?? $categories->first()->id)); @endphp
            <x-slide-panel name="item-create" title="New item" :error-fields="['clothes_category_id', 'name', 'image']">
                <form method="POST" action="{{ route('catalog.items.store') }}" enctype="multipart/form-data" class="space-y-5" data-item-create
                    x-data="{ category: @js($pickedCategory) }">
                    @csrf
                    <fieldset>
                        <legend class="text-sm font-bold text-ink mb-2">Category</legend>
                        <input type="hidden" name="clothes_category_id" :value="category">
                        <div class="grid grid-cols-2 gap-2">
                            @foreach ($categories as $option)
                                @php [$dot] = $tone($option->id); @endphp
                                <button type="button" @click="category = @js((string) $option->id)" data-category-option="{{ $option->id }}"
                                    :class="category === @js((string) $option->id) ? 'border-accent bg-accent-soft' : 'border-line bg-surface hover:bg-surface-2'"
                                    class="flex items-center gap-2.5 text-left border-2 rounded-xl px-3 py-2.5 transition-colors">
                                    <span class="w-2.5 h-2.5 rounded-sm flex-none {{ $dot }}"></span>
                                    <span class="text-sm font-bold text-ink truncate">{{ $option->name }}</span>
                                </button>
                            @endforeach
                        </div>
                        <x-input-error :messages="$errors->get('clothes_category_id')" class="mt-1.5" />
                    </fieldset>
                    <div>
                        <x-input-label for="item_name" value="Name" />
                        <x-text-input id="item_name" name="name" type="text" class="block w-full" value="{{ old('name') }}" required />
                        <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
                    </div>
                    <div>
                        <x-input-label for="item_image" value="Photo (optional)" />
                        <x-photo-input id="item_image" :messages="old('editing_item_id') ? [] : $errors->get('image')" />
                        <p class="text-xs text-ink-muted mt-1.5">Without a photo, the item shows its first letter.</p>
                    </div>
                    <div class="flex items-center justify-end gap-2.5">
                        <button type="button" @click="open = false" class="h-10 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
                        <button type="submit" class="h-10 px-4 rounded-lg bg-[#0b1e3f] text-sm font-bold text-white hover:opacity-90">Save item</button>
                    </div>
                </form>
            </x-slide-panel>
        @endif

        @foreach ($clothingItems as $item)
            <x-slide-panel name="item-edit-{{ $item->id }}" title="Edit {{ $item->name }}" :open="$errors->any() && old('editing_item_id') == $item->id">
                <form method="POST" action="{{ route('catalog.categories.items.update', [$item->category, $item]) }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf @method('PUT')
                    <input type="hidden" name="editing_item_id" value="{{ $item->id }}">
                    <div>
                        <x-input-label for="item_edit_name_{{ $item->id }}" value="Name" />
                        <x-text-input id="item_edit_name_{{ $item->id }}" name="name" type="text" class="block w-full" value="{{ $item->name }}" required autofocus />
                        <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
                    </div>
                    <div>
                        <x-input-label for="item_edit_image_{{ $item->id }}" value="Photo (optional)" />
                        <x-photo-input id="item_edit_image_{{ $item->id }}"
                            :current="\App\Support\MediaUrl::temporary($item->image_path)"
                            :messages="old('editing_item_id') == $item->id ? $errors->get('image') : []" />
                    </div>
                    <div class="flex items-center justify-end gap-2.5">
                        <button type="button" @click="open = false" class="h-10 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
                        <button type="submit" class="h-10 px-4 rounded-lg bg-[#0b1e3f] text-sm font-bold text-white hover:opacity-90">Save changes</button>
                    </div>
                </form>
            </x-slide-panel>
        @endforeach
    @endcan
</x-app-layout>
