{{--
    A user's actions on the Users list: Edit (slide-over right there),
    Change password (Admins only), Deactivate / Activate (asks first; never
    on your own row). Icon-only with tooltips in the table; with words on
    the mobile cards ($labelled = true).

    Expects: $user, $isAdmin (from the page). Optional: $labelled.
--}}
@php
    $labelled = $labelled ?? false;
    $isSelf = $user->id === auth()->id();
    // Each action has its own colour: edit sky, password amber,
    // deactivate red, activate green. Tinted at rest, solid on hover.
    $btn = $labelled
        ? 'inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-colors'
        : 'inline-flex w-8 h-8 items-center justify-center rounded-lg transition-colors';
    $tones = [
        'edit' => 'bg-sky-500/10 text-sky-600 hover:bg-sky-500 hover:text-white',
        'password' => 'bg-amber-500/10 text-amber-600 hover:bg-amber-500 hover:text-white',
        'deactivate' => 'bg-red-500/10 text-red-600 hover:bg-red-500 hover:text-white',
        'activate' => 'bg-emerald-500/10 text-emerald-600 hover:bg-emerald-500 hover:text-white',
    ];
    $editLabel = $isSelf ? 'Edit your details' : 'Edit '.$user->name;
    $passwordLabel = $isSelf ? 'Change your own password' : 'Change password for '.$user->name;
    $toggleLabel = ($user->is_active ? 'Deactivate ' : 'Activate ').$user->name;
    $confirm = $user->is_active
        ? "Deactivate {$user->name}? They won't be able to sign in, and they'll be signed out of every device right away."
        : "Activate {$user->name}? They'll be able to sign in again.";
@endphp
{{-- Only an Admin can act on an Admin (UserPolicy); a non-Admin manager sees a lock instead. --}}
@cannot('manage', $user)
    <div class="flex items-center justify-end">
        <span class="inline-flex items-center gap-1 text-xs text-ink-faint" title="Only an Admin can change an Admin account">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" /></svg>
            Admin only
        </span>
    </div>
@else
<div class="flex items-center justify-end gap-1.5">
    <button type="button" @click="$dispatch('open-panel', 'user-edit-{{ $user->id }}')"
        class="{{ $btn }} {{ $tones['edit'] }}"
        title="{{ $editLabel }}" @unless ($labelled) aria-label="{{ $editLabel }}" @endunless>
        <x-nav-icon name="edit" class="w-3.5 h-3.5 flex-none" />
        @if ($labelled) Edit @endif
    </button>

    @if ($isAdmin)
        <button type="button" @click="$dispatch('open-panel', 'user-password-{{ $user->id }}')"
            class="{{ $btn }} {{ $tones['password'] }}"
            title="{{ $passwordLabel }}" @unless ($labelled) aria-label="{{ $passwordLabel }}" @endunless>
            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.03 5.91c-.56-.1-1.16.02-1.56.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.82c0-.6.24-1.17.66-1.59l6.41-6.41c.41-.4.53-1 .43-1.56A6 6 0 1 1 21.75 8.25Z" /></svg>
            @if ($labelled) Password @endif
        </button>
    @endif

    @unless ($isSelf)
        <form method="POST" action="{{ route('users.toggleActive', $user) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from($confirm) }})">
            @csrf
            <button type="submit"
                class="{{ $btn }} {{ $tones[$user->is_active ? 'deactivate' : 'activate'] }}"
                title="{{ $toggleLabel }}" @unless ($labelled) aria-label="{{ $toggleLabel }}" @endunless>
                @if ($user->is_active)
                    {{-- user with a minus: deactivate --}}
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M22 10.5h-6m-2.25-4.125a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM4 19.235v-.11a6.375 6.375 0 0 1 12.75 0v.109A12.318 12.318 0 0 1 10.374 21c-2.331 0-4.512-.645-6.374-1.766Z" /></svg>
                    @if ($labelled) Deactivate @endif
                @else
                    {{-- user with a plus: activate --}}
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM3 19.235v-.11a6.375 6.375 0 0 1 12.75 0v.109A12.318 12.318 0 0 1 9.374 21c-2.331 0-4.512-.645-6.374-1.766Z" /></svg>
                    @if ($labelled) Activate @endif
                @endif
            </button>
        </form>
    @endunless
</div>
@endcannot
