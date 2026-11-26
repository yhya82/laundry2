<x-app-layout>
    <x-slot name="header">{{ $user->name }}</x-slot>

    @php
        $isSelf = $user->id === auth()->id();
        // Only an Admin can change an Admin (UserPolicy) -- hides the edit,
        // roles and deactivate controls on an Admin's page for everyone else.
        $canManage = auth()->user()->can('manage', $user);
        $editBag = $errors->getBag("editUser{$user->id}");
        $passwordBag = $errors->getBag("setPassword{$user->id}");

        // Password status, most urgent first: [text, pill colours].
        $expiresAt = $user->passwordExpiresAt();
        [$pwText, $pwTone] = match (true) {
            (bool) $user->must_change_password => ['Temporary: must be changed at next sign-in', 'bg-amber-500/10 text-amber-600 ring-amber-500/25'],
            $user->passwordExpired() => ['Expired: must be changed at next sign-in', 'bg-red-500/10 text-red-600 ring-red-500/25'],
            $user->password_changed_at !== null => ['Changed '.$user->password_changed_at->diffForHumans(), 'bg-emerald-500/10 text-emerald-600 ring-emerald-500/25'],
            default => ['Not recorded', 'bg-slate-500/10 text-slate-500 ring-slate-500/25'],
        };
        $pwSub = ! $user->must_change_password && ! $user->passwordExpired() && $expiresAt
            ? 'Expires '.$expiresAt->format('j M Y').' ('.$expiresAt->diffForHumans().')'
            : null;

        $toneChip = [
            'emerald' => 'bg-emerald-500/10 text-emerald-600',
            'sky' => 'bg-sky-500/10 text-sky-600',
            'red' => 'bg-red-500/10 text-red-600',
            'violet' => 'bg-violet-500/10 text-violet-600',
        ];
        $actionIcon = [
            'created' => 'M12 4.5v15m7.5-7.5h-15',
            'updated' => 'm16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z',
            'deleted' => 'm14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0',
            'role' => 'M9 12.75 11.25 15 15 9.75m-3-7.04A11.96 11.96 0 0 1 3.6 6 12 12 0 0 0 3 9.75c0 5.59 3.82 10.29 9 11.62 5.18-1.33 9-6.03 9-11.62 0-1.31-.21-2.57-.6-3.75h-.15c-3.2 0-6.1-1.25-8.25-3.29Z',
        ];

        // Detail rows: label, value view, icon path, icon colour.
        $icons = [
            'name' => 'M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.12a7.5 7.5 0 0 1 15 0A17.93 17.93 0 0 1 12 21.75c-2.68 0-5.22-.58-7.5-1.63Z',
            'email' => 'M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.24a2.25 2.25 0 0 1-1.07 1.92l-7.5 4.61a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.92V6.75',
            'phone' => 'M2.25 6.75c0 8.28 6.72 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.37c0-.52-.35-.97-.85-1.09l-4.42-1.1c-.44-.11-.9.05-1.17.41l-.97 1.29a1.13 1.13 0 0 1-1.21.42 12.04 12.04 0 0 1-7.14-7.14 1.13 1.13 0 0 1 .42-1.21l1.29-.97c.36-.27.52-.73.41-1.17l-1.1-4.42a1.13 1.13 0 0 0-1.09-.85H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z',
            'joined' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5',
            'login' => 'M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15M12 9l-3 3m0 0 3 3m-3-3h12.75',
            'password' => 'M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.03 5.91c-.56-.1-1.16.02-1.56.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.82c0-.6.24-1.17.66-1.59l6.41-6.41c.41-.4.53-1 .43-1.56A6 6 0 1 1 21.75 8.25Z',
            'devices' => 'M9 17.25v1.007a3 3 0 0 1-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0 1 15 18.257V17.25m6-12V15a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 15V5.25m18 0A2.25 2.25 0 0 0 18.75 3H5.25A2.25 2.25 0 0 0 3 5.25m18 0V12a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 12V5.25',
            'activity' => 'M3.75 3v11.25A2.25 2.25 0 0 0 6 16.5h2.25M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0 1 18 16.5h-2.25m-7.5 0h7.5m-7.5 0-1 3m8.5-3 1 3m0 0 .5 1.5m-.5-1.5h-9.5m0 0-.5 1.5M9 11.25v1.5M12 9v3.75m3-6v6.75',
        ];
        $pencil = 'inline-flex w-8 h-8 items-center justify-center rounded-lg bg-sky-500/10 text-sky-600 hover:bg-sky-500 hover:text-white transition-colors';
        $cancelBtn = 'inline-flex items-center rounded-lg border border-line-strong bg-surface px-3.5 py-2 text-sm font-medium text-ink-muted shadow-sm hover:bg-surface-2 hover:text-ink';
    @endphp

    <x-breadcrumbs :items="[
        ['label' => 'Users & Roles', 'url' => route('users.index')],
        ['label' => $user->name, 'url' => null],
    ]" />

    <div x-data="{ pwOpen: @js($passwordBag->any()) }" @keydown.escape.window="pwOpen = false">
        {{-- Header: a coloured band, then the person. --}}
        <div class="bg-surface border border-line rounded-2xl mb-5 shadow-sm overflow-hidden">
            <div class="h-20 bg-gradient-to-r from-sky-500/25 via-violet-500/20 to-emerald-500/20"></div>
            <div class="px-6 pb-6 pt-4">
                <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                    <div class="flex items-end gap-4 min-w-0">
                        {{-- Only the avatar rises into the band; a solid backing keeps the band from showing through. --}}
                        <span class="self-start -mt-12 flex-none rounded-full bg-surface ring-4 ring-surface shadow-md">
                            <x-user-avatar :user="$user" size="lg" class="!ring-0" />
                        </span>
                        <div class="min-w-0 pb-0.5">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="text-lg font-bold text-ink">{{ $user->name }}</h2>
                                @if ($isSelf)
                                    <span class="font-mono text-[10px] font-semibold uppercase tracking-wide px-1.5 py-0.5 rounded bg-accent-soft text-accent-ink">You</span>
                                @endif
                                <x-active-pill :active="$user->is_active" />
                            </div>
                            <div class="text-sm text-ink-muted mt-0.5 truncate">{{ $user->email }}</div>
                            <div class="flex flex-wrap gap-1.5 mt-2">
                                @foreach ($user->roles as $role)
                                    <x-role-pill :role="$role" />
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 flex-wrap">
                        @if ($isAdmin)
                            <button type="button" @click="pwOpen = true" class="inline-flex items-center gap-1.5 rounded-lg bg-amber-500/10 text-amber-600 px-4 py-2 text-sm font-semibold hover:bg-amber-500 hover:text-white transition-colors">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['password'] }}" /></svg>
                                Change password
                            </button>
                        @endif
                        @if (! $isSelf && $canManage)
                            <form method="POST" action="{{ route('users.toggleActive', $user) }}"
                                onsubmit="return confirm({{ \Illuminate\Support\Js::from($user->is_active
                                    ? "Deactivate {$user->name}? They won't be able to sign in, and they'll be signed out of every device right away."
                                    : "Activate {$user->name}? They'll be able to sign in again.") }})">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-1.5 text-sm font-semibold px-4 py-2 rounded-lg transition-colors {{ $user->is_active ? 'bg-red-500/10 text-red-600 hover:bg-red-500 hover:text-white' : 'bg-emerald-500/10 text-emerald-600 hover:bg-emerald-500 hover:text-white' }}">
                                    @if ($user->is_active)
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M22 10.5h-6m-2.25-4.125a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM4 19.235v-.11a6.375 6.375 0 0 1 12.75 0v.109A12.318 12.318 0 0 1 10.374 21c-2.331 0-4.512-.645-6.374-1.766Z" /></svg>
                                        Deactivate
                                    @else
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM3 19.235v-.11a6.375 6.375 0 0 1 12.75 0v.109A12.318 12.318 0 0 1 9.374 21c-2.331 0-4.512-.645-6.374-1.766Z" /></svg>
                                        Activate
                                    @endif
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
                @error('user') <p class="text-critical text-sm mt-3">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">
            {{-- Details: read-only; the pencil (top-right) edits it in place. --}}
            <div class="bg-surface border border-line rounded-2xl p-6 shadow-sm" x-data="{ editing: @js($editBag->any()) }">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-lg bg-sky-500/10 text-sky-600 flex items-center justify-center">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['name'] }}" /></svg>
                        </span>
                        <div class="font-mono text-xs uppercase tracking-wide text-ink font-bold">Details</div>
                    </div>
                    @if ($canManage)
                    <button type="button" x-show="! editing" @click="editing = true" class="{{ $pencil }}" title="Edit details" aria-label="Edit details">
                        <x-nav-icon name="edit" class="w-3.5 h-3.5" />
                    </button>
                    @endif
                </div>

                <div x-show="editing" x-cloak>
                    @include('users._details-form', ['user' => $user, 'prefix' => 'profile_edit', 'cancel' => 'editing = false'])
                </div>

                <dl x-show="! editing" class="divide-y divide-line text-sm">
                    @foreach ([
                        ['Full name', 'name', 'bg-sky-500/10 text-sky-600'],
                        ['Email', 'email', 'bg-indigo-500/10 text-indigo-600'],
                        ['Phone', 'phone', 'bg-teal-500/10 text-teal-600'],
                        ['Joined', 'joined', 'bg-orange-500/10 text-orange-600'],
                        ['Last sign-in', 'login', 'bg-violet-500/10 text-violet-600'],
                        ['Password', 'password', 'bg-amber-500/10 text-amber-600'],
                        ['Signed-in devices', 'devices', 'bg-emerald-500/10 text-emerald-600'],
                    ] as [$label, $key, $chip])
                        <div class="flex items-center gap-3 py-2.5">
                            <span class="w-7 h-7 rounded-lg flex items-center justify-center flex-none {{ $chip }}">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$key] }}" /></svg>
                            </span>
                            <dt class="text-ink-muted flex-none">{{ $label }}</dt>
                            <dd class="flex-1 min-w-0 text-right">
                                @switch($key)
                                    @case('name') <span class="text-ink font-medium">{{ $user->name }}</span> @break
                                    @case('email') <span class="text-ink break-all">{{ $user->email }}</span> @break
                                    @case('phone') <span class="text-ink font-mono text-xs">{{ $user->phone ? str_replace('+220', '+220 ', $user->phone) : '—' }}</span> @break
                                    @case('joined') <span class="text-ink">{{ $user->created_at?->format('j M Y') ?? '—' }}</span> @break
                                    @case('login')
                                        @if ($lastLogin)
                                            <div class="text-ink">{{ $lastLogin->created_at->diffForHumans() }}</div>
                                            <div class="text-xs text-ink-faint">{{ $lastLogin->created_at->format('j M Y, H:i') }}{{ $lastLogin->ip_address ? ' · '.$lastLogin->ip_address : '' }}</div>
                                        @else
                                            <span class="text-ink-faint">Never</span>
                                        @endif
                                        @break
                                    @case('password')
                                        <span class="inline-flex text-xs font-semibold px-2 py-0.5 rounded-full ring-1 {{ $pwTone }}">{{ $pwText }}</span>
                                        @if ($pwSub) <div class="text-xs text-ink-faint mt-1">{{ $pwSub }}</div> @endif
                                        @break
                                    @case('devices')
                                        <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-2 py-0.5 rounded-full ring-1 {{ $deviceCount ? 'bg-emerald-500/10 text-emerald-600 ring-emerald-500/25' : 'bg-slate-500/10 text-slate-500 ring-slate-500/25' }}">
                                            {{ $deviceCount ? $deviceCount.' '.Str::plural('device', $deviceCount) : 'None' }}
                                        </span>
                                        @if ($isAdmin)
                                            <a href="{{ route('settings.index', ['tab' => 'security', 'sec_tab' => 'devices', 'sess_user' => $user->id]) }}" class="block text-xs text-accent-ink hover:underline mt-1">View in Security Center</a>
                                        @endif
                                        @break
                                @endswitch
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </div>

            <div class="space-y-5">
                {{-- Roles: pills; the pencil edits them in place. --}}
                <div class="bg-surface border border-line rounded-2xl p-6 shadow-sm" x-data="{ editing: @js($errors->has('roles')) }">
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex items-center gap-2.5">
                            <span class="w-8 h-8 rounded-lg bg-violet-500/10 text-violet-600 flex items-center justify-center">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $actionIcon['role'] }}" /></svg>
                            </span>
                            <div class="font-mono text-xs uppercase tracking-wide text-ink font-bold">Roles</div>
                        </div>
                        @if ($canManage)
                        <button type="button" x-show="! editing" @click="editing = true" class="{{ $pencil }}" title="Edit roles" aria-label="Edit roles">
                            <x-nav-icon name="edit" class="w-3.5 h-3.5" />
                        </button>
                        @endif
                    </div>

                    <div x-show="! editing" class="flex flex-wrap gap-1.5">
                        @forelse ($user->roles as $role)
                            <x-role-pill :role="$role" class="!px-2.5 !py-1" />
                        @empty
                            <span class="text-sm text-ink-faint">No roles assigned.</span>
                        @endforelse
                    </div>

                    <form x-show="editing" x-cloak method="POST" action="{{ route('users.roles.update', $user) }}" class="space-y-4">
                        @csrf
                        @method('PUT')
                        <div class="flex flex-wrap gap-2">
                            @foreach ($roles as $role)
                                <label class="inline-flex items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm text-ink cursor-pointer hover:border-violet-500 has-[:checked]:border-violet-500 has-[:checked]:bg-violet-500/10 has-[:checked]:text-violet-600 transition-colors">
                                    <input type="checkbox" name="roles[]" value="{{ $role->name }}" class="rounded border-line-strong text-violet-600 focus:ring-violet-500" @checked($user->roles->contains('name', $role->name))>
                                    {{ $role->name }}
                                </label>
                            @endforeach
                        </div>
                        <x-input-error :messages="$errors->get('roles')" class="!text-xs" />
                        <div class="flex items-center gap-2">
                            <x-primary-button>Save roles</x-primary-button>
                            <button type="button" @click="editing = false" class="{{ $cancelBtn }}">Cancel</button>
                        </div>
                    </form>
                </div>

                {{-- Recent activity, in the Audit Log's sentences. --}}
                <div class="bg-surface border border-line rounded-2xl p-6 shadow-sm">
                    <div class="flex items-center justify-between mb-3">
                        <div class="flex items-center gap-2.5">
                            <span class="w-8 h-8 rounded-lg bg-emerald-500/10 text-emerald-600 flex items-center justify-center">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['activity'] }}" /></svg>
                            </span>
                            <div class="font-mono text-xs uppercase tracking-wide text-ink font-bold">Recent Activity</div>
                        </div>
                        @if (auth()->user()->can('audit.view'))
                            <a href="{{ route('audit.index', ['user' => $user->id]) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-accent-ink hover:underline">View all <x-nav-icon name="arrow-right" class="w-3 h-3" /></a>
                        @endif
                    </div>
                    @forelse ($recentActivity as $entry)
                        <div class="flex items-start gap-3 py-2.5 border-b border-line last:border-0">
                            <span class="w-7 h-7 rounded-lg flex items-center justify-center flex-none {{ $toneChip[$entry['tone']] ?? 'bg-slate-500/10 text-slate-500' }}">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $actionIcon[$entry['icon']] ?? $actionIcon['updated'] }}" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="text-sm text-ink">
                                    @if ($entry['link'])
                                        <a href="{{ $entry['link'] }}" class="hover:text-accent-ink hover:underline">{{ $entry['title'] }}</a>
                                    @else
                                        {{ $entry['title'] }}
                                    @endif
                                </div>
                                <div class="text-xs text-ink-faint mt-0.5">{{ $entry['module'] }} · <span title="{{ $entry['when'] }}">{{ $entry['ago'] }}</span></div>
                            </div>
                        </div>
                    @empty
                        <div class="flex flex-col items-center text-center py-6">
                            <span class="w-10 h-10 rounded-full bg-slate-500/10 text-slate-500 flex items-center justify-center mb-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['activity'] }}" /></svg>
                            </span>
                            <p class="text-ink-faint text-sm">No recorded activity yet.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- Change password modal (Admins only): the same form as the list. --}}
        @if ($isAdmin)
            <div x-show="pwOpen" x-cloak class="fixed inset-0 z-50 flex items-start sm:items-center justify-center overflow-y-auto p-4" role="dialog" aria-modal="true" aria-labelledby="pw-modal-title">
                <div x-show="pwOpen" x-transition.opacity class="fixed inset-0 bg-black/40" @click="pwOpen = false"></div>
                <div x-show="pwOpen" x-transition class="relative w-full max-w-md rounded-2xl border border-line bg-surface shadow-xl overflow-hidden">
                    <div class="flex items-center justify-between px-6 py-4 bg-amber-500/10 border-b border-line">
                        <div class="flex items-center gap-2.5">
                            <span class="w-8 h-8 rounded-lg bg-amber-500 text-white flex items-center justify-center">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['password'] }}" /></svg>
                            </span>
                            <h3 id="pw-modal-title" class="font-semibold text-ink">{{ $isSelf ? 'Change my password' : 'Change password' }}</h3>
                        </div>
                        <button type="button" @click="pwOpen = false" class="w-8 h-8 inline-flex items-center justify-center rounded-lg text-ink-muted hover:bg-surface-2 hover:text-ink" aria-label="Close">
                            <x-nav-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>
                    <div class="p-6">
                        @include('users._password-form', ['user' => $user, 'prefix' => 'profile_pw', 'cancel' => 'pwOpen = false'])
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
