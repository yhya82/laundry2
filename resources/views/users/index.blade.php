<x-app-layout>
    <x-slot name="header">Users &amp; Roles</x-slot>

    @php
        $roleBars = ['Admin' => ['bg-violet-600', 'border-violet-600'], 'Manager' => ['bg-sky-600', 'border-sky-600']];
        $fallbackBars = [['bg-emerald-500', 'border-emerald-500'], ['bg-amber-500', 'border-amber-500'], ['bg-pink-600', 'border-pink-600'], ['bg-teal-600', 'border-teal-600']];
        $userTiles = [
            'all' => ['All staff', $stats['total'], 'bg-[#0b1e3f] dark:bg-ink', 'border-[#0b1e3f] dark:border-ink'],
            'active' => ['Active', $stats['active'], 'bg-success', 'border-success'],
            'inactive' => ['Inactive', $stats['inactive'], 'bg-slate-400', 'border-slate-400'],
        ];
        foreach ($roles as $i => $role) {
            [$bar, $ring] = $roleBars[$role->name] ?? $fallbackBars[$i % count($fallbackBars)];
            // The role's own name: plurals go wrong on names like "Laundry".
            $userTiles[$role->name] = [$role->name, $roleCounts[$role->name] ?? 0, $bar, $ring];
        }
        $userLink = fn (array $change) => route('users.index', array_filter(array_merge(['tile' => $tile, 'q' => $search ?: null], $change)));
    @endphp

    <div data-user-actions class="flex flex-wrap justify-end gap-2.5 mb-4">
        <a href="#permissions" class="inline-flex items-center h-11 px-4 rounded-xl border border-line-strong bg-surface text-sm font-bold text-ink hover:bg-surface-2">Permissions</a>
        <button type="button" @click="$dispatch('open-panel', 'user-create')" class="inline-flex items-center h-11 px-4 rounded-xl bg-[#0b1e3f] dark:bg-accent text-white text-sm font-bold hover:opacity-90">+ New user</button>
    </div>

    {{-- Filter tiles (whole team, not just this page). --}}
    <div data-user-tiles class="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2.5 mb-4">
        @foreach ($userTiles as $key => [$label, $count, $bar, $ring])
            @php $on = $key === 'all' ? $tile === null : $tile === $key; @endphp
            <a href="{{ $userLink(['tile' => $key === 'all' || $on ? null : $key]) }}" data-tile="{{ $key }}" @if ($on) aria-current="true" @endif
                class="block rounded-2xl px-3.5 py-3 bg-surface transition-shadow {{ $on ? 'border-2 shadow-md '.$ring : 'border-2 border-line hover:shadow-sm' }}">
                <span class="block w-7 h-1.5 rounded-full mb-2 {{ $bar }}"></span>
                <span class="block text-xs font-bold text-ink-muted truncate">{{ $label }}</span>
                <span class="block font-mono text-xl font-extrabold text-ink tabular-nums">{{ $count }}</span>
            </a>
        @endforeach
    </div>

    @php
        $th = 'text-[11px] font-bold uppercase tracking-wider text-ink-muted px-4 py-2.5 whitespace-nowrap';
        // Role pills as drawn: plain, bold, one colour per role.
        $rolePill = fn (string $name) => match ($name) {
            'Admin' => 'bg-violet-500/10 text-violet-700 dark:text-violet-300',
            'Laundry' => 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
            'Manager' => 'bg-teal-500/10 text-teal-700 dark:text-teal-300',
            default => 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
        };
    @endphp

    {{-- One card: search, the list, then paging. --}}
    <section data-user-list aria-label="Staff" class="bg-surface border border-line rounded-2xl overflow-hidden mb-5">
        <form method="GET" class="flex flex-wrap items-center gap-2.5 px-4 py-3.5 border-b border-line">
            @if ($tile)
                <input type="hidden" name="tile" value="{{ $tile }}">
            @endif
            <label class="relative flex-[1_1_24rem] min-w-0">
                <span class="sr-only">Search staff</span>
                <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-[18px] h-[18px] text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                <input type="search" name="q" value="{{ $search }}" placeholder="Search name, email or phone" data-user-search
                    class="w-full h-11 pl-10 pr-3 bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-xl text-sm">
            </label>
            @if ($search !== '')
                <a href="{{ $userLink(['q' => null]) }}" class="text-sm text-ink-muted hover:text-ink">Clear</a>
            @endif
            <span class="text-sm text-ink-muted">Showing <strong class="text-ink">{{ $tile ? $userTiles[$tile][0] : 'All staff' }}</strong></span>
        </form>

        {{-- Desktop table --}}
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-sm min-w-[56rem]">
                <thead class="bg-surface-2 border-b border-line">
                    <tr>
                        <th class="text-left {{ $th }}">User</th>
                        <th class="text-left {{ $th }}">Roles</th>
                        <th class="text-left {{ $th }}">Phone</th>
                        <th class="text-left {{ $th }}">Last signed in</th>
                        <th class="text-left {{ $th }}">Status</th>
                        <th class="text-right {{ $th }}">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr data-row="{{ $user->id }}" class="border-t border-line first:border-0 hover:bg-surface-2 transition-colors {{ $user->is_active ? '' : 'opacity-65' }}">
                            <td class="px-4 py-3">
                                <a href="{{ route('users.show', $user) }}" class="flex items-center gap-2.5 group">
                                    <x-user-avatar :user="$user" />
                                    <span class="min-w-0">
                                        <span class="block font-bold text-ink group-hover:text-accent-ink">
                                            {{ $user->name }}
                                            @if ($user->id === auth()->id())
                                                <span class="ml-1 font-mono text-[10px] font-bold uppercase px-1.5 py-0.5 rounded bg-accent-soft text-accent-ink">You</span>
                                            @endif
                                        </span>
                                        <span class="block text-xs text-ink-muted truncate">{{ $user->email }}</span>
                                    </span>
                                </a>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1.5">
                                    @forelse ($user->roles as $role)
                                        <span class="inline-flex text-xs font-bold px-2.5 py-1 rounded-full {{ $rolePill($role->name) }}">{{ $role->name }}</span>
                                    @empty
                                        <span class="text-xs text-ink-faint">None</span>
                                    @endforelse
                                </div>
                            </td>
                            <td class="px-4 py-3 font-mono text-[13px] text-ink-muted whitespace-nowrap">{{ str_replace('+220', '+220 ', $user->phone) }}</td>
                            <td class="px-4 py-3 text-[13px] text-ink-muted whitespace-nowrap" data-last-login>{{ $user->last_login_at ? \Illuminate\Support\Carbon::parse($user->last_login_at)->diffForHumans() : 'Never' }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center gap-1.5 text-xs font-bold {{ $user->is_active ? 'text-success' : 'text-ink-muted' }}">
                                    <span class="w-2 h-2 rounded-full {{ $user->is_active ? 'bg-success' : 'bg-slate-400' }}"></span>
                                    {{ $user->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                @include('users._row-actions', ['user' => $user])
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-ink-faint text-sm">{{ $tile || $search !== '' ? 'No staff match this filter.' : 'No users yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Phone cards --}}
        <div class="md:hidden divide-y divide-line">
            @forelse ($users as $user)
                <div class="{{ $user->is_active ? '' : 'opacity-75' }}">
                    <a href="{{ route('users.show', $user) }}" class="flex items-start gap-3 p-4">
                        <x-user-avatar :user="$user" />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-ink truncate">{{ $user->name }}</span>
                                <span class="inline-flex items-center gap-1.5 text-xs font-bold {{ $user->is_active ? 'text-success' : 'text-ink-muted' }}">
                                    <span class="w-2 h-2 rounded-full {{ $user->is_active ? 'bg-success' : 'bg-slate-400' }}"></span>
                                    {{ $user->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </div>
                            <div class="text-ink-muted text-sm truncate">{{ $user->email }}</div>
                            <div class="text-xs text-ink-faint mb-2">Last signed in {{ $user->last_login_at ? \Illuminate\Support\Carbon::parse($user->last_login_at)->diffForHumans() : 'never' }}</div>
                            <div class="flex flex-wrap gap-1.5">
                                @forelse ($user->roles as $role)
                                    <span class="inline-flex text-xs font-bold px-2.5 py-1 rounded-full {{ $rolePill($role->name) }}">{{ $role->name }}</span>
                                @empty
                                    <span class="text-xs text-ink-faint">No roles</span>
                                @endforelse
                            </div>
                        </div>
                    </a>
                    <div class="px-3 pb-3 flex items-center justify-end">
                        @include('users._row-actions', ['user' => $user, 'labelled' => true])
                    </div>
                </div>
            @empty
                <div class="p-10 text-center text-ink-faint text-sm">{{ $tile || $search !== '' ? 'No staff match this filter.' : 'No users yet.' }}</div>
            @endforelse
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-t border-line text-[13px] text-ink-muted">
            <span>{{ $users->perPage() }} per page · page {{ $users->currentPage() }} of {{ max(1, $users->lastPage()) }}</span>
            <div class="flex gap-1.5">
                @php $pageBtn = 'inline-flex items-center h-9 px-3 rounded-lg border border-line-strong bg-surface text-sm'; @endphp
                @if ($users->onFirstPage())
                    <span class="{{ $pageBtn }} text-ink-faint" aria-disabled="true">Previous</span>
                @else
                    <a href="{{ $users->previousPageUrl() }}" class="{{ $pageBtn }} text-ink hover:bg-surface-2">Previous</a>
                @endif
                @if ($users->hasMorePages())
                    <a href="{{ $users->nextPageUrl() }}" class="{{ $pageBtn }} text-ink hover:bg-surface-2">Next</a>
                @else
                    <span class="{{ $pageBtn }} text-ink-faint" aria-disabled="true">Next</span>
                @endif
            </div>
        </div>
    </section>

    {{-- What each role can do: one card, header inside. --}}
    <section id="permissions" data-permissions class="bg-surface border border-line rounded-2xl overflow-hidden scroll-mt-24">
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-4 border-b border-line">
            <div>
                <h2 class="text-[17px] font-bold text-ink">What each role can do</h2>
                <p class="text-[13px] text-ink-muted">Tick a box, then Save under that role. Only an Admin can change the Admin role.</p>
            </div>
            <button type="button" @click="$dispatch('open-panel', 'role-create')" class="inline-flex items-center h-11 px-4 rounded-xl border border-line-strong bg-surface text-sm font-bold text-ink hover:bg-surface-2">+ New role</button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm min-w-[40rem]">
                <thead class="bg-surface-2 border-b border-line">
                    <tr>
                        <th class="text-left {{ $th }} w-2/5">Permission</th>
                        @foreach ($roles as $role)
                            <th class="text-center {{ $th }}">
                                <div class="flex flex-col items-center gap-1.5">
                                    <span>{{ $role->name }}</span>
                                    <span class="flex items-center gap-1 normal-case tracking-normal">
                                        {{-- Only an Admin may change the Admin role's permissions. --}}
                                        @if ($role->name !== 'Admin' || $isAdmin)
                                            <button type="submit" form="role-{{ $role->id }}-permissions" class="h-7 px-2.5 rounded-md bg-success text-white text-[11px] font-bold hover:opacity-90">Save</button>
                                        @else
                                            <span class="text-[10px] font-semibold text-ink-faint">Admin only</span>
                                        @endif
                                        @if ($role->name !== 'Admin')
                                            <button type="button" @click="$dispatch('open-panel', 'role-rename-{{ $role->id }}')" class="w-7 h-7 rounded-md bg-accent-soft text-accent-ink flex items-center justify-center hover:bg-accent hover:text-white transition-colors" title="Rename role" aria-label="Rename role">
                                                <x-nav-icon name="edit" class="w-3 h-3" />
                                            </button>
                                            <form method="POST" action="{{ route('roles.destroy', $role) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Delete the '.$role->name.' role? This cannot be undone.') }})">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="w-7 h-7 rounded-md bg-critical-soft text-critical flex items-center justify-center hover:bg-critical hover:text-white transition-colors" title="Delete role" aria-label="Delete role">
                                                    <x-nav-icon name="trash" class="w-3 h-3" />
                                                </button>
                                            </form>
                                        @endif
                                    </span>
                                </div>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($permissionsByModule as $module => $permissions)
                        <tr class="border-t border-line bg-surface-2">
                            <td colspan="{{ 1 + $roles->count() }}" class="px-4 py-2 text-[11px] font-bold uppercase tracking-wider text-ink-muted">{{ $module }}</td>
                        </tr>
                        @foreach ($permissions as $permission)
                            <tr class="border-t border-line">
                                <td class="px-4 py-2.5 font-semibold text-ink">{{ $permission->name }}</td>
                                @foreach ($roles as $role)
                                    <td class="px-4 py-2.5 text-center">
                                        <input
                                            type="checkbox"
                                            name="permissions[]"
                                            value="{{ $permission->name }}"
                                            form="role-{{ $role->id }}-permissions"
                                            aria-label="{{ $role->name }}: {{ $permission->name }}"
                                            class="w-5 h-5 rounded border-line-strong text-[#0b1e3f] dark:text-accent focus:ring-accent"
                                            @checked($role->permissions->contains('name', $permission->name))
                                        >
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @foreach ($roles as $role)
        <form id="role-{{ $role->id }}-permissions" method="POST" action="{{ route('roles.permissions.update', $role) }}">
            @csrf
            @method('PUT')
        </form>
    @endforeach

    {{--
        :open is set explicitly off old('role_id') rather than :error-fields,
        since every role's rename form shares the field name "name" -- an
        error-fields check (as every other slide-panel on this page uses)
        would auto-open every role's panel at once on a single validation
        error, not just the one that was actually submitted.
    --}}
    @foreach ($roles as $role)
        @if ($role->name !== 'Admin')
            <x-slide-panel name="role-rename-{{ $role->id }}" title="Rename Role" :open="old('role_id') == $role->id && $errors->any()">
                <form method="POST" action="{{ route('roles.update', $role) }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="role_id" value="{{ $role->id }}">
                    <div>
                        <x-input-label for="role_rename_{{ $role->id }}" value="Role name" />
                        <x-text-input id="role_rename_{{ $role->id }}" name="name" type="text" class="block w-full h-11 !rounded-xl" value="{{ old('role_id') == $role->id ? old('name') : $role->name }}" required autofocus />
                        <x-input-error :messages="old('role_id') == $role->id ? $errors->get('name') : []" class="mt-1.5" />
                    </div>
                    <div class="flex items-center gap-3">
                        <button type="submit" class="order-2 flex-1 h-11 rounded-xl bg-[#0b1e3f] dark:bg-accent text-white text-sm font-bold hover:opacity-90">Save</button>
                        <button type="button" @click="open = false" class="order-1 h-11 px-4 rounded-xl border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
                    </div>
                </form>
            </x-slide-panel>
        @endif
    @endforeach

    {{-- Per-user slide-overs on the list: Edit (anyone with users.manage) and
         Change password (Admin only). Both use the same partials as the
         profile page, and reopen with their own errors after a failed save. --}}
    @foreach ($users as $user)
        <x-slide-panel name="user-edit-{{ $user->id }}" title="Edit user" :open="$errors->getBag('editUser'.$user->id)->any()">
            @include('users._details-form', ['user' => $user, 'prefix' => 'list_edit_'.$user->id, 'cancel' => 'open = false', 'showWho' => true])
        </x-slide-panel>

        @if ($isAdmin)
            <x-slide-panel name="user-password-{{ $user->id }}" :title="$user->id === auth()->id() ? 'Change my password' : 'Change password'" :open="$errors->getBag('setPassword'.$user->id)->any()">
                @include('users._password-form', ['user' => $user, 'prefix' => 'list_pw_'.$user->id, 'cancel' => 'open = false'])
            </x-slide-panel>
        @endif
    @endforeach

    <x-slide-panel name="user-create" title="New user" :error-fields="['name', 'email', 'phone', 'password', 'roles']">
        @include('users._create-form')
    </x-slide-panel>

    <x-slide-panel name="role-create" title="New Role" :error-fields="['name']">
        <form method="POST" action="{{ route('roles.store') }}" class="space-y-4">
            @csrf
            <div>
                <x-input-label for="role_name" value="Role name" />
                <x-text-input id="role_name" name="name" type="text" class="block w-full h-11 !rounded-xl" value="{{ old('name') }}" required autofocus />
                <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
            </div>
            <p class="rounded-xl bg-surface-2 px-3.5 py-2.5 text-[13px] text-ink-muted">Starts with no permissions — set them in the Permission Matrix once created.</p>
            <div class="flex items-center gap-3">
                <button type="submit" class="order-2 flex-1 h-11 rounded-xl bg-[#0b1e3f] dark:bg-accent text-white text-sm font-bold hover:opacity-90">Create role</button>
                <button type="button" @click="open = false" class="order-1 h-11 px-4 rounded-xl border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
            </div>
        </form>
    </x-slide-panel>
</x-app-layout>
