{{--
    The one "edit a user's details" form, used by the Users list's slide-over
    and the profile's Details card (edited in place). Errors live in the
    editUser{id} bag so only THIS user's form reopens with them.

    Expects: $user, $prefix (unique id prefix), $cancel (Alpine expression run
    by the Cancel button, e.g. "editing = false" or "open = false").
    Optional: $showWho (true in the slide-over: shows whose details these are).
--}}
@php
    $bag = $errors->getBag("editUser{$user->id}");
    $showWho = $showWho ?? false;
    $field = 'block w-full h-11 rounded-xl bg-surface text-ink placeholder:text-ink-faint text-sm focus:border-accent focus:ring-accent';
    $label = 'block text-sm font-bold text-ink mb-1.5';
@endphp
<form method="POST" action="{{ route('users.update', $user) }}" class="space-y-4" novalidate data-user-edit-form>
    @csrf
    @method('PUT')

    @if ($showWho)
        <div class="flex items-center gap-3 rounded-xl bg-surface-2 px-3.5 py-3">
            <x-user-avatar :user="$user" />
            <div class="min-w-0">
                <div class="font-bold text-ink truncate">{{ $user->name }}{{ $user->id === auth()->id() ? ' (you)' : '' }}</div>
                <div class="text-xs text-ink-muted">
                    {{ $user->roles->pluck('name')->join(', ') ?: 'No roles' }} · {{ $user->is_active ? 'Active' : 'Inactive' }}
                </div>
            </div>
        </div>
    @endif

    <div>
        <label for="{{ $prefix }}_name" class="{{ $label }}">Full name</label>
        <input id="{{ $prefix }}_name" name="name" type="text" value="{{ $bag->any() ? old('name') : $user->name }}" required
            class="{{ $field }} {{ $bag->has('name') ? '!border-critical' : 'border-line-strong' }}">
        <x-input-error :messages="$bag->get('name')" class="mt-1.5 !text-xs" />
    </div>
    <div>
        <label for="{{ $prefix }}_email" class="{{ $label }}">Email</label>
        <input id="{{ $prefix }}_email" name="email" type="email" value="{{ $bag->any() ? old('email') : $user->email }}" required
            class="{{ $field }} {{ $bag->has('email') ? '!border-critical' : 'border-line-strong' }}">
        @if ($bag->has('email'))
            <x-input-error :messages="$bag->get('email')" class="mt-1.5 !text-xs" />
        @else
            <p class="mt-1.5 text-xs text-ink-muted">They sign in with this email.</p>
        @endif
    </div>
    <div>
        <label for="{{ $prefix }}_phone" class="{{ $label }}">Phone</label>
        <div class="flex items-center h-11 rounded-xl border bg-surface overflow-hidden focus-within:border-accent focus-within:ring-1 focus-within:ring-accent {{ $bag->has('phone') ? 'border-critical' : 'border-line-strong' }}">
            <span class="h-full px-3 flex items-center bg-surface-2 border-r border-line font-mono text-sm font-bold text-ink-muted">+220</span>
            <input id="{{ $prefix }}_phone" name="phone" type="tel" inputmode="tel" value="{{ \Illuminate\Support\Str::replaceFirst('+220', '', (string) ($bag->any() ? old('phone') : $user->phone)) }}" placeholder="835190199" required
                class="flex-1 min-w-0 h-full border-0 bg-transparent font-mono text-sm text-ink placeholder:text-ink-faint focus:ring-0">
        </div>
        @if ($bag->has('phone'))
            <x-input-error :messages="$bag->get('phone')" class="mt-1.5 !text-xs" />
        @else
            <p class="mt-1.5 text-xs text-ink-muted">{{ \App\Support\PhoneNumber::HINT }}</p>
        @endif
    </div>

    @if ($showWho)
        <p class="text-[13px] text-ink-muted">Roles and password are changed separately: Roles on their profile, password with the key button.</p>
    @endif

    <div class="flex items-center gap-2.5 pt-1">
        <button type="button" @click="{{ $cancel }}" class="h-11 px-4 rounded-xl border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
        <button type="submit" class="flex-1 h-11 rounded-xl bg-[#0b1e3f] dark:bg-accent text-white text-sm font-bold hover:opacity-90">Save changes</button>
    </div>
</form>
