<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ auth()->user()?->theme_preference === 'dark' ? 'dark' : '' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ ($header ?? null) ? $header . ' — ' : '' }}{{ \App\Models\Setting::get('branding.business_name', config('app.name')) }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles

        <script>
            // Mirrors resources/views/components/status-pill.blade.php's tone/class
            // map exactly, so a live-patched pill is indistinguishable from one
            // that was server-rendered on page load.
            window.STATUS_PILL_TONES = {
                received: 'neutral', refunded: 'neutral', closed: 'neutral', pending_review: 'neutral', paused: 'neutral', normal: 'neutral',
                wash: 'active',
                under_investigation: 'active', approved: 'active', partially_refunded: 'active', scheduled: 'active', partial: 'active',
                completed: 'success', resolved: 'success', active: 'success', collected: 'success', paid: 'success', collection: 'success',
                cancelled: 'critical', rejected: 'critical', subscription_cancelled: 'critical', unpaid: 'critical', high: 'critical',
            };
            window.STATUS_PILL_CLASSES = {
                neutral: 'bg-pill-bg text-pill-ink',
                active: 'bg-accent-soft text-accent-ink',
                success: 'bg-success-soft text-success',
                critical: 'bg-critical-soft text-critical',
            };
            // 'collection' (order status) reads as "Collected" -- mirrors the
            // $labels override in status-pill.blade.php.
            window.STATUS_PILL_LABELS = { collection: 'Collected' };
            window.applyStatusPill = function (el, status) {
                if (! el) return;
                const tone = window.STATUS_PILL_TONES[status] || 'neutral';
                el.className = 'inline-flex items-center gap-1.5 font-mono text-xs font-semibold px-2.5 py-1 rounded-full ' + window.STATUS_PILL_CLASSES[tone];
                el.textContent = window.STATUS_PILL_LABELS[status] || (status.charAt(0).toUpperCase() + status.slice(1).replace(/_/g, ' '));
            };
        </script>
    </head>
    <body
        class="font-sans antialiased bg-bg text-ink h-screen overflow-hidden"
        x-data="{
            sidebarOpen: false,
            collapsed: false,
            isLgUp: false,
            get effectiveCollapsed() { return this.collapsed && this.isLgUp; },
        }"
        x-init="
            collapsed = localStorage.getItem('sidebar-collapsed') === 'true';
            $watch('collapsed', v => localStorage.setItem('sidebar-collapsed', v));

            let lgQuery = window.matchMedia('(min-width: 1024px)');
            isLgUp = lgQuery.matches;
            lgQuery.addEventListener('change', e => isLgUp = e.matches);
        "
    >
        <x-toast />
        <div class="h-full flex flex-col">

            <!-- Top nav -->
            {{-- One navy top bar on every page, matching the sidebar. --}}
            <header class="h-16 flex-none bg-[#0b1e3f] text-white flex items-center px-4 gap-4" data-navy-bar>
                <div class="flex items-center gap-4 lg:flex-none transition-all duration-300 h-16 -ml-4 pl-4 bg-[#0b1e3f] text-white" :class="collapsed ? 'lg:w-16' : 'lg:w-64'">
                    <button class="lg:hidden text-white/75 hover:text-white" @click="sidebarOpen = !sidebarOpen" aria-label="Toggle navigation">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>

                    <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-2 font-bold text-white">
                        @if ($logoUrl = \App\Support\MediaUrl::temporary(\App\Models\Setting::get('branding.logo_path')))
                            <img src="{{ $logoUrl }}" alt="" class="w-7 h-7 rounded object-cover flex-none">
                        @else
                            <span class="w-7 h-7 rounded bg-accent-soft text-accent-ink flex items-center justify-center text-sm font-bold flex-none">
                                {{ Str::substr(\App\Models\Setting::get('branding.business_name', config('app.name')), 0, 1) }}
                            </span>
                        @endif
                        <span class="hidden sm:inline" x-show="!effectiveCollapsed">{{ \App\Models\Setting::get('branding.business_name', config('app.name')) }}</span>
                    </a>
                </div>

                <div class="flex-1 h-16 border-b border-white/10 flex items-center gap-4">
                    @isset($header)
                        <div class="hidden sm:flex items-center gap-3">
                            <button
                                type="button"
                                @click="collapsed = !collapsed"
                                :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                                class="hidden lg:flex items-center justify-center w-8 h-8 flex-none rounded-lg text-white/70 hover:bg-white/10 hover:text-white"
                            >
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 transition-transform" :class="collapsed && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 19l-7-7 7-7M19 19l-7-7 7-7" />
                                </svg>
                            </button>
                            <h1 class="text-base font-semibold text-white">{{ $header }}</h1>
                            @isset($headerActions)
                                {{ $headerActions }}
                            @endisset
                        </div>
                    @endisset

                    <div class="ml-auto flex items-center gap-3">
                    <div
                        class="relative"
                        x-data="{
                            open: false,
                            // UNREAD only (AppServiceProvider's bell composer), and the
                            // true unread count -- not just among the ones loaded.
                            items: @js($bellItems ?? []),
                            unread: @js($bellUnreadCount ?? 0),
                            get badge() { return this.unread > 9 ? '9+' : this.unread; },
                            init() {
                                @auth
                                    window.Echo.private('notifications.{{ auth()->id() }}').listen('.notification.created', (e) => {
                                        this.items.unshift({ id: e.id, title: e.title, body: e.body, is_read: false, time: 'just now' });
                                        this.unread++;
                                    });
                                @endauth
                                // Clicked (read) ones stay, greyed, while the bell is open;
                                // they drop out once it closes.
                                this.$watch('open', (isOpen) => {
                                    if (! isOpen) this.items = this.items.filter(i => ! i.is_read);
                                });
                            },
                            csrfHeaders() {
                                return { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' };
                            },
                            markRead(item) {
                                if (item.is_read) return;
                                item.is_read = true;
                                this.unread = Math.max(0, this.unread - 1);
                                fetch(`/notifications/${item.id}/read`, { method: 'POST', headers: this.csrfHeaders() });
                            },
                            markAllRead() {
                                this.items.forEach(i => i.is_read = true);
                                this.unread = 0;
                                fetch('/notifications/read-all', { method: 'POST', headers: this.csrfHeaders() });
                            },
                        }"
                        @click.outside="open = false"
                    >
                        <button type="button" @click="open = !open" class="relative w-9 h-9 rounded-full bg-white/10 text-white/80 hover:text-white hover:bg-white/20 flex items-center justify-center" aria-label="Notifications">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                            <span x-show="unread > 0" x-cloak x-text="badge" class="absolute -top-1 -right-1 min-w-[1rem] h-4 px-0.5 rounded-full bg-critical text-white text-[10px] font-mono font-bold flex items-center justify-center border-2 border-[#0b1e3f]"></span>
                        </button>

                        <div x-show="open" x-cloak x-transition class="absolute right-0 mt-2 w-80 bg-surface border border-line rounded-xl shadow-lg z-30 max-h-96 overflow-y-auto">
                            <div class="flex items-center justify-between px-4 py-2.5 border-b border-line">
                                <span class="text-xs font-mono uppercase tracking-wide text-ink-faint">Notifications</span>
                                <button type="button" @click="markAllRead()" x-show="unread > 0" class="text-xs text-accent-ink hover:underline">Mark all read</button>
                            </div>
                            <template x-if="items.length === 0">
                                <div class="flex flex-col items-center gap-1.5 px-4 py-6 text-center">
                                    <span class="w-9 h-9 rounded-full bg-emerald-500/10 text-emerald-600 flex items-center justify-center">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                                    </span>
                                    <p class="text-sm font-medium text-ink">You're all caught up</p>
                                    <p class="text-xs text-ink-faint">No unread notifications.</p>
                                </div>
                            </template>
                            <template x-for="item in items" :key="item.id">
                                <button type="button" @click="markRead(item)" class="w-full text-left px-4 py-3 border-b border-line hover:bg-surface-2 transition-opacity" :class="item.is_read ? 'opacity-50' : 'bg-accent-soft'">
                                    <div class="flex items-center gap-2">
                                        <span class="w-1.5 h-1.5 rounded-full flex-none" :class="item.is_read ? 'bg-transparent' : 'bg-accent'"></span>
                                        <span class="text-sm font-semibold text-ink" x-text="item.title"></span>
                                    </div>
                                    <p class="text-xs text-ink-muted mt-1" x-text="item.body"></p>
                                    <p class="text-xs text-ink-faint mt-1" x-text="item.time"></p>
                                </button>
                            </template>
                            <a href="{{ route('notifications.index') }}" wire:navigate class="block px-4 py-2.5 text-center text-xs font-semibold text-accent-ink hover:bg-surface-2 border-t border-line sticky bottom-0 bg-surface">View all notifications</a>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('theme.update') }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="w-9 h-9 rounded-full bg-white/10 text-white/80 hover:text-white hover:bg-white/20 flex items-center justify-center" aria-label="Toggle theme">
                            @if (auth()->user()?->theme_preference === 'dark')
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.4 6.4l-.7-.7M6.3 6.3l-.7-.7m12.8 0l-.7.7M6.3 17.7l-.7.7M16 12a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                            @else
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" /></svg>
                            @endif
                        </button>
                    </form>

                    <x-dropdown align="right" width="48">
                        <x-slot name="trigger">
                            <button class="flex items-center gap-2 text-sm text-white/80 hover:text-white">
                                <span class="w-8 h-8 rounded-full bg-white text-[#0b1e3f] flex items-center justify-center text-xs font-bold">
                                    {{ Str::substr(auth()->user()->name ?? '?', 0, 1) }}
                                </span>
                            </button>
                        </x-slot>
                        <x-slot name="content">
                            <x-dropdown-link :href="route('profile.edit')" wire:navigate>{{ __('Profile') }}</x-dropdown-link>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                                    {{ __('Log Out') }}
                                </x-dropdown-link>
                            </form>
                        </x-slot>
                    </x-dropdown>
                    </div>
                </div>
            </header>

            <div class="flex-1 flex min-h-0">

                <!-- Sidebar -->
                <aside
                    class="flex-none w-64 bg-[#0b1e3f] border-r border-white/10 overflow-y-auto fixed lg:static inset-y-16 left-0 z-20 transition-all lg:translate-x-0"
                    :class="[sidebarOpen ? 'translate-x-0' : '-translate-x-full', collapsed ? 'lg:w-16' : 'lg:w-64']"
                >
                    <nav class="p-3 flex flex-col gap-1">
                        @foreach (\App\Support\NavItems::all() as $item)
                            @if ($item['permission'] === null || auth()->user()?->can($item['permission']))
                                @if (isset($item['children']))
                                    <div
                                        x-data="{ open: {{ request()->routeIs('catalog.*') ? 'true' : 'false' }}, hovered: false }"
                                        @mouseenter="effectiveCollapsed && (hovered = true)"
                                        @mouseleave="hovered = false"
                                        class="relative"
                                    >
                                        <button
                                            @click="! effectiveCollapsed && (open = !open)"
                                            title="{{ $item['label'] }}"
                                            class="w-full flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium text-white/75 hover:bg-white/10 hover:text-white"
                                            :class="effectiveCollapsed && 'justify-center px-0'"
                                        >
                                            <x-nav-icon :name="$item['icon']" />
                                            <span x-show="!effectiveCollapsed">{{ $item['label'] }}</span>
                                            <svg x-show="!effectiveCollapsed" xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 ml-auto transition-transform" :class="open && 'rotate-90'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                                        </button>

                                        <div x-show="!effectiveCollapsed && open" class="pl-8 flex flex-col gap-1 mt-1">
                                            @foreach ($item['children'] as $child)
                                                @if (auth()->user()?->can($child['permission']))
                                                    <a href="{{ route($child['route']) }}" wire:navigate class="px-3 py-1.5 rounded-lg text-sm {{ request()->routeIs($child['route']) ? 'bg-white text-[#0b1e3f] font-semibold' : 'text-white/75 hover:bg-white/10 hover:text-white' }}">
                                                        {{ $child['label'] }}
                                                    </a>
                                                @endif
                                            @endforeach
                                        </div>

                                        <div x-show="effectiveCollapsed && hovered" x-cloak x-transition.opacity class="absolute left-full top-0 ml-2 w-44 bg-surface border border-line rounded-lg shadow-lg py-1.5 z-30">
                                            <div class="px-3 py-1 text-xs font-mono uppercase tracking-wide text-ink-faint">{{ $item['label'] }}</div>
                                            @foreach ($item['children'] as $child)
                                                @if (auth()->user()?->can($child['permission']))
                                                    <a href="{{ route($child['route']) }}" wire:navigate class="block px-3 py-1.5 text-sm {{ request()->routeIs($child['route']) ? 'bg-accent-soft text-accent-ink font-semibold' : 'text-ink-muted hover:bg-surface-2' }}">
                                                        {{ $child['label'] }}
                                                    </a>
                                                @endif
                                            @endforeach
                                        </div>
                                    </div>
                                @else
                                    <a
                                        href="{{ route($item['route']) }}"
                                        wire:navigate
                                        title="{{ $item['label'] }}"
                                        class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium {{ request()->routeIs($item['route']) ? 'bg-white text-[#0b1e3f] font-semibold' : 'text-white/75 hover:bg-white/10 hover:text-white' }}"
                                        :class="effectiveCollapsed && 'justify-center px-0'"
                                    >
                                        <x-nav-icon :name="$item['icon']" />
                                        <span x-show="!effectiveCollapsed">{{ $item['label'] }}</span>
                                    </a>
                                @endif
                            @endif
                        @endforeach

                        @php $adminItems = collect(\App\Support\NavItems::adminOnly())->filter(fn ($i) => auth()->user()?->can($i['permission'])); @endphp
                        @if ($adminItems->isNotEmpty())
                            <div class="h-px bg-white/10 my-3"></div>
                            @foreach ($adminItems as $item)
                                <a
                                    href="{{ route($item['route']) }}"
                                    wire:navigate
                                    title="{{ $item['label'] }}"
                                    class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium {{ request()->routeIs($item['route']) ? 'bg-white text-[#0b1e3f] font-semibold' : 'text-white/75 hover:bg-white/10 hover:text-white' }}"
                                    :class="effectiveCollapsed && 'justify-center px-0'"
                                >
                                    <x-nav-icon :name="$item['icon']" />
                                    <span x-show="!effectiveCollapsed">{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        @endif
                    </nav>
                </aside>

                <div class="flex-1 min-w-0 flex flex-col min-h-0">
                    <main class="flex-1 p-6 overflow-y-auto">
                        {{ $slot }}
                    </main>
                </div>
            </div>
        </div>
        @livewireScripts
    </body>
</html>
