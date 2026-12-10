<x-app-layout>
    <x-slot name="header">My profile</x-slot>

    @php
        $initials = collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($w) => Str::upper(Str::substr($w, 0, 1)))->implode('') ?: '?';
        $role = $user->getRoleNames()->first() ?? 'Staff';
        $pwErrors = $errors->updatePassword->any();

        // Password expiry: how far through its life the password is.
        $daysLeft = $expiresAt ? max(0, (int) now()->startOfDay()->diffInDays($expiresAt->copy()->startOfDay(), false)) : null;
        $used = $expiresAt && $expiryDays > 0 ? min(100, max(0, (int) round(($expiryDays - $daysLeft) / $expiryDays * 100))) : 0;
        $soon = $daysLeft !== null && $daysLeft <= 14;
        $changedAgo = $user->password_changed_at?->diffForHumans() ?? 'never';
    @endphp

    <div class="max-w-5xl mx-auto flex flex-col gap-4" x-data="{ pwOpen: @js($pwErrors) }" @keydown.escape.window="pwOpen = false">

        {{-- Header card --}}
        <section class="relative overflow-hidden bg-[#0b1e3f] text-white rounded-[20px] px-6 py-5 flex flex-col md:flex-row md:items-center gap-5" data-me-header>
            <svg class="absolute -right-5 -top-5 opacity-[.18] pointer-events-none" width="260" height="160" viewBox="0 0 260 160" fill="none" aria-hidden="true"><circle cx="200" cy="40" r="60" stroke="#fff" stroke-width="1.5"/><circle cx="120" cy="110" r="26" stroke="#fff" stroke-width="1.5"/><circle cx="240" cy="130" r="16" stroke="#fff" stroke-width="1.5"/></svg>
            <div class="flex items-center gap-5 flex-1 min-w-0">
                <span class="w-[76px] h-[76px] rounded-full bg-amber-600 text-white text-[26px] font-extrabold flex items-center justify-center flex-none ring-[5px] ring-white/15">{{ $initials }}</span>
                <div class="min-w-0">
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h2 class="text-[22px] font-extrabold truncate">{{ $user->name }}</h2>
                        <span class="text-xs font-bold px-2.5 py-0.5 rounded-full bg-white/15">{{ $role }}</span>
                    </div>
                    <p class="text-sm text-[#c7d2e5] mt-1 truncate">{{ $user->email }}</p>
                </div>
            </div>
            <div class="relative flex gap-2.5">
                <div class="bg-white/[.08] rounded-[14px] px-3.5 py-2.5 min-w-[8rem]">
                    <div class="text-[11px] font-bold uppercase tracking-[.06em] text-[#9fb0cc]">Last sign-in</div>
                    <div class="text-[15px] font-bold mt-0.5" data-last-login>
                        @if ($lastLogin)
                            {{ $lastLogin->isToday() ? 'Today '.$lastLogin->format('H:i') : ($lastLogin->isYesterday() ? 'Yesterday '.$lastLogin->format('H:i') : $lastLogin->format('j M H:i')) }}
                        @else
                            —
                        @endif
                    </div>
                </div>
                <div class="bg-white/[.08] rounded-[14px] px-3.5 py-2.5 min-w-[8rem]">
                    <div class="text-[11px] font-bold uppercase tracking-[.06em] text-[#9fb0cc]">Password</div>
                    <div class="text-[15px] font-bold mt-0.5">{{ $daysLeft !== null ? $daysLeft.' '.Str::plural('day', $daysLeft).' left' : 'No expiry' }}</div>
                </div>
            </div>
        </section>

        <div class="grid gap-4 lg:grid-cols-[1.25fr_1fr] items-start">
            {{-- My details: view, or edit in place with the pencil --}}
            @include('profile.partials.update-profile-information-form')

            <div class="flex flex-col gap-4">
                {{-- Password --}}
                <section class="bg-surface border border-line rounded-[18px] px-5 py-[18px]" data-me-password>
                    <div class="flex items-center gap-2.5">
                        <span class="w-9 h-9 rounded-[10px] bg-orange-50 text-orange-700 dark:bg-orange-500/15 dark:text-orange-300 flex items-center justify-center">
                            <x-nav-icon name="lock" class="w-[18px] h-[18px]" stroke-width="2" />
                        </span>
                        <h3 class="text-base font-extrabold text-ink flex-1">Password</h3>
                        @if ($daysLeft !== null)
                            <span class="text-xs font-bold px-2.5 py-0.5 rounded-full {{ $soon ? 'bg-orange-50 text-orange-700 dark:bg-orange-500/15 dark:text-orange-300' : 'bg-success-soft text-success' }}">{{ $soon ? 'Change soon' : 'Good' }}</span>
                        @endif
                    </div>
                    @if ($daysLeft !== null)
                        <div class="mt-3.5 h-2 rounded-full bg-surface-2 overflow-hidden"><div class="h-full rounded-full {{ $soon ? 'bg-amber-500' : 'bg-emerald-500' }}" style="width: {{ $used }}%"></div></div>
                        <div class="flex justify-between text-xs text-ink-muted mt-1.5"><span>Changed {{ $changedAgo }}</span><span>Expires in {{ $daysLeft }} {{ Str::plural('day', $daysLeft) }}</span></div>
                    @else
                        <p class="text-xs text-ink-muted mt-3">Changed {{ $changedAgo }}</p>
                    @endif
                    <button type="button" @click="pwOpen = true" data-open-password class="mt-3.5 w-full h-11 rounded-xl bg-[#0b1e3f] text-white text-sm font-bold inline-flex items-center justify-center gap-2 hover:bg-[#13294f]">
                        <x-nav-icon name="lock" class="w-4 h-4" stroke-width="2.2" />
                        Change password
                    </button>
                    @if (session('status') === 'password-updated')
                        <p role="status" class="mt-2.5 flex items-center gap-1.5 text-[13px] font-bold text-success"><x-nav-icon name="check" class="w-4 h-4" stroke-width="2.4" /> Password changed</p>
                    @endif
                </section>

                {{-- Look: light or dark --}}
                <section class="bg-surface border border-line rounded-[18px] px-5 py-[18px]" data-me-theme>
                    <h3 class="text-base font-extrabold text-ink mb-3">Look</h3>
                    <div class="grid grid-cols-2 gap-2.5">
                        @foreach (['light' => ['Light', 'bg-[#f4f6fa]', 'bg-white'], 'dark' => ['Dark', 'bg-[#0f172a]', 'bg-[#1e293b]']] as $key => [$label, $bg, $card])
                            @php $on = ($user->theme_preference ?? 'light') === $key; @endphp
                            <form method="POST" action="{{ route('theme.update') }}">
                                @csrf
                                @method('PATCH')
                                <button type="{{ $on ? 'button' : 'submit' }}" aria-pressed="{{ $on ? 'true' : 'false' }}" data-theme-tile="{{ $key }}" class="w-full rounded-[14px] p-2.5 bg-surface flex flex-col gap-2 border-2 {{ $on ? 'border-[#0b1e3f] dark:border-white cursor-default' : 'border-line hover:border-line-strong' }}">
                                    <span class="h-[54px] rounded-[9px] {{ $bg }} flex gap-1.5 p-2"><span class="w-[18px] rounded bg-[#0b1e3f]"></span><span class="flex-1 rounded {{ $card }}"></span></span>
                                    <span class="flex items-center justify-between text-sm font-bold text-ink">{{ $label }}@if ($on)<x-nav-icon name="check" class="w-4 h-4" stroke-width="2.6" />@endif</span>
                                </button>
                            </form>
                        @endforeach
                    </div>
                </section>
            </div>
        </div>

        {{-- My recent sign-ins --}}
        <section class="bg-surface border border-line rounded-[18px] overflow-hidden" data-me-logins>
            <div class="flex items-center gap-2.5 px-5 py-4 border-b border-line">
                <span class="w-9 h-9 rounded-[10px] bg-success-soft text-success flex items-center justify-center">
                    <x-nav-icon name="logout" class="w-[18px] h-[18px] rotate-180" stroke-width="2" />
                </span>
                <h3 class="text-base font-extrabold text-ink">My recent sign-ins</h3>
            </div>
            @forelse ($recentLogins as $login)
                <div class="flex items-center gap-3.5 px-5 py-3 border-b border-line last:border-0">
                    <span class="w-2.5 h-2.5 rounded-full flex-none {{ $login['ok'] ? 'bg-emerald-500' : 'bg-red-600' }}" aria-hidden="true"></span>
                    <span class="flex-1 min-w-0 text-sm font-semibold text-ink truncate">{{ $login['device'] }}</span>
                    <span class="hidden sm:inline font-mono text-xs text-ink-muted">{{ $login['ip'] }}</span>
                    <span class="text-[13px] text-ink-muted w-32 text-right">{{ $login['when'] }}</span>
                    <span class="text-xs font-bold px-2.5 py-0.5 rounded-full w-[4.5rem] text-center {{ $login['ok'] ? 'bg-success-soft text-success' : 'bg-critical-soft text-critical' }}">{{ $login['result'] }}</span>
                </div>
            @empty
                <p class="px-5 py-8 text-center text-sm text-ink-faint">No sign-ins recorded yet.</p>
            @endforelse
        </section>

        {{-- No "Delete account": staff are deactivated by an Admin, never deleted -- every order, payment and audit row they touched keeps their name. --}}

        {{-- Change password pop-up; reopens by itself if the save failed. --}}
        <div x-show="pwOpen" x-cloak class="fixed inset-0 z-50 flex items-start sm:items-center justify-center overflow-y-auto p-4" role="dialog" aria-modal="true" aria-labelledby="me-pw-title">
            <div x-show="pwOpen" x-transition.opacity class="fixed inset-0 bg-[#0b1e3f]/50 backdrop-blur-sm" @click="pwOpen = false"></div>
            <div x-show="pwOpen" x-transition data-me-password-modal class="relative w-full max-w-md rounded-[20px] border border-line bg-surface shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between gap-3 px-5 py-4 bg-[#0b1e3f] text-white">
                    <h3 id="me-pw-title" class="text-base font-extrabold">Change password</h3>
                    <button type="button" @click="pwOpen = false" class="w-8 h-8 inline-flex items-center justify-center rounded-[9px] bg-white/10 hover:bg-white/20" aria-label="Close">
                        <x-nav-icon name="x" class="w-4 h-4" stroke-width="2.4" />
                    </button>
                </div>
                <div class="p-5">
                    @include('profile.partials.update-password-form')
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
