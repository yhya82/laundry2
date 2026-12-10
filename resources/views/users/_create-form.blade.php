{{--
    "New user" slide-over form: who they are, which roles, and a temporary
    password they replace at first sign-in. A live preview at the bottom
    shows the row as it will appear in the list.

    Expects: $roles (with permissions loaded).
--}}
@php
    $field = 'block w-full h-11 rounded-xl bg-surface border-line-strong text-ink placeholder:text-ink-faint text-sm focus:border-accent focus:ring-accent';
    $label = 'block text-sm font-bold text-ink mb-1.5';
    $roleTones = [
        'Admin' => ['has-[:checked]:border-violet-600 has-[:checked]:bg-violet-500/10', 'bg-violet-600'],
        'Laundry' => ['has-[:checked]:border-sky-600 has-[:checked]:bg-sky-500/10', 'bg-sky-600'],
    ];
    $otherTone = ['has-[:checked]:border-amber-500 has-[:checked]:bg-amber-500/10', 'bg-amber-500'];
@endphp
<form method="POST" action="{{ route('users.store') }}" class="space-y-6" data-user-create-form
    x-data="{ name: @js(old('name', '')), email: @js(old('email', '')), roles: @js(old('roles', [])), pw: '', confirm: '' }">
    @csrf

    {{-- 1. Who --}}
    <fieldset class="space-y-4">
        <legend class="flex items-center gap-2 text-[15px] font-extrabold text-ink mb-3">
            <span class="w-6 h-6 rounded-full bg-[#0b1e3f] dark:bg-accent text-white text-xs font-bold flex items-center justify-center">1</span>
            Who are they?
        </legend>
        <div>
            <label for="name" class="{{ $label }}">Full name</label>
            <input id="name" name="name" type="text" x-model="name" value="{{ old('name') }}" required autofocus placeholder="First and last name"
                class="{{ $field }} {{ $errors->has('name') ? '!border-critical' : '' }}">
            <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
        </div>
        <div>
            <label for="email" class="{{ $label }}">Email</label>
            <input id="email" name="email" type="email" x-model="email" value="{{ old('email') }}" autocomplete="off" required placeholder="name@example.com"
                class="{{ $field }} {{ $errors->has('email') ? '!border-critical' : '' }}">
            <p class="mt-1.5 text-xs text-ink-muted">They sign in with this email.</p>
            <x-input-error :messages="$errors->get('email')" class="mt-1.5" />
        </div>
        <div>
            <label for="phone" class="{{ $label }}">Phone</label>
            <div class="flex items-center h-11 rounded-xl border bg-surface overflow-hidden focus-within:border-accent focus-within:ring-1 focus-within:ring-accent {{ $errors->has('phone') ? 'border-critical' : 'border-line-strong' }}">
                <span class="h-full px-3 flex items-center bg-surface-2 border-r border-line font-mono text-sm font-bold text-ink-muted">+220</span>
                <input id="phone" name="phone" type="tel" inputmode="tel" value="{{ \Illuminate\Support\Str::replaceFirst('+220', '', (string) old('phone')) }}" placeholder="835190199" required
                    class="flex-1 min-w-0 h-full border-0 bg-transparent font-mono text-sm text-ink placeholder:text-ink-faint focus:ring-0">
            </div>
            @if ($errors->has('phone'))
                <x-input-error :messages="$errors->get('phone')" class="mt-1.5" />
            @else
                <p class="mt-1.5 text-xs text-ink-muted">{{ \App\Support\PhoneNumber::HINT }}</p>
            @endif
        </div>
    </fieldset>

    {{-- 2. Roles --}}
    <fieldset>
        <legend class="flex items-center gap-2 text-[15px] font-extrabold text-ink mb-1">
            <span class="w-6 h-6 rounded-full bg-[#0b1e3f] dark:bg-accent text-white text-xs font-bold flex items-center justify-center">2</span>
            What can they do?
        </legend>
        <p class="text-[13px] text-ink-muted mb-3">Pick at least one role. You can change it later.</p>
        <div data-role-cards class="grid grid-cols-2 gap-2">
            @foreach ($roles as $role)
                @php [$on, $dot] = $roleTones[$role->name] ?? $otherTone; @endphp
                <label class="flex items-start gap-2.5 min-h-14 rounded-xl border-2 border-line bg-surface px-3 py-2.5 cursor-pointer has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent {{ $on }}">
                    <input type="checkbox" name="roles[]" value="{{ $role->name }}" x-model="roles" class="mt-0.5 w-5 h-5 rounded border-line-strong text-[#0b1e3f] focus:ring-accent" @checked(in_array($role->name, old('roles', [])))>
                    <span class="min-w-0">
                        <span class="flex items-center gap-1.5 text-sm font-bold text-ink"><span class="w-2 h-2 rounded-full {{ $dot }}"></span>{{ $role->name }}</span>
                        <span class="block text-xs text-ink-muted">{{ $role->permissions->count() }} {{ str('permission')->plural($role->permissions->count()) }}</span>
                    </span>
                </label>
            @endforeach
        </div>
        <x-input-error :messages="$errors->get('roles')" class="mt-1.5" />
    </fieldset>

    {{-- 3. Temporary password --}}
    <fieldset class="space-y-4">
        <legend class="flex items-center gap-2 text-[15px] font-extrabold text-ink mb-3">
            <span class="w-6 h-6 rounded-full bg-[#0b1e3f] dark:bg-accent text-white text-xs font-bold flex items-center justify-center">3</span>
            Temporary password
        </legend>
        <div>
            <label for="password" class="{{ $label }}">Password</label>
            <x-password-input id="password" name="password" autocomplete="new-password" required :requirements="true" x-model="pw" />
            <x-input-error :messages="$errors->get('password')" class="mt-1.5" />
        </div>
        <div>
            <label for="password_confirmation" class="{{ $label }}">Type it again</label>
            <x-password-input id="password_confirmation" name="password_confirmation" autocomplete="new-password" required x-model="confirm" />
            <p x-show="confirm !== '' && confirm !== pw" x-cloak class="mt-1.5 text-xs text-critical">The passwords don't match yet.</p>
            <p x-show="confirm !== '' && confirm === pw" x-cloak class="mt-1.5 text-xs text-success">Passwords match.</p>
        </div>
        <p class="rounded-xl bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200 px-3 py-2.5 text-[13px]">
            Give them this password in person. They'll be asked to choose their own at first sign-in.
        </p>
    </fieldset>

    {{-- Live preview of their row. --}}
    <div data-user-preview class="flex items-center gap-3 rounded-xl border border-line px-3.5 py-3">
        <span class="w-10 h-10 rounded-full bg-[#0b1e3f] dark:bg-accent text-white text-sm font-extrabold flex items-center justify-center shrink-0"
            x-text="name.trim() ? name.trim().split(/\s+/).slice(0, 2).map((w) => w[0].toUpperCase()).join('') : '?'">?</span>
        <div class="min-w-0 flex-1">
            <div class="font-bold text-ink truncate" x-text="name.trim() || 'New staff member'">New staff member</div>
            <div class="text-xs text-ink-muted truncate" x-text="email || 'email not set'">email not set</div>
        </div>
        <span class="text-xs font-bold text-ink-muted text-right" x-text="roles.length ? roles.join(', ') : 'No role yet'">No role yet</span>
    </div>

    <div class="flex items-center gap-2.5">
        <button type="button" @click="open = false" class="h-11 px-4 rounded-xl border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
        <button type="submit" class="flex-1 h-11 rounded-xl bg-[#0b1e3f] dark:bg-accent text-white text-sm font-bold hover:opacity-90">Create user</button>
    </div>
</form>
