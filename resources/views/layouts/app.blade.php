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
        @php
            $businessName = \App\Models\Setting::get('branding.business_name', config('app.name'));
            $kinds = \App\Support\NotificationPresenter::KINDS;
            $me = auth()->user();
            $navBadges = $navBadges ?? [];
            $initials = collect(preg_split('/\s+/', trim($me->name ?? '?')))->filter()->take(2)->map(fn ($w) => Str::upper(Str::substr($w, 0, 1)))->implode('') ?: '?';
        @endphp
        <x-toast />
        <div class="h-full flex flex-col">

            <!-- Top nav -->
            {{-- One navy top bar on every page, matching the sidebar. --}}
            <header class="h-16 flex-none bg-[#0b1e3f] text-white flex items-center px-4 gap-4 border-b border-white/10" data-navy-bar>
                <div class="flex items-center gap-3 lg:flex-none transition-all duration-300" :class="collapsed ? 'lg:w-11' : 'lg:w-56'">
                    <button class="lg:hidden text-white/75 hover:text-white" @click="sidebarOpen = !sidebarOpen" aria-label="Toggle navigation">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>

                    <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-2.5 font-bold text-white min-w-0">
                        @if ($logoUrl = \App\Support\MediaUrl::temporary(\App\Models\Setting::get('branding.logo_path')))
                            <img src="{{ $logoUrl }}" alt="" class="w-8 h-8 rounded-[9px] object-cover flex-none">
                        @else
                            <span class="w-8 h-8 rounded-[9px] bg-white text-[#0b1e3f] flex items-center justify-center text-sm font-extrabold flex-none">
                                {{ Str::substr($businessName, 0, 1) }}
                            </span>
                        @endif
                        <span class="hidden sm:inline truncate" x-show="!effectiveCollapsed">{{ $businessName }}</span>
                    </a>
                </div>

                <div class="flex-1 min-w-0 flex items-center gap-4">
                    <button
                        type="button"
                        @click="collapsed = !collapsed"
                        :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                        :title="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                        class="hidden lg:flex items-center justify-center w-[34px] h-[34px] flex-none rounded-[9px] bg-white/[.08] text-[#c7d2e5] hover:bg-white/15 hover:text-white"
                        data-collapse-toggle
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-[18px] h-[18px] transition-transform" :class="collapsed && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 19l-7-7 7-7M19 19l-7-7 7-7" /></svg>
                    </button>
                    @isset($header)
                        <div class="hidden sm:flex items-center gap-3 min-w-0">
                            <h1 class="text-base font-semibold text-white truncate">{{ $header }}</h1>
                            @isset($headerActions)
                                {{ $headerActions }}
                            @endisset
                        </div>
                    @endisset

                    <div class="ml-auto flex items-center gap-2.5">
                    <div
                        class="relative"
                        data-bell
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
                                        this.items.unshift({ id: e.id, title: e.title, body: e.body, is_read: false, time: 'now', kind: e.kind || 'other', url: e.url || null });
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
                                if (! item.is_read) {
                                    item.is_read = true;
                                    this.unread = Math.max(0, this.unread - 1);
                                    fetch(`/notifications/${item.id}/read`, { method: 'POST', headers: this.csrfHeaders() });
                                }
                                if (item.url) {
                                    this.open = false;
                                    window.Livewire ? window.Livewire.navigate(item.url) : (window.location = item.url);
                                }
                            },
                            markAllRead() {
                                this.items.forEach(i => i.is_read = true);
                                this.unread = 0;
                                fetch('/notifications/read-all', { method: 'POST', headers: this.csrfHeaders() });
                            },
                        }"
                        @click.outside="open = false"
                        @keydown.escape.window="open = false"
                    >
                        <button type="button" @click="open = !open" class="relative w-9 h-9 rounded-full bg-white/10 text-white/80 hover:text-white hover:bg-white/20 flex items-center justify-center" aria-label="Notifications" :aria-expanded="open">
                            <x-nav-icon name="bell" class="w-[18px] h-[18px]" stroke-width="2" />
                            <span x-show="unread > 0" x-cloak x-text="badge" class="absolute -top-1 -right-1 min-w-[1.125rem] h-[1.125rem] px-0.5 rounded-full bg-critical text-white text-[10px] font-mono font-bold flex items-center justify-center border-2 border-[#0b1e3f]"></span>
                        </button>

                        <section x-show="open" x-cloak x-transition aria-label="Notifications" class="absolute right-0 mt-2 w-[22rem] max-w-[calc(100vw-2rem)] bg-surface border border-line rounded-2xl shadow-xl z-30 overflow-hidden flex flex-col max-h-[32rem]">
                            <div class="flex items-center justify-between gap-2 px-4 py-3 border-b border-line">
                                <div class="flex items-center gap-2">
                                    <h2 class="text-base font-extrabold text-ink">Notifications</h2>
                                    <span x-show="unread > 0" x-cloak class="text-xs font-bold px-2 py-0.5 rounded-full bg-critical-soft text-critical"><span x-text="unread"></span> new</span>
                                </div>
                                <button type="button" @click="markAllRead()" x-show="unread > 0" class="h-8 px-2.5 rounded-lg bg-surface-2 text-ink text-xs font-bold hover:bg-line">Mark all read</button>
                            </div>
                            <div class="overflow-y-auto">
                                <template x-if="items.length === 0">
                                    <div class="flex flex-col items-center gap-2 px-4 py-8 text-center">
                                        <span class="w-11 h-11 rounded-full bg-emerald-500/10 text-emerald-600 flex items-center justify-center">
                                            <x-nav-icon name="check" class="w-5 h-5" stroke-width="2.4" />
                                        </span>
                                        <p class="text-sm font-bold text-ink">You're all caught up</p>
                                    </div>
                                </template>
                                <template x-for="item in items" :key="item.id">
                                    <button type="button" @click="markRead(item)" class="w-full text-left px-4 py-3 border-b border-line flex items-start gap-3 hover:bg-surface-2 transition-opacity" :class="item.is_read && 'opacity-50'">
                                        @foreach ($kinds as $key => $kind)
                                            <span x-show="(item.kind || 'other') === @js($key)" class="w-[38px] h-[38px] rounded-[11px] flex items-center justify-center flex-none {{ $kind['tone'] }}">
                                                <x-nav-icon :name="$kind['icon']" class="w-[18px] h-[18px]" stroke-width="2" />
                                            </span>
                                        @endforeach
                                        <span class="flex-1 min-w-0">
                                            <span class="flex justify-between gap-2">
                                                <span class="text-sm font-bold text-ink" x-text="item.title"></span>
                                                <span class="text-xs text-ink-faint whitespace-nowrap" x-text="item.time"></span>
                                            </span>
                                            <span class="block text-[13px] text-ink-muted mt-0.5" x-text="item.body"></span>
                                        </span>
                                        <span class="w-2 h-2 rounded-full mt-1.5 flex-none" :class="item.is_read ? 'bg-transparent' : 'bg-accent'"></span>
                                    </button>
                                </template>
                            </div>
                            <a href="{{ route('notifications.index') }}" wire:navigate class="block px-4 py-3 text-center text-[13px] font-bold text-accent-ink bg-surface-2 hover:bg-line border-t border-line">View all notifications</a>
                        </section>
                    </div>

                    <form method="POST" action="{{ route('theme.update') }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="w-9 h-9 rounded-full bg-white/10 text-white/80 hover:text-white hover:bg-white/20 flex items-center justify-center" aria-label="Toggle theme">
                            @if ($me?->theme_preference === 'dark')
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.4 6.4l-.7-.7M6.3 6.3l-.7-.7m12.8 0l-.7.7M6.3 17.7l-.7.7M16 12a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                            @else
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" /></svg>
                            @endif
                        </button>
                    </form>

                    @if ($me)
                        <div class="relative" x-data="{ menu: false }" @click.outside="menu = false" @keydown.escape.window="menu = false" data-user-menu>
                            <button type="button" @click="menu = !menu" :aria-expanded="menu" aria-label="Your account" class="h-[42px] rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center gap-2.5 pl-1 pr-1 sm:pr-3">
                                <span class="w-[34px] h-[34px] rounded-full bg-amber-600 text-white text-xs font-extrabold flex items-center justify-center flex-none">{{ $initials }}</span>
                                <span class="hidden sm:block text-left leading-tight max-w-[10rem]">
                                    <span class="block text-[13px] font-bold truncate">{{ $me->name }}</span>
                                    <span class="block text-[11px] text-[#9fb0cc] truncate">{{ $me->getRoleNames()->first() ?? 'Staff' }}</span>
                                </span>
                                <svg xmlns="http://www.w3.org/2000/svg" class="hidden sm:block w-3.5 h-3.5 text-[#9fb0cc] transition-transform" :class="menu && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6" /></svg>
                            </button>
                            <div x-show="menu" x-cloak x-transition class="absolute right-0 mt-2 w-56 bg-surface text-ink border border-line rounded-[14px] shadow-xl overflow-hidden z-30">
                                <div class="px-3.5 py-3 border-b border-line">
                                    <p class="text-sm font-bold truncate">{{ $me->name }}</p>
                                    <p class="text-xs text-ink-muted truncate">{{ $me->email }}</p>
                                </div>
                                <a href="{{ route('profile.edit') }}" wire:navigate class="flex items-center gap-2.5 px-3.5 py-2.5 text-sm font-semibold hover:bg-surface-2">
                                    <x-nav-icon name="user" class="w-[17px] h-[17px]" stroke-width="2" />
                                    My profile
                                </a>
                                <form method="POST" action="{{ route('logout') }}" class="border-t border-line">
                                    @csrf
                                    <button type="submit" class="w-full flex items-center gap-2.5 px-3.5 py-2.5 text-sm font-semibold text-critical hover:bg-critical-soft">
                                        <x-nav-icon name="logout" class="w-[17px] h-[17px]" stroke-width="2" />
                                        Log out
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endif
                    </div>
                </div>
            </header>

            <div class="flex-1 flex min-h-0">

                <!-- Sidebar -->
                @php
                    $linkClass = fn (bool $on) => $on ? 'bg-white text-[#0b1e3f]' : 'text-white/75 hover:bg-white/10 hover:text-white';
                    $visible = collect(\App\Support\NavItems::all())->filter(fn ($i) => $i['permission'] === null || $me?->can($i['permission']));
                    $groups = collect(\App\Support\NavItems::GROUPS)
                        ->mapWithKeys(fn ($g) => [$g => $visible->where('group', $g)->values()])
                        ->put('Admin', collect(\App\Support\NavItems::adminOnly())->filter(fn ($i) => $me?->can($i['permission']))->values())
                        ->filter(fn ($items) => $items->isNotEmpty());
                @endphp
                <aside
                    class="flex-none w-64 bg-[#0b1e3f] text-white border-r border-white/10 fixed lg:static inset-y-16 left-0 z-20 transition-all lg:translate-x-0 flex flex-col"
                    :class="[sidebarOpen ? 'translate-x-0' : '-translate-x-full', collapsed ? 'lg:w-[4.75rem]' : 'lg:w-64']"
                    data-sidebar
                >
                    <nav aria-label="Main" class="flex-1 min-h-0 overflow-y-auto px-2.5 py-3 flex flex-col gap-1.5">
                        @foreach ($groups as $groupName => $items)
                            <div class="flex flex-col gap-0.5" data-nav-group="{{ $groupName }}">
                                <div x-show="!effectiveCollapsed" class="px-3 pt-1 pb-0.5 text-[11px] font-bold uppercase tracking-[.08em] text-[#7f93b5]">{{ $groupName }}</div>
                                <div x-show="effectiveCollapsed" x-cloak class="h-px bg-white/10 mx-2 my-1.5"></div>

                                @foreach ($items as $item)
                                    @php $badge = $navBadges[$item['label']] ?? null; @endphp
                                    @if (isset($item['children']))
                                        @php $kidActive = request()->routeIs('catalog.categories', 'catalog.packages'); @endphp
                                        <div
                                            x-data="{ open: {{ $kidActive ? 'true' : 'false' }}, hovered: false }"
                                            @mouseenter="effectiveCollapsed && (hovered = true)"
                                            @mouseleave="hovered = false"
                                            class="relative"
                                        >
                                            <button
                                                type="button"
                                                @click="! effectiveCollapsed && (open = !open)"
                                                title="{{ $item['label'] }}"
                                                :aria-expanded="open"
                                                class="w-full flex items-center gap-3 h-[38px] px-3 rounded-[10px] text-sm font-semibold {{ $linkClass($kidActive) }}"
                                                :class="effectiveCollapsed && 'justify-center px-0'"
                                            >
                                                <x-nav-icon :name="$item['icon']" class="w-5 h-5" stroke-width="1.9" />
                                                <span x-show="!effectiveCollapsed" class="flex-1 text-left whitespace-nowrap">{{ $item['label'] }}</span>
                                                <svg x-show="!effectiveCollapsed" xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 transition-transform" :class="open && 'rotate-90'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                                            </button>

                                            <div x-show="!effectiveCollapsed && open" class="pl-11 flex flex-col gap-0.5 mt-0.5">
                                                @foreach ($item['children'] as $child)
                                                    @if ($me?->can($child['permission']))
                                                        <a href="{{ route($child['route']) }}" wire:navigate @if (request()->routeIs($child['route'])) aria-current="page" @endif class="h-[34px] flex items-center px-2.5 rounded-[9px] text-[13px] font-semibold {{ request()->routeIs($child['route']) ? 'bg-white/15 text-white' : 'text-white/70 hover:bg-white/10 hover:text-white' }}">
                                                            {{ $child['label'] }}
                                                        </a>
                                                    @endif
                                                @endforeach
                                            </div>

                                            <div x-show="effectiveCollapsed && hovered" x-cloak x-transition.opacity class="absolute left-full top-0 ml-2 w-44 bg-surface border border-line rounded-lg shadow-lg py-1.5 z-30">
                                                <div class="px-3 py-1 text-xs font-mono uppercase tracking-wide text-ink-faint">{{ $item['label'] }}</div>
                                                @foreach ($item['children'] as $child)
                                                    @if ($me?->can($child['permission']))
                                                        <a href="{{ route($child['route']) }}" wire:navigate class="block px-3 py-1.5 text-sm {{ request()->routeIs($child['route']) ? 'bg-accent-soft text-accent-ink font-semibold' : 'text-ink-muted hover:bg-surface-2' }}">
                                                            {{ $child['label'] }}
                                                        </a>
                                                    @endif
                                                @endforeach
                                            </div>
                                        </div>
                                    @else
                                        @php $on = request()->routeIs($item['route']); @endphp
                                        <a
                                            href="{{ route($item['route']) }}"
                                            wire:navigate
                                            title="{{ $item['label'] }}{{ $badge ? ' · '.$badge['count'].' '.$badge['label'] : '' }}"
                                            @if ($on) aria-current="page" @endif
                                            class="relative flex items-center gap-3 h-[38px] px-3 rounded-[10px] text-sm font-semibold {{ $linkClass($on) }}"
                                            :class="effectiveCollapsed && 'justify-center px-0'"
                                        >
                                            {{-- Collapsed: the number is pinned to the icon's corner, red and ringed so it reads clearly. --}}
                                            <span class="relative flex flex-none">
                                                <x-nav-icon :name="$item['icon']" class="w-5 h-5" stroke-width="1.9" />
                                                @if ($badge)
                                                    <span x-show="effectiveCollapsed" x-cloak data-nav-dot="{{ $item['label'] }}" class="absolute -top-[9px] -right-[11px] min-w-5 h-5 px-1 rounded-full bg-red-600 text-white text-[11px] font-extrabold leading-none flex items-center justify-center border-2 {{ $on ? 'border-white' : 'border-[#0b1e3f]' }}">{{ $badge['count'] > 99 ? '99+' : $badge['count'] }}</span>
                                                @endif
                                            </span>
                                            <span x-show="!effectiveCollapsed" class="flex-1 whitespace-nowrap">{{ $item['label'] }}</span>
                                            @if ($badge)
                                                <span x-show="!effectiveCollapsed" data-nav-badge="{{ $item['label'] }}" class="text-[11px] font-bold px-2 py-0.5 rounded-full whitespace-nowrap {{ $on ? 'bg-[#0b1e3f] text-white' : 'bg-white/[.12] text-white' }}">{{ $badge['count'] }} {{ $badge['label'] }}</span>
                                            @endif
                                        </a>
                                    @endif
                                @endforeach
                            </div>
                        @endforeach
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
