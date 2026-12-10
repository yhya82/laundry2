<x-app-layout>
    <x-slot name="header">Packages</x-slot>

    @can('catalog.manage')
        <div data-package-actions class="flex flex-wrap justify-end gap-2 mb-4">
            <button type="button" x-data @click="$dispatch('open-panel', 'laundry-package-create')" data-new-laundry-package class="inline-flex items-center gap-2 h-10 px-4 rounded-lg border border-line-strong bg-surface text-sm font-bold text-ink hover:bg-surface-2 transition-colors">
                <span class="w-2 h-2 rounded-full bg-accent"></span>+ Walk-in package
            </button>
            <button type="button" x-data @click="$dispatch('open-panel', 'subscription-package-create')" data-new-subscription-package class="inline-flex items-center gap-2 h-10 px-4 rounded-lg bg-[#0b1e3f] text-sm font-bold text-white hover:opacity-90 transition-colors">
                <span class="w-2 h-2 rounded-full bg-violet-400"></span>+ Subscription plan
            </button>
        </div>
    @endcan

    {{-- Why a delete was refused (the package is on existing orders). --}}
    @error('package')
        <div class="mb-4 flex items-start gap-2.5 rounded-xl border border-critical bg-critical-soft px-4 py-3" role="alert">
            <x-nav-icon name="alert" class="w-5 h-5 flex-none text-critical" />
            <p class="text-sm text-critical">{{ $message }}</p>
        </div>
    @enderror

    @php
        $activePill = fn (bool $active) => $active
            ? '<span class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full bg-success-soft text-success"><span class="w-1.5 h-1.5 rounded-full bg-success"></span>Active</span>'
            : '<span class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full bg-surface-2 text-ink-muted"><span class="w-1.5 h-1.5 rounded-full bg-line-strong"></span>Inactive</span>';
        $money = function ($amount) {
            [$whole, $cents] = explode('.', number_format((float) $amount, 2));

            return [$whole, $cents];
        };
    @endphp

    <div class="space-y-8">
        {{-- Walk-in packages --}}
        <section aria-labelledby="walk-in-heading" data-laundry-packages>
            <div class="flex flex-wrap items-end justify-between gap-2 mb-3">
                <div>
                    <h2 id="walk-in-heading" class="text-lg font-extrabold text-ink">Walk-in packages</h2>
                    <p class="text-sm text-ink-muted">Priced per order at the Terminal.</p>
                </div>
                <span class="text-sm text-ink-muted">{{ $laundryPackages->total() }} {{ str('package')->plural($laundryPackages->total()) }}</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                @foreach ($laundryPackages as $package)
                    @php
                        $express = $package->priority === 'high';
                        [$whole, $cents] = $money($package->base_price);
                    @endphp
                    <article data-package="{{ $package->id }}" class="bg-surface border border-line rounded-2xl overflow-hidden flex flex-col {{ $package->is_active ? '' : 'opacity-60' }}">
                        <div class="h-1.5 {{ $express ? 'bg-amber-500' : 'bg-accent' }}"></div>
                        <div class="p-4 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="font-bold text-ink leading-snug">{{ $package->name }}</h3>
                                {!! $activePill((bool) $package->is_active) !!}
                            </div>
                            @if ($package->description)
                                <p class="text-xs text-ink-muted mt-1">{{ $package->description }}</p>
                            @endif
                            <p class="mt-3 font-mono text-ink">
                                <span class="text-xs font-bold text-ink-muted">GMD</span>
                                <span class="text-2xl font-extrabold tabular-nums">{{ $whole }}</span><span class="text-sm font-bold text-ink-muted">.{{ $cents }}</span>
                                <span class="text-xs text-ink-muted font-sans">/ order</span>
                            </p>
                            <div class="flex flex-wrap gap-1.5 mt-3">
                                @if ($express)
                                    <span data-express class="inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200">
                                        <svg class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13 2L4 14h7l-1 8 9-12h-7z"/></svg>Express
                                    </span>
                                @else
                                    <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-surface-2 text-ink-muted">Normal speed</span>
                                @endif
                                <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-accent-soft text-accent-ink">{{ $package->clothes_allowed !== null ? 'Up to '.$package->clothes_allowed.' clothes' : 'No clothes limit' }}</span>
                            </div>
                        </div>
                        @can('catalog.manage')
                            <div class="flex items-center gap-1.5 px-4 py-3 border-t border-line">
                                <button type="button" @click="$dispatch('open-panel', 'laundry-edit-{{ $package->id }}')" class="flex-1 inline-flex items-center justify-center gap-1.5 h-9 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">
                                    <x-nav-icon name="edit" class="w-4 h-4" /> Edit
                                </button>
                                <form method="POST" action="{{ route('catalog.packages.laundry.destroy', $package) }}" onsubmit="return confirm('Delete this package?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" title="Delete" aria-label="Delete {{ $package->name }}" class="w-9 h-9 rounded-lg border border-red-200 dark:border-red-900 text-critical flex items-center justify-center hover:bg-critical hover:text-white transition-colors">
                                        <x-nav-icon name="trash" class="w-4 h-4" />
                                    </button>
                                </form>
                            </div>
                        @endcan
                    </article>
                @endforeach

                @can('catalog.manage')
                    <button type="button" @click="$dispatch('open-panel', 'laundry-package-create')" class="min-h-[12rem] rounded-2xl border-2 border-dashed border-line-strong flex flex-col items-center justify-center gap-1 text-sm font-bold text-ink-muted hover:border-accent hover:text-accent-ink">
                        <span class="text-2xl leading-none text-accent">+</span>
                        New walk-in package
                    </button>
                @endcan
            </div>
            @if ($laundryPackages->isEmpty())
                <p class="text-center text-sm text-ink-faint py-6">No laundry packages yet.</p>
            @endif
            @if ($laundryPackages->hasPages())
                <div class="mt-3">{{ $laundryPackages->links() }}</div>
            @endif
        </section>

        {{-- Subscription plans --}}
        <section aria-labelledby="plans-heading" data-subscription-packages>
            <div class="flex flex-wrap items-end justify-between gap-2 mb-3">
                <div>
                    <h2 id="plans-heading" class="text-lg font-extrabold text-ink">Subscription plans</h2>
                    <p class="text-sm text-ink-muted">Paid monthly; pickups come from the plan.</p>
                </div>
                <span class="text-sm text-ink-muted">{{ $subscriptionPackages->total() }} {{ str('plan')->plural($subscriptionPackages->total()) }}</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                @foreach ($subscriptionPackages as $package)
                    @php [$whole, $cents] = $money($package->monthly_price); @endphp
                    <article data-package="sub-{{ $package->id }}" class="bg-surface border border-line rounded-2xl overflow-hidden flex flex-col {{ $package->is_active ? '' : 'opacity-60' }}">
                        <div class="h-1.5 bg-violet-600"></div>
                        <div class="p-4 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="font-bold text-ink leading-snug">{{ $package->name }}</h3>
                                {!! $activePill((bool) $package->is_active) !!}
                            </div>
                            @if ($package->description)
                                <p class="text-xs text-ink-muted mt-1">{{ $package->description }}</p>
                            @endif
                            <p class="mt-3 font-mono text-ink">
                                <span class="text-xs font-bold text-ink-muted">GMD</span>
                                <span class="text-2xl font-extrabold tabular-nums">{{ $whole }}</span><span class="text-sm font-bold text-ink-muted">.{{ $cents }}</span>
                                <span class="text-xs text-ink-muted font-sans">/ month</span>
                            </p>
                            <div class="flex flex-wrap gap-1.5 mt-3">
                                <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-200">{{ $package->clothes_allowance }} clothes a pickup</span>
                                @if ($package->collections_per_month)
                                    <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-surface-2 text-ink-muted">{{ $package->collections_per_month }} {{ str('pickup')->plural($package->collections_per_month) }} / month</span>
                                @endif
                                @if ($package->max_clothes_per_cycle)
                                    <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-surface-2 text-ink-muted">Max {{ $package->max_clothes_per_cycle }} a cycle</span>
                                @endif
                            </div>
                        </div>
                        @can('catalog.manage')
                            <div class="flex items-center gap-1.5 px-4 py-3 border-t border-line">
                                <button type="button" @click="$dispatch('open-panel', 'subscription-edit-{{ $package->id }}')" class="flex-1 inline-flex items-center justify-center gap-1.5 h-9 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">
                                    <x-nav-icon name="edit" class="w-4 h-4" /> Edit
                                </button>
                                <form method="POST" action="{{ route('catalog.packages.subscription.destroy', $package) }}" onsubmit="return confirm('Delete this package?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" title="Delete" aria-label="Delete {{ $package->name }}" class="w-9 h-9 rounded-lg border border-red-200 dark:border-red-900 text-critical flex items-center justify-center hover:bg-critical hover:text-white transition-colors">
                                        <x-nav-icon name="trash" class="w-4 h-4" />
                                    </button>
                                </form>
                            </div>
                        @endcan
                    </article>
                @endforeach

                @can('catalog.manage')
                    <button type="button" @click="$dispatch('open-panel', 'subscription-package-create')" class="min-h-[12rem] rounded-2xl border-2 border-dashed border-line-strong flex flex-col items-center justify-center gap-1 text-sm font-bold text-ink-muted hover:border-violet-600 hover:text-violet-700">
                        <span class="text-2xl leading-none text-violet-600">+</span>
                        New subscription plan
                    </button>
                @endcan
            </div>
            @if ($subscriptionPackages->isEmpty())
                <p class="text-center text-sm text-ink-faint py-6">No subscription packages yet.</p>
            @endif
            @if ($subscriptionPackages->hasPages())
                <div class="mt-3">{{ $subscriptionPackages->links() }}</div>
            @endif
        </section>
    </div>

    @can('catalog.manage')
        @php
            $speedChoice = function (?string $checked) {
                return [
                    ['normal', 'Normal', 'Joins the usual queue', 'has-[:checked]:border-accent has-[:checked]:bg-accent-soft', $checked !== 'high'],
                    ['high', 'Express', 'Goes to the front of the queue', 'has-[:checked]:border-amber-500 has-[:checked]:bg-amber-50 dark:has-[:checked]:bg-amber-950', $checked === 'high'],
                ];
            };
            $footer = fn (string $label) => '<div class="flex items-center justify-end gap-2.5"><button type="button" @click="open = false" class="h-10 px-4 rounded-lg border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button><button type="submit" class="h-10 px-4 rounded-lg bg-[#0b1e3f] text-sm font-bold text-white hover:opacity-90">'.e($label).'</button></div>';
        @endphp

        <x-slide-panel name="laundry-package-create" title="New walk-in package" :error-fields="['name', 'base_price']">
            <form method="POST" action="{{ route('catalog.packages.laundry.store') }}" class="space-y-4">
                @csrf
                <div>
                    <x-input-label for="lp_name" value="Name" />
                    <x-text-input id="lp_name" name="name" type="text" class="block w-full" value="{{ old('name') }}" required autofocus />
                    <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
                </div>
                <div>
                    <x-input-label for="lp_price" value="Price (GMD)" />
                    <x-text-input id="lp_price" name="base_price" type="number" step="0.01" min="0" class="block w-full" value="{{ old('base_price') }}" required />
                    <x-input-error :messages="$errors->get('base_price')" class="mt-1.5" />
                </div>
                <fieldset>
                    <legend class="block text-sm font-medium text-ink mb-1">Speed</legend>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach ($speedChoice(old('priority')) as [$value, $label, $hint, $on, $checked])
                            <label class="flex items-start gap-2 border-2 border-line rounded-xl px-3 py-2.5 cursor-pointer transition-colors {{ $on }}">
                                <input type="radio" name="priority" value="{{ $value }}" @checked($checked) class="mt-0.5 text-accent focus:ring-accent">
                                <span><span class="block text-sm font-bold text-ink">{{ $label }}</span><span class="block text-xs text-ink-muted">{{ $hint }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('priority')" class="mt-1.5" />
                </fieldset>
                <div>
                    <x-input-label for="lp_clothes_allowed" value="Clothes allowed (optional)" />
                    <x-text-input id="lp_clothes_allowed" name="clothes_allowed" type="number" min="0" class="block w-full" value="{{ old('clothes_allowed') }}" />
                    <p class="text-xs text-ink-faint mt-1">Leave blank for no limit.</p>
                    <x-input-error :messages="$errors->get('clothes_allowed')" class="mt-1.5" />
                </div>
                {!! $footer('Add package') !!}
            </form>
        </x-slide-panel>

        @foreach ($laundryPackages as $package)
            <x-slide-panel name="laundry-edit-{{ $package->id }}" title="Edit {{ $package->name }}" :open="$errors->any() && old('editing_laundry_id') == $package->id">
                <form method="POST" action="{{ route('catalog.packages.laundry.update', $package) }}" class="space-y-4">
                    @csrf @method('PUT')
                    <input type="hidden" name="editing_laundry_id" value="{{ $package->id }}">
                    <div>
                        <x-input-label for="lp_edit_name_{{ $package->id }}" value="Name" />
                        <x-text-input id="lp_edit_name_{{ $package->id }}" name="name" type="text" class="block w-full" value="{{ $package->name }}" required autofocus />
                        <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
                    </div>
                    <div>
                        <x-input-label for="lp_edit_price_{{ $package->id }}" value="Price (GMD)" />
                        <x-text-input id="lp_edit_price_{{ $package->id }}" name="base_price" type="number" step="0.01" min="0" class="block w-full" value="{{ $package->base_price }}" required />
                        <x-input-error :messages="$errors->get('base_price')" class="mt-1.5" />
                    </div>
                    <fieldset>
                        <legend class="block text-sm font-medium text-ink mb-1">Speed</legend>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach ($speedChoice($package->priority) as [$value, $label, $hint, $on, $checked])
                                <label class="flex items-start gap-2 border-2 border-line rounded-xl px-3 py-2.5 cursor-pointer transition-colors {{ $on }}">
                                    <input type="radio" name="priority" value="{{ $value }}" @checked($checked) class="mt-0.5 text-accent focus:ring-accent">
                                    <span><span class="block text-sm font-bold text-ink">{{ $label }}</span><span class="block text-xs text-ink-muted">{{ $hint }}</span></span>
                                </label>
                            @endforeach
                        </div>
                        <x-input-error :messages="$errors->get('priority')" class="mt-1.5" />
                    </fieldset>
                    <div>
                        <x-input-label for="lp_edit_allowed_{{ $package->id }}" value="Clothes allowed (optional)" />
                        <x-text-input id="lp_edit_allowed_{{ $package->id }}" name="clothes_allowed" type="number" min="0" class="block w-full" value="{{ $package->clothes_allowed }}" />
                        <p class="text-xs text-ink-faint mt-1">Leave blank for no limit.</p>
                        <x-input-error :messages="$errors->get('clothes_allowed')" class="mt-1.5" />
                    </div>
                    <label class="flex items-center justify-between gap-3 border border-line rounded-xl px-3.5 py-3 cursor-pointer">
                        <span><span class="block text-sm font-bold text-ink">Active</span><span class="block text-xs text-ink-muted">Untick to stop offering it at the Terminal.</span></span>
                        <input type="checkbox" name="is_active" value="1" class="rounded border-line-strong text-accent focus:ring-accent" @checked($package->is_active)>
                    </label>
                    {!! $footer('Save changes') !!}
                </form>
            </x-slide-panel>
        @endforeach

        <x-slide-panel name="subscription-package-create" title="New subscription plan" :error-fields="['name', 'monthly_price', 'clothes_allowance']">
            <form method="POST" action="{{ route('catalog.packages.subscription.store') }}" class="space-y-4">
                @csrf
                <div>
                    <x-input-label for="sp_name" value="Name" />
                    <x-text-input id="sp_name" name="name" type="text" class="block w-full" value="{{ old('name') }}" required autofocus />
                    <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
                </div>
                <div>
                    <x-input-label for="sp_price" value="Monthly (GMD)" />
                    <x-text-input id="sp_price" name="monthly_price" type="number" step="0.01" min="0" class="block w-full" value="{{ old('monthly_price') }}" required />
                    <x-input-error :messages="$errors->get('monthly_price')" class="mt-1.5" />
                </div>
                <div>
                    <x-input-label for="sp_allowance" value="Allowance (clothes a pickup)" />
                    <x-text-input id="sp_allowance" name="clothes_allowance" type="number" min="1" class="block w-full" value="{{ old('clothes_allowance') }}" required />
                    <x-input-error :messages="$errors->get('clothes_allowance')" class="mt-1.5" />
                </div>
                <p class="text-xs text-ink-muted bg-surface-2 rounded-xl px-3.5 py-2.5">Collections per month and max clothes per cycle are fixed at 1 and allowance × 4 — individual subscriptions can still override both when created or renewed.</p>
                {!! $footer('Add plan') !!}
            </form>
        </x-slide-panel>

        @foreach ($subscriptionPackages as $package)
            <x-slide-panel name="subscription-edit-{{ $package->id }}" title="Edit {{ $package->name }}" :open="$errors->any() && old('editing_subscription_id') == $package->id">
                <form method="POST" action="{{ route('catalog.packages.subscription.update', $package) }}" class="space-y-4">
                    @csrf @method('PUT')
                    <input type="hidden" name="editing_subscription_id" value="{{ $package->id }}">
                    <div>
                        <x-input-label for="sp_edit_name_{{ $package->id }}" value="Name" />
                        <x-text-input id="sp_edit_name_{{ $package->id }}" name="name" type="text" class="block w-full" value="{{ $package->name }}" required autofocus />
                        <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
                    </div>
                    <div>
                        <x-input-label for="sp_edit_price_{{ $package->id }}" value="Monthly (GMD)" />
                        <x-text-input id="sp_edit_price_{{ $package->id }}" name="monthly_price" type="number" step="0.01" min="0" class="block w-full" value="{{ $package->monthly_price }}" required />
                        <x-input-error :messages="$errors->get('monthly_price')" class="mt-1.5" />
                    </div>
                    <div>
                        <x-input-label for="sp_edit_allowance_{{ $package->id }}" value="Allowance (clothes a pickup)" />
                        <x-text-input id="sp_edit_allowance_{{ $package->id }}" name="clothes_allowance" type="number" min="1" class="block w-full" value="{{ $package->clothes_allowance }}" required />
                        <x-input-error :messages="$errors->get('clothes_allowance')" class="mt-1.5" />
                    </div>
                    <label class="flex items-center justify-between gap-3 border border-line rounded-xl px-3.5 py-3 cursor-pointer">
                        <span><span class="block text-sm font-bold text-ink">Active</span><span class="block text-xs text-ink-muted">Untick to stop offering it to new subscribers.</span></span>
                        <input type="checkbox" name="is_active" value="1" class="rounded border-line-strong text-accent focus:ring-accent" @checked($package->is_active)>
                    </label>
                    {!! $footer('Save changes') !!}
                </form>
            </x-slide-panel>
        @endforeach
    @endcan
</x-app-layout>
