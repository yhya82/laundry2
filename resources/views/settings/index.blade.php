<x-app-layout>
    <x-slot name="header">Settings</x-slot>

    {{--
        Side menu (each section shows what it's set to now) + one section at a
        time. Every section is its own form posting to settings.update with a
        hidden "group". On/off settings are switches over real checkboxes, so
        what's submitted is exactly what it always was.
    --}}
    @php
        $get = fn (string $key) => $settings->get($key)?->value;
        $on = fn (string $key, bool $default = false) => $default ? $get($key) !== 'false' : $get($key) === 'true';

        $phone = Str::replaceFirst('+220', '', $get('branding.phone') ?? '');
        $turnaround = $get('laundry.default_turnaround_hours');
        $channels = collect(['sms_enabled' => 'SMS', 'whatsapp_enabled' => 'WhatsApp', 'email_enabled' => 'Email'])
            ->filter(fn ($label, $field) => $on("notification.{$field}", true));
        $maxDiscount = $get('order.max_discount_percent') ?? 100;
        $retention = $get('backup.retention_days');
        $backupLine = match (true) {
            ! $lastBackup => 'No backups yet',
            $lastBackup->status === 'completed' => 'last one worked',
            default => 'last one failed',
        };

        // key => [label, what it's set to now, icon path, icon tone, intro]
        $sections = [
            'general' => ['General', trim(($get('branding.business_name') ?? config('app.name')).($phone ? ' · +220 '.$phone : '')), 'M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008Zm0 3h.008v.008h-.008v-.008Zm0 3h.008v.008h-.008v-.008Z', 'bg-sky-500/10 text-sky-600', 'Your shop’s name and contact details, used on receipts and messages.'],
            'laundry' => ['Laundry', $turnaround ? 'Ready in '.$turnaround.' hours by default' : 'No default turnaround', 'M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z', 'bg-cyan-500/10 text-cyan-600', 'How long orders take unless you set a date at the Terminal.'],
            'subscription' => ['Subscription', ($on('subscription.allow_new_signups', true) ? 'New sign-ups open' : 'New sign-ups closed').' · overage '.($on('subscription.charge_for_cycle_overage') ? 'charged' : 'warning only'), 'M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99', 'bg-violet-500/10 text-violet-600', 'Rules for subscription customers and their cycles.'],
            'payment' => ['Payment', 'Store credit '.($on('payment.store_credit_enabled', true) ? 'on' : 'off'), 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z', 'bg-emerald-500/10 text-emerald-600', 'How customers can pay.'],
            'notification' => ['Notification', $channels->isEmpty() ? 'All off' : $channels->implode(', '), 'M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0', 'bg-amber-500/10 text-amber-600', 'Which channels send messages to customers.'],
            'order' => ['Order', 'Discounts '.($on('order.discount_enabled') ? 'up to '.$maxDiscount.'%' : 'off').($on('order.assignment_enabled') ? ' · assignment on' : ''), 'M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007Z', 'bg-red-500/10 text-red-600', 'Discounts and who handles each order.'],
            'receipt' => ['Receipt', 'Logo '.($on('receipt.show_logo') ? 'on' : 'off').' · phone '.($on('receipt.show_phone') ? 'on' : 'off'), 'M9 14.25l6-6m4.5-3.493V21.75l-3.75-1.5-3.75 1.5-3.75-1.5-3.75 1.5V4.757c0-1.108.806-2.057 1.907-2.185a48.507 48.507 0 0 1 11.186 0c1.1.128 1.907 1.077 1.907 2.185Z', 'bg-slate-500/10 text-slate-600', 'What prints on every receipt.'],
            'backup' => ['Backup', ($retention ? 'Kept '.$retention.' days · ' : '').$backupLine, 'M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3', 'bg-sky-500/10 text-sky-800', 'Nightly copies of everything, and who hears if one fails.'],
        ];
        // Security is Admin-only ($security is only built for Admins).
        if ($security) {
            $sections['security'] = ['Security', 'Score '.$security['score']['score'].' · Admins only', 'M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z', 'bg-[#0b1e3f] text-white', ''];
        }
        // ?tab= keeps Security open across its filters and pagination; a
        // failed save reopens the section it came from.
        $initialTab = old('group') ?? request('tab', 'general');
        $initialTab = array_key_exists($initialTab, $sections) ? $initialTab : 'general';

        $input = 'block h-11 w-full rounded-xl border-line-strong bg-surface text-sm shadow-sm';
        $help = 'mt-1 text-xs text-ink-muted';
        $fieldLabel = 'mb-1.5 block text-sm font-bold text-ink';
    @endphp

    <div x-data="{ tab: @js($initialTab) }" class="flex flex-col gap-5 lg:flex-row lg:items-start" data-settings>
        {{-- Side menu --}}
        <nav aria-label="Settings sections" class="flex flex-none flex-col gap-1.5 lg:sticky lg:top-4 lg:w-72" data-settings-menu>
            @foreach ($sections as $key => [$label, $now, $icon, $iconTone])
                <button type="button" @click="tab = '{{ $key }}'" :aria-current="tab === '{{ $key }}' ? 'page' : 'false'" data-section="{{ $key }}"
                    class="flex w-full items-center gap-3 rounded-2xl border px-3 py-2.5 text-left transition-colors"
                    :class="tab === '{{ $key }}' ? 'border-[#0b1e3f] bg-[#0b1e3f] text-white' : 'border-line bg-surface text-ink hover:border-line-strong'">
                    <span class="flex h-9 w-9 flex-none items-center justify-center rounded-xl {{ $iconTone }}">
                        <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}" /></svg>
                    </span>
                    <span class="min-w-0">
                        <span class="block text-sm font-bold">{{ $label }}</span>
                        <span class="block truncate text-xs" :class="tab === '{{ $key }}' ? 'text-[#c7d2e5]' : 'text-ink-muted'">{{ $now }}</span>
                    </span>
                </button>
            @endforeach
        </nav>

        <div class="min-w-0 flex-1">
            @foreach ($sections as $key => [$label, $now, $icon, $iconTone, $intro])
                @continue($key === 'security')
                <section x-show="tab === '{{ $key }}'" x-cloak class="overflow-hidden rounded-2xl border border-line bg-surface shadow-sm" data-settings-section="{{ $key }}">
                    <form method="POST" action="{{ route('settings.update') }}" @if ($key === 'general') enctype="multipart/form-data" @endif
                        @if ($key === 'receipt') x-data="{ logo: @js($on('receipt.show_logo')), phone: @js($on('receipt.show_phone')), footer: @js($get('receipt.footer_message') ?? 'Thank you for your business.') }" @endif
                        @if ($key === 'laundry') x-data="{ hours: @js($turnaround) }" @endif>
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="group" value="{{ $key }}">

                        <div class="border-b border-line px-5 py-4">
                            <h2 class="text-lg font-bold text-ink">{{ $label }}</h2>
                            <p class="mt-0.5 text-sm text-ink-muted">{{ $intro }}</p>
                        </div>

                        <div class="space-y-4 px-5 py-5">
                            @switch($key)
                                @case('general')
                                    <div class="flex flex-col gap-5 md:flex-row">
                                        <div class="min-w-0 flex-1 space-y-4">
                                            <div>
                                                <label for="business_name" class="{{ $fieldLabel }}">Business name</label>
                                                <input id="business_name" name="business_name" type="text" class="{{ $input }}" value="{{ $get('branding.business_name') ?? config('app.name') }}" required>
                                                <x-input-error :messages="$errors->get('business_name')" class="mt-1.5" />
                                            </div>
                                            <div>
                                                <label for="phone" class="{{ $fieldLabel }}">Phone</label>
                                                <div class="flex h-11 overflow-hidden rounded-xl border border-line-strong bg-surface shadow-sm focus-within:border-accent focus-within:ring-1 focus-within:ring-accent">
                                                    <span class="flex items-center border-r border-line bg-surface-2 px-3 font-mono text-sm font-bold text-ink-muted">+220</span>
                                                    <input id="phone" name="phone" type="text" inputmode="numeric" class="min-w-0 flex-1 border-0 bg-transparent font-mono text-sm focus:ring-0" value="{{ $phone }}" placeholder="835190199" required>
                                                </div>
                                                <x-input-error :messages="$errors->get('phone')" class="mt-1.5" />
                                            </div>
                                            <div>
                                                <label for="email" class="{{ $fieldLabel }}">Email <span class="font-medium text-ink-muted">(optional)</span></label>
                                                <input id="email" name="email" type="email" class="{{ $input }}" value="{{ $get('branding.email') }}">
                                                <x-input-error :messages="$errors->get('email')" class="mt-1.5" />
                                            </div>
                                            <div>
                                                <label for="address" class="{{ $fieldLabel }}">Address <span class="font-medium text-ink-muted">(optional)</span></label>
                                                <input id="address" name="address" type="text" class="{{ $input }}" value="{{ $get('branding.address') }}">
                                                <p class="{{ $help }}">Phone, email, and address show on printed receipts alongside the business name and logo.</p>
                                                <x-input-error :messages="$errors->get('address')" class="mt-1.5" />
                                            </div>
                                        </div>
                                        <div class="md:w-56" x-data="{ preview: null }">
                                            <span class="{{ $fieldLabel }}">Logo <span class="font-medium text-ink-muted">(optional)</span></span>
                                            @php $brandingLogoUrl = \App\Support\MediaUrl::temporary($get('branding.logo_path')); @endphp
                                            <label for="logo" class="flex aspect-square w-full max-w-[14rem] cursor-pointer items-center justify-center overflow-hidden rounded-2xl border-2 border-dashed border-line-strong bg-surface-2 text-sm font-bold text-ink-muted hover:border-accent">
                                                <template x-if="preview"><img :src="preview" alt="" class="h-full w-full object-contain"></template>
                                                <template x-if="! preview">
                                                    @if ($brandingLogoUrl)
                                                        <img src="{{ $brandingLogoUrl }}" alt="Current logo" class="h-full w-full object-contain">
                                                    @else
                                                        <span>Choose a logo</span>
                                                    @endif
                                                </template>
                                            </label>
                                            <input id="logo" name="logo" type="file" accept="image/*" class="sr-only" x-on:change="preview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null">
                                            <p class="{{ $help }}">Printed on receipts when “Show logo” is on.</p>
                                            <x-input-error :messages="$errors->get('logo')" class="mt-1.5" />
                                        </div>
                                    </div>
                                    @break

                                @case('laundry')
                                    <div>
                                        <span class="{{ $fieldLabel }}">Default turnaround</span>
                                        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Default turnaround">
                                            @foreach ([24 => '1 day', 48 => '2 days', 72 => '3 days', 168 => '1 week'] as $hours => $text)
                                                <button type="button" @click="hours = {{ $hours }}" :aria-pressed="(Number(hours) === {{ $hours }}).toString()"
                                                    class="h-12 rounded-xl border-2 px-4 text-sm font-bold"
                                                    :class="Number(hours) === {{ $hours }} ? 'border-[#0b1e3f] bg-[#0b1e3f] text-white' : 'border-line bg-surface text-ink hover:border-line-strong'">{{ $text }}</button>
                                            @endforeach
                                            <label for="default_turnaround_hours" class="flex items-center gap-2 text-sm text-ink-muted">or
                                                <input id="default_turnaround_hours" name="default_turnaround_hours" type="number" min="1" max="720" x-model="hours" class="h-12 w-24 rounded-xl border-line-strong bg-surface text-center font-mono text-base font-bold">
                                                hours
                                            </label>
                                        </div>
                                        <p class="{{ $help }}">Shown as an estimated ready time on active orders. Leave blank to hide it.</p>
                                        <x-input-error :messages="$errors->get('default_turnaround_hours')" class="mt-1.5" />
                                    </div>
                                    @break

                                @case('subscription')
                                    <x-settings-switch name="allow_new_signups" :checked="$on('subscription.allow_new_signups', true)" label="Allow new subscription sign-ups"
                                        help="When off, creating a new subscription is blocked with a message — existing subscriptions keep running normally." />
                                    <x-settings-switch name="charge_for_cycle_overage" :checked="$on('subscription.charge_for_cycle_overage')" label="Charge when a cycle exceeds its max clothes limit"
                                        help="The Terminal always shows a per-visit item count for context, but only this cycle-wide limit is ever billable. When off, the Terminal just shows a warning with the amount over instead of requiring a charge." />
                                    <x-settings-switch name="walkin_extra_charge_enabled" :checked="$on('subscription.walkin_extra_charge_enabled')" label="Allow an extra charge on walk-in orders"
                                        help="Separate from the cycle overage charge above, and only for walk-in (non-subscription) orders at the Terminal -- e.g. rush service or special handling not covered by the package price. When off, the Terminal has no way to add one." />
                                    @break

                                @case('payment')
                                    <x-settings-switch name="store_credit_enabled" :checked="$on('payment.store_credit_enabled', true)" label="Allow store credit to be applied at the Terminal"
                                        help="When off, the Terminal ignores any credit amount entered and charges the full total." />
                                    @break

                                @case('notification')
                                    @foreach (['sms_enabled' => 'SMS', 'whatsapp_enabled' => 'WhatsApp', 'email_enabled' => 'Email'] as $field => $channel)
                                        <x-settings-switch :name="$field" :checked="$on('notification.'.$field, true)" :label="$channel.' notifications'" />
                                    @endforeach
                                    <p class="rounded-xl bg-surface-2 px-4 py-2.5 text-[13px] text-ink-muted">Disabled channels still write to the notifications table and log the message; they just skip the actual send.</p>
                                    @break

                                @case('order')
                                    <x-settings-switch name="discount_enabled" :checked="$on('order.discount_enabled')" label="Allow discounts at the Terminal"
                                        help="When off, the Discount field is hidden from the cart entirely — staff can't apply one." />
                                    <div class="max-w-xs">
                                        <label for="max_discount_percent" class="{{ $fieldLabel }}">Maximum discount</label>
                                        <div class="flex h-11 overflow-hidden rounded-xl border border-line-strong bg-surface shadow-sm focus-within:border-accent focus-within:ring-1 focus-within:ring-accent">
                                            <input id="max_discount_percent" name="max_discount_percent" type="number" min="0" max="100" class="min-w-0 flex-1 border-0 bg-transparent font-mono text-base font-bold focus:ring-0" value="{{ $maxDiscount }}" required>
                                            <span class="flex items-center border-l border-line bg-surface-2 px-3 text-sm font-bold text-ink-muted">% of subtotal</span>
                                        </div>
                                        <p class="{{ $help }}">Enforced at the Terminal — a discount above this is rejected before the order is created.</p>
                                        <x-input-error :messages="$errors->get('max_discount_percent')" class="mt-1.5" />
                                    </div>
                                    <x-settings-switch name="assignment_enabled" :checked="$on('order.assignment_enabled')" label="Enable order assignment"
                                        help="Lets staff with the order-assignment permission assign an order to a specific staff member from the Orders list, purely for tracking -- it never restricts who can actually act on an order. When on, everyone without that permission only ever sees orders assigned to them (never unassigned ones); staff with the permission still see and can assign everything." />
                                    @break

                                @case('receipt')
                                    <x-settings-switch name="show_logo" :checked="$on('receipt.show_logo')" label="Show logo on receipt" help="Uses the logo from General. Has no effect if no logo has been uploaded there." model="logo" />
                                    <x-settings-switch name="show_phone" :checked="$on('receipt.show_phone')" label="Show phone on receipt" help="Uses the phone number from General. Email and address are also pulled from General." model="phone" />
                                    <div class="flex flex-col gap-5 md:flex-row md:items-start">
                                        <div class="min-w-0 flex-1">
                                            <label for="footer_message" class="{{ $fieldLabel }}">Footer message</label>
                                            <input id="footer_message" name="footer_message" type="text" class="{{ $input }}" x-model="footer">
                                            <p class="{{ $help }}">Shown at the bottom of every printed receipt.</p>
                                            <x-input-error :messages="$errors->get('footer_message')" class="mt-1.5" />
                                        </div>
                                        {{-- Live preview: follows the switches and the footer as you type. --}}
                                        <div aria-label="Receipt preview" data-receipt-preview class="w-full max-w-[15rem] rounded-md border border-line bg-white p-4 text-center font-mono text-[11px] leading-relaxed text-slate-900 shadow-md">
                                            @php $receiptLogo = \App\Support\MediaUrl::temporary($get('branding.logo_path')); @endphp
                                            <div x-show="logo" class="mx-auto mb-1.5 h-10 w-10 overflow-hidden rounded-lg bg-slate-200">
                                                @if ($receiptLogo)<img src="{{ $receiptLogo }}" alt="" class="h-full w-full object-contain">@endif
                                            </div>
                                            <div class="font-bold">{{ $get('branding.business_name') ?? config('app.name') }}</div>
                                            @if ($phone)<div x-show="phone">+220 {{ $phone }}</div>@endif
                                            <div class="my-2 border-t border-dashed border-slate-400"></div>
                                            <div class="flex justify-between"><span>Shirt × 3</span><span>150.00</span></div>
                                            <div class="flex justify-between font-bold"><span>TOTAL</span><span>GMD 150.00</span></div>
                                            <div class="my-2 border-t border-dashed border-slate-400"></div>
                                            <div x-text="footer"></div>
                                        </div>
                                    </div>
                                    @break

                                @case('backup')
                                    <div class="flex flex-col gap-4 md:flex-row">
                                        <div class="md:w-56">
                                            <label for="retention_days" class="{{ $fieldLabel }}">Keep backups for</label>
                                            <div class="flex h-11 overflow-hidden rounded-xl border border-line-strong bg-surface shadow-sm focus-within:border-accent focus-within:ring-1 focus-within:ring-accent">
                                                <input id="retention_days" name="retention_days" type="number" min="1" max="3650" class="min-w-0 flex-1 border-0 bg-transparent font-mono text-base font-bold focus:ring-0" value="{{ $retention }}">
                                                <span class="flex items-center border-l border-line bg-surface-2 px-3 text-sm font-bold text-ink-muted">days</span>
                                            </div>
                                            <p class="{{ $help }}">Backups older than this are deleted by <code>backup:cleanup</code> (scheduled daily).</p>
                                            <x-input-error :messages="$errors->get('retention_days')" class="mt-1.5" />
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <label for="alert_email" class="{{ $fieldLabel }}">Alert email</label>
                                            <input id="alert_email" name="alert_email" type="email" class="{{ $input }}" value="{{ $get('backup.alert_email') }}">
                                            <p class="{{ $help }}">Where backup failures and health-check warnings are sent. Leave blank to disable email alerts.</p>
                                            <x-input-error :messages="$errors->get('alert_email')" class="mt-1.5" />
                                        </div>
                                    </div>
                                    <div data-backup-status @class([
                                        'flex items-center gap-3 rounded-2xl px-4 py-3 text-sm',
                                        'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300' => $lastBackup?->status === 'completed',
                                        'bg-red-50 text-red-800 dark:bg-red-500/10 dark:text-red-300' => $lastBackup && $lastBackup->status !== 'completed',
                                        'bg-surface-2 text-ink-muted' => ! $lastBackup,
                                    ])>
                                        <span @class(['h-2.5 w-2.5 flex-none rounded-full', 'bg-emerald-600' => $lastBackup?->status === 'completed', 'bg-red-600' => $lastBackup && $lastBackup->status !== 'completed', 'bg-slate-400' => ! $lastBackup])></span>
                                        @if ($lastBackup)
                                            <span><strong>{{ $lastBackup->status === 'completed' ? 'Last backup worked' : 'Last backup failed' }}</strong> · {{ $lastBackup->created_at?->isToday() ? 'today' : $lastBackup->created_at?->format('j M') }} {{ $lastBackup->created_at?->format('H:i') }} · {{ $backupsKept }} kept</span>
                                        @else
                                            <span><strong>No backups yet.</strong> The first one runs tonight.</span>
                                        @endif
                                    </div>
                                    @break
                            @endswitch
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line bg-surface-2 px-5 py-3.5">
                            <span class="text-[13px] text-ink-muted">Changes apply as soon as you save.</span>
                            <button type="submit" class="inline-flex h-11 items-center rounded-xl bg-[#0b1e3f] px-5 text-sm font-bold text-white hover:bg-[#13294f]">Save {{ $label }} settings</button>
                        </div>
                    </form>
                </section>
            @endforeach

            @if ($security)
                <div x-show="tab === 'security'" x-cloak data-settings-section="security">
                    @include('settings._security', $security)
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
