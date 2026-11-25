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
@endphp
<form method="POST" action="{{ route('users.setPassword', $user) }}" class="space-y-4" novalidate
    x-data="{ current: '', pw: '', confirm: '', policyOk: false, needsCurrent: @js($isSelf) }"
    x-on:password-validity="policyOk = $event.detail.ok">
    @csrf
    @method('PUT')
    <div class="rounded-xl bg-surface-2 px-3 py-2.5">
        <div class="text-sm font-medium text-ink">{{ $user->name }}{{ $isSelf ? ' (you)' : '' }}</div>
        <div class="text-xs text-ink-faint">{{ $user->email }}</div>
    </div>
    @if ($isSelf)
        <div>
            <x-input-label for="{{ $prefix }}_current" value="Current password" />
            <x-password-input id="{{ $prefix }}_current" name="current_password" autocomplete="current-password" required x-model="current" />
            <x-input-error :messages="$bag->get('current_password')" class="mt-1.5 !text-xs" />
        </div>
    @endif
    <div>
        <x-input-label for="{{ $prefix }}_new" value="New password" />
        <x-password-input id="{{ $prefix }}_new" name="password" autocomplete="new-password" required :requirements="true" x-model="pw" />
        <x-input-error :messages="$bag->get('password')" class="mt-1.5 !text-xs" />
    </div>
    <div>
        <x-input-label for="{{ $prefix }}_confirmation" value="Confirm password" />
        <x-password-input id="{{ $prefix }}_confirmation" name="password_confirmation" autocomplete="new-password" required x-model="confirm" />
        <p x-show="confirm !== '' && confirm !== pw" x-cloak class="mt-1.5 text-xs text-critical">The passwords don't match yet.</p>
        <p x-show="confirm !== '' && confirm === pw" x-cloak class="mt-1.5 text-xs text-emerald-600">Passwords match.</p>
    </div>
    <ul class="rounded-xl border border-line px-3 py-2.5 text-xs text-ink-muted space-y-1">
        @if ($isSelf)
            <li>• This becomes your password straight away. You stay signed in here.</li>
        @else
            <li>• This password is temporary: they'll choose their own at next login.</li>
            <li>• They'll be signed out of every device right away.</li>
        @endif
    </ul>
    <div class="flex items-center gap-2">
        <x-primary-button
            x-bind:disabled="! (policyOk && pw !== '' && pw === confirm && (! needsCurrent || current !== ''))"
            class="disabled:opacity-50 disabled:cursor-not-allowed">Change password</x-primary-button>
        <button type="button" @click="{{ $cancel }}" class="inline-flex items-center rounded-lg border border-line-strong bg-surface px-3.5 py-2 text-sm font-medium text-ink-muted shadow-sm hover:bg-surface-2 hover:text-ink">Cancel</button>
    </div>
    <p x-show="! (policyOk && pw !== '' && pw === confirm)" class="text-xs text-ink-faint">Meet the password policy above and confirm the password to continue.</p>
</form>
