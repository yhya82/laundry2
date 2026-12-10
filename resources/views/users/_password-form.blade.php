{{--
    The one "change a user's password" form (Admin only), used by the Users
    list's slide-over and the profile's Change password modal.

    The policy is checked live: the button stays disabled until every rule
    the browser can check passes and both entries match.
    UserController::setPassword() re-checks everything on save. Your OWN
    password asks for the current one and isn't temporary.

    Expects: $user, $prefix (unique id prefix), $cancel (Alpine expression
    run by the Cancel button).
--}}
@php
    $bag = $errors->getBag("setPassword{$user->id}");
    $isSelf = $user->id === auth()->id();
    $label = 'block text-sm font-bold text-ink mb-1.5';
    $box = 'h-11 !rounded-xl';
@endphp
<form method="POST" action="{{ route('users.setPassword', $user) }}" class="space-y-5" novalidate data-password-form
    x-data="{ current: '', pw: '', confirm: '', policyOk: false, needsCurrent: @js($isSelf) }"
    x-on:password-validity="policyOk = $event.detail.ok">
    @csrf
    @method('PUT')

    {{-- Whose password --}}
    <div class="flex items-center gap-3 rounded-xl border border-line bg-surface-2 px-3.5 py-3">
        <x-user-avatar :user="$user" />
        <div class="min-w-0">
            <div class="text-sm font-bold text-ink truncate">{{ $user->name }}{{ $isSelf ? ' (you)' : '' }}</div>
            <div class="text-xs text-ink-muted truncate">{{ $user->email }}</div>
        </div>
        <span class="ml-auto w-9 h-9 rounded-lg bg-amber-500/10 text-amber-600 flex items-center justify-center shrink-0" aria-hidden="true">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
        </span>
    </div>

    @if ($isSelf)
        <div>
            <label for="{{ $prefix }}_current" class="{{ $label }}">Current password</label>
            <x-password-input id="{{ $prefix }}_current" name="current_password" autocomplete="current-password" required x-model="current" class="{{ $box }}" />
            <x-input-error :messages="$bag->get('current_password')" class="mt-1.5 !text-xs" />
        </div>
    @endif

    <div>
        <label for="{{ $prefix }}_new" class="{{ $label }}">New password</label>
        <div class="rounded-xl border border-line p-3 bg-surface">
            <x-password-input id="{{ $prefix }}_new" name="password" autocomplete="new-password" required :requirements="true" x-model="pw" class="{{ $box }}" />
        </div>
        <x-input-error :messages="$bag->get('password')" class="mt-1.5 !text-xs" />
    </div>

    <div>
        <label for="{{ $prefix }}_confirmation" class="{{ $label }}">Confirm password</label>
        <x-password-input id="{{ $prefix }}_confirmation" name="password_confirmation" autocomplete="new-password" required x-model="confirm" class="{{ $box }}"
            x-bind:class="confirm === '' ? '' : (confirm === pw ? '!border-success' : '!border-critical')" />
        <p x-show="confirm !== '' && confirm !== pw" x-cloak class="mt-1.5 text-xs font-semibold text-critical">The passwords don't match yet.</p>
        <p x-show="confirm !== '' && confirm === pw" x-cloak class="mt-1.5 text-xs font-semibold text-success">Passwords match.</p>
    </div>

    <ul class="rounded-xl px-3.5 py-3 text-[13px] space-y-1 {{ $isSelf ? 'bg-accent-soft text-accent-ink' : 'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200' }}">
        @if ($isSelf)
            <li>• This becomes your password straight away. You stay signed in here.</li>
        @else
            <li>• This password is temporary: they'll choose their own at next login.</li>
            <li>• They'll be signed out of every device right away.</li>
        @endif
    </ul>

    <div class="flex items-center gap-2.5">
        <button type="button" @click="{{ $cancel }}" class="h-11 px-4 rounded-xl border border-line-strong text-sm font-bold text-ink hover:bg-surface-2">Cancel</button>
        <button type="submit"
            x-bind:disabled="! (policyOk && pw !== '' && pw === confirm && (! needsCurrent || current !== ''))"
            class="flex-1 h-11 rounded-xl bg-[#0b1e3f] dark:bg-accent text-white text-sm font-bold hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed">Change password</button>
    </div>
    <p x-show="! (policyOk && pw !== '' && pw === confirm)" class="text-xs text-ink-muted text-center">Meet the password policy above and confirm the password to continue.</p>
</form>
