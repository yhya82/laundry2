<x-app-layout>
    <x-slot name="header">Users &amp; Roles</x-slot>

    <div class="flex items-center justify-between mb-4">
        <h2 class="font-semibold text-ink">Staff Users</h2>
        <x-panel-trigger panel="user-create">+ New User</x-panel-trigger>
    </div>

    {{-- At-a-glance counts (whole team, not just this page). --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
        @foreach ([
            ['Total staff', $stats['total'], 'bg-sky-500/10 text-sky-600', 'M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z'],
            ['Active', $stats['active'], 'bg-emerald-500/10 text-emerald-600', 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'],
            ['Inactive', $stats['inactive'], 'bg-slate-500/10 text-slate-500', 'M18.364 18.364A9 9 0 0 0 5.636 5.636m12.728 12.728A9 9 0 0 1 5.636 5.636m12.728 12.728L5.636 5.636'],
            ['Admins', $stats['admins'], 'bg-violet-500/10 text-violet-600', 'M9 12.75 11.25 15 15 9.75m-3-7.04A11.96 11.96 0 0 1 3.6 6 12 12 0 0 0 3 9.75c0 5.59 3.82 10.29 9 11.62 5.18-1.33 9-6.03 9-11.62 0-1.31-.21-2.57-.6-3.75h-.15c-3.2 0-6.1-1.25-8.25-3.29Z'],
        ] as [$label, $value, $tone, $path])
            <div class="bg-surface border border-line rounded-2xl px-4 py-3.5 flex items-center gap-3">
                <span class="w-10 h-10 rounded-xl flex items-center justify-center flex-none {{ $tone }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $path }}" /></svg>
                </span>
                <div>
                    <div class="text-xl font-bold text-ink leading-none">{{ $value }}</div>
                    <div class="text-xs text-ink-muted mt-1">{{ $label }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="bg-surface border border-line rounded-2xl overflow-hidden hidden md:block mb-8 shadow-sm">
        <table class="w-full text-sm">
            <thead class="bg-surface-2 border-b border-line">
                <tr>
                    <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">User</th>
                    <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Roles</th>
                    <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Phone</th>
                    <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Status</th>
                    <th class="text-right font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $user)
                    <tr class="border-t border-line first:border-0 hover:bg-surface-2 transition-colors {{ $user->is_active ? '' : 'opacity-70' }}">
                        <td class="px-4 py-3">
                            <a href="{{ route('users.show', $user) }}" class="flex items-center gap-3 group">
                                <x-user-avatar :user="$user" />
                                <span class="min-w-0">
                                    <span class="block text-ink font-medium group-hover:text-accent-ink">
                                        {{ $user->name }}
                                        @if ($user->id === auth()->id())
                                            <span class="ml-1 font-mono text-[10px] font-semibold uppercase tracking-wide px-1.5 py-0.5 rounded bg-accent-soft text-accent-ink">You</span>
                                        @endif
                                    </span>
                                    <span class="block text-xs text-ink-faint truncate">{{ $user->email }}</span>
                                </span>
                            </a>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1.5">
                                @forelse ($user->roles as $role)
                                    <x-role-pill :role="$role" />
                                @empty
                                    <span class="text-xs text-ink-faint">None</span>
                                @endforelse
                            </div>
                        </td>
                        <td class="px-4 py-3 text-ink-muted font-mono text-xs">{{ str_replace('+220', '+220 ', $user->phone) }}</td>
                        <td class="px-4 py-3"><x-active-pill :active="$user->is_active" /></td>
                        <td class="px-4 py-3">
                            @include('users._row-actions', ['user' => $user])
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-ink-faint text-sm">No users yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="md:hidden space-y-3 mb-8">
        @forelse ($users as $user)
            <div class="bg-surface border border-line rounded-2xl shadow-sm {{ $user->is_active ? '' : 'opacity-75' }}">
                <a href="{{ route('users.show', $user) }}" class="flex items-start gap-3 p-4">
                    <x-user-avatar :user="$user" />
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-2 mb-0.5">
                            <span class="font-medium text-ink truncate">{{ $user->name }}</span>
                            <x-active-pill :active="$user->is_active" />
                        </div>
                        <div class="text-ink-muted text-sm mb-2 truncate">{{ $user->email }}</div>
                        <div class="flex flex-wrap gap-1.5">
                            @forelse ($user->roles as $role)
                                <x-role-pill :role="$role" />
                            @empty
                                <span class="text-xs text-ink-faint">No roles</span>
                            @endforelse
                        </div>
                    </div>
                </a>
                <div class="border-t border-line px-3 py-2 flex items-center justify-end">
                    @include('users._row-actions', ['user' => $user, 'labelled' => true])
                </div>
            </div>
        @empty
            <div class="bg-surface border border-line rounded-2xl p-10 text-center text-ink-faint text-sm">No users yet.</div>
        @endforelse
    </div>

    <div class="mb-8">{{ $users->links() }}</div>

    <div class="flex items-center justify-between mb-3">
        <h2 class="font-semibold text-ink">Permission Matrix</h2>
        <x-panel-trigger panel="role-create">+ New Role</x-panel-trigger>
    </div>
    <div class="bg-surface border border-line rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-surface-2">
                    <tr>
                        <th class="text-left font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3">Permission</th>
                        @foreach ($roles as $role)
                            <th class="text-center font-mono text-xs uppercase tracking-wide text-ink-faint px-4 py-3 whitespace-nowrap">
                                {{ $role->name }}
                                {{-- Only an Admin may change the Admin role's permissions. --}}
                                @if ($role->name !== 'Admin' || $isAdmin)
                                    <button type="submit" form="role-{{ $role->id }}-permissions" class="block mx-auto mt-1 px-3 py-1 rounded-md bg-success text-white text-xs font-semibold normal-case tracking-normal hover:bg-success-soft hover:text-success transition-colors">Save</button>
                                @else
                                    <span class="block mt-1 text-[10px] normal-case tracking-normal text-ink-faint">Admin only</span>
                                @endif
                                @if ($role->name !== 'Admin')
                                    <div class="flex items-center justify-center gap-2 mt-1.5">
                                        <button type="button" @click="$dispatch('open-panel', 'role-rename-{{ $role->id }}')" class="w-6 h-6 rounded-md bg-accent text-white flex items-center justify-center hover:bg-accent-soft hover:text-accent-ink transition-colors" title="Rename role" aria-label="Rename role">
                                            <x-nav-icon name="edit" class="w-3 h-3" />
                                        </button>
                                        <form method="POST" action="{{ route('roles.destroy', $role) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Delete the '.$role->name.' role? This cannot be undone.') }})">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="w-6 h-6 rounded-md bg-critical text-white flex items-center justify-center hover:bg-critical-soft hover:text-critical transition-colors" title="Delete role" aria-label="Delete role">
                                                <x-nav-icon name="trash" class="w-3 h-3" />
                                            </button>
                                        </form>
                                    </div>
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($permissionsByModule as $module => $permissions)
                        <tr class="border-t border-line bg-surface-2">
                            <td colspan="{{ 1 + $roles->count() }}" class="px-4 py-2 font-mono text-xs uppercase tracking-wide text-ink-faint">{{ $module }}</td>
                        </tr>
                        @foreach ($permissions as $permission)
                            <tr class="border-t border-line">
                                <td class="px-4 py-2.5 text-ink">{{ $permission->name }}</td>
                                @foreach ($roles as $role)
                                    <td class="px-4 py-2.5 text-center">
                                        <input
                                            type="checkbox"
                                            name="permissions[]"
                                            value="{{ $permission->name }}"
                                            form="role-{{ $role->id }}-permissions"
                                            class="rounded border-line-strong text-accent focus:ring-accent"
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
    </div>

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
                        <x-text-input id="role_rename_{{ $role->id }}" name="name" type="text" class="block w-full" value="{{ old('role_id') == $role->id ? old('name') : $role->name }}" required autofocus />
                        <x-input-error :messages="old('role_id') == $role->id ? $errors->get('name') : []" class="mt-1.5" />
                    </div>
                    <div class="flex items-center gap-3">
                        <x-primary-button>Save</x-primary-button>
                        <button type="button" @click="open = false" class="text-sm text-ink-muted hover:text-ink">Cancel</button>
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
            @include('users._details-form', ['user' => $user, 'prefix' => 'list_edit_'.$user->id, 'cancel' => 'open = false'])
        </x-slide-panel>

        @if ($isAdmin)
            <x-slide-panel name="user-password-{{ $user->id }}" :title="$user->id === auth()->id() ? 'Change my password' : 'Change password'" :open="$errors->getBag('setPassword'.$user->id)->any()">
                @include('users._password-form', ['user' => $user, 'prefix' => 'list_pw_'.$user->id, 'cancel' => 'open = false'])
            </x-slide-panel>
        @endif
    @endforeach

    <x-slide-panel name="user-create" title="New User" :error-fields="['name', 'email', 'phone', 'password', 'roles']">
        <form method="POST" action="{{ route('users.store') }}" class="space-y-4">
            @csrf
            <div>
                <x-input-label for="name" value="Full name" />
                <x-text-input id="name" name="name" type="text" class="block w-full" value="{{ old('name') }}" required autofocus />
                <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
            </div>
            <div>
                <x-input-label for="email" value="Email" />
                <x-text-input id="email" name="email" type="email" class="block w-full" value="{{ old('email') }}" autocomplete="off" required />
                <x-input-error :messages="$errors->get('email')" class="mt-1.5" />
            </div>
            <div>
                <x-input-label for="phone" value="Phone" />
                <x-text-input id="phone" name="phone" type="text" class="block w-full" value="{{ old('phone') }}" placeholder="835190199" required />
                <x-input-error :messages="$errors->get('phone')" class="mt-1.5" />
            </div>
            <div>
                <x-input-label for="password" value="Temporary password" />
                <x-password-input id="password" name="password" autocomplete="new-password" required :requirements="true" />
                <x-input-error :messages="$errors->get('password')" class="mt-1.5" />
            </div>
            <div>
                <x-input-label for="password_confirmation" value="Confirm password" />
                <x-password-input id="password_confirmation" name="password_confirmation" autocomplete="new-password" required />
            </div>
            <p class="text-xs text-ink-faint">They'll be asked to choose their own password at first login.</p>
            <div>
                <x-input-label value="Roles" />
                <div class="flex flex-wrap gap-3 mt-1">
                    @foreach ($roles as $role)
                        <label class="inline-flex items-center gap-1.5 text-sm text-ink">
                            <input type="checkbox" name="roles[]" value="{{ $role->name }}" class="rounded border-line-strong text-accent focus:ring-accent" @checked(in_array($role->name, old('roles', [])))>
                            {{ $role->name }}
                        </label>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('roles')" class="mt-1.5" />
            </div>
            <div class="flex items-center gap-3">
                <x-primary-button>Create user</x-primary-button>
                <button type="button" @click="open = false" class="text-sm text-ink-muted hover:text-ink">Cancel</button>
            </div>
        </form>
    </x-slide-panel>

    <x-slide-panel name="role-create" title="New Role" :error-fields="['name']">
        <form method="POST" action="{{ route('roles.store') }}" class="space-y-4">
            @csrf
            <div>
                <x-input-label for="role_name" value="Role name" />
                <x-text-input id="role_name" name="name" type="text" class="block w-full" value="{{ old('name') }}" required autofocus />
                <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
            </div>
            <p class="text-xs text-ink-faint">Starts with no permissions — set them in the Permission Matrix once created.</p>
            <div class="flex items-center gap-3">
                <x-primary-button>Create role</x-primary-button>
                <button type="button" @click="open = false" class="text-sm text-ink-muted hover:text-ink">Cancel</button>
            </div>
        </form>
    </x-slide-panel>
</x-app-layout>
