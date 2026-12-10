<x-guest-layout>
    <x-auth-session-status class="mb-4" :status="session('status')" />

    @php
        // Why the user is here, if they were signed out (ExplainSignOut), or the
        // page was left open so long its security token expired. One short
        // blue line at the top of the card.
        $notice = match (true) {
            session('signed_out_reason') === 'admin' => ['Your session was ended by an administrator.', 'Log in again to continue.'],
            session('signed_out_reason') === 'idle' => ['You were signed out after '.session('signed_out_minutes').' minutes of inactivity.', 'Log in again to continue.'],
            (bool) session('login_expired') => ['This page was open too long.', 'For your security it expired. Please sign in again.'],
            default => null,
        };

        // A failed sign-in (wrong details, locked, or too many requests):
        // both fields turn red and shake -- we never say WHICH one was wrong
        // -- and the message appears under the password field.
        $badCredentials = $errors->has('login');
        $emailInvalid = $errors->has('email') || $badCredentials;
        $passwordInvalid = $errors->has('password') || $badCredentials;

        // The cursor starts in the first field that needs attention.
        $focus = match (true) {
            $errors->has('email') => 'email',
            $errors->has('password'), $badCredentials => 'password',
            default => 'email',
        };

        $field = 'block h-11 w-full rounded-xl border-2 border-line bg-surface px-3.5 text-[15px] text-ink placeholder:text-ink-faint shadow-none focus:border-[#0b1e3f] focus:ring-0 dark:focus:border-accent';
        // "!" so the red error border wins over the normal (and focus) border;
        // the soft red glow makes it obvious at a glance.
        $invalidClasses = '!border-critical focus:!border-critical !shadow-[0_0_0_3px_rgba(220,38,38,0.12)]';

        // Shake once per failed attempt (off for "reduce motion").
        $shake = $badCredentials ? 'motion-safe:animate-shake' : '';
    @endphp

    @if ($notice)
        <div class="mb-4 flex items-start gap-2.5 rounded-xl bg-sky-50 px-3 py-2.5 text-[13px] text-[#1e3a8a] dark:bg-sky-500/10 dark:text-sky-200" role="status" data-login-notice>
            <svg class="mt-px h-4 w-4 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>
            <p><span class="font-semibold">{{ $notice[0] }}</span> {{ $notice[1] }}</p>
        </div>
    @endif

    <form method="POST" action="{{ route('login') }}" class="space-y-3" novalidate>
        @csrf

        <div class="{{ $shake }}">
            <label for="email" class="mb-1.5 block text-[13px] font-bold text-ink-muted">{{ __('Email') }}</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required @if ($focus === 'email') autofocus @endif autocomplete="username"
                aria-describedby="{{ $badCredentials ? 'login-error' : 'email-error' }}" aria-invalid="{{ $emailInvalid ? 'true' : 'false' }}"
                class="{{ $field }} {{ $emailInvalid ? $invalidClasses : '' }}">
            <x-input-error id="email-error" :messages="$errors->get('email')" class="mt-1.5 !text-xs" />
        </div>

        <div>
            <div class="{{ $shake }}">
                <label for="password" class="mb-1.5 block text-[13px] font-bold text-ink-muted">{{ __('Password') }}</label>
                <x-password-input id="password" name="password" required :autofocus="$focus === 'password'" autocomplete="current-password" :aria-describedby="$badCredentials ? 'login-error' : 'password-error'" :aria-invalid="$passwordInvalid ? 'true' : 'false'" class="h-11 !rounded-xl !border-2 !border-line !text-[15px] !shadow-none focus:!border-[#0b1e3f] focus:!ring-0 {{ $passwordInvalid ? $invalidClasses : '' }}" />
            </div>

            @if ($badCredentials)
                {{-- The sign-in problem, right under the fields, on one line
                     (role=alert: read out when it appears). E.g. "Invalid
                     credentials. 4 attempts left before lockout.", or "Too many
                     failed attempts. Try again in 10 minutes or ask an Admin." --}}
                <div id="login-error" role="alert" data-login-error class="mt-2 flex items-start gap-2 text-[13px] text-critical motion-safe:animate-error-in">
                    <svg class="mt-px h-4 w-4 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 8v5M12 16h.01"/></svg>
                    <p><span class="font-semibold">{{ $errors->first('login') }}</span>
                        @if ($errors->has('login_hint'))
                            {{ $errors->first('login_hint') }}
                        @endif
                    </p>
                </div>
            @else
                <x-input-error id="password-error" :messages="$errors->get('password')" class="mt-1.5 !text-xs" />
            @endif
        </div>

        <label for="remember_me" class="flex items-center gap-2 text-[13px] text-ink-muted">
            <input id="remember_me" type="checkbox" class="h-[18px] w-[18px] rounded border-line-strong text-[#0b1e3f] shadow-sm focus:ring-[#0b1e3f]" name="remember">
            {{ __('Remember me') }}
        </label>

        <button type="submit" class="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-[#0b1e3f] text-base font-bold text-white hover:bg-[#13294f] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0b1e3f] focus-visible:ring-offset-2 dark:bg-accent dark:hover:bg-accent/90">
            {{ __('Log in') }}
            <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M13 6l6 6-6 6"/></svg>
        </button>
    </form>

    @if (Route::has('password.request'))
        <div class="mt-3 text-center">
            <a class="text-[13px] font-semibold text-ink-muted hover:text-ink" href="{{ route('password.request') }}">{{ __('Forgot your password?') }}</a>
        </div>
    @endif
</x-guest-layout>
