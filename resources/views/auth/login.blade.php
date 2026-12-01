<x-guest-layout>
    <x-auth-session-status class="mb-4" :status="session('status')" />

    {{-- Why the user is here, if they were signed out (ExplainSignOut). --}}
    @if (session('signed_out_reason') === 'admin')
        <div class="mb-4 rounded-xl border border-line-strong bg-surface-2 p-3" role="status">
            <p class="text-sm font-semibold text-ink">Your session was ended by an administrator.</p>
            <p class="text-xs text-ink-muted mt-0.5">Log in again to continue.</p>
        </div>
    @elseif (session('signed_out_reason') === 'idle')
        <div class="mb-4 rounded-xl border border-line-strong bg-surface-2 p-3" role="status">
            <p class="text-sm font-semibold text-ink">You were signed out after {{ session('signed_out_minutes') }} minutes of inactivity.</p>
            <p class="text-xs text-ink-muted mt-0.5">Log in again to continue.</p>
        </div>
    @endif

    {{-- The page was left open so long its security token expired (was a bare "Page Expired" error). --}}
    @if (session('login_expired'))
        <div class="mb-5 rounded-xl border border-line-strong bg-surface-2 p-3" role="status">
            <p class="text-sm font-semibold text-ink">This page was open too long.</p>
            <p class="text-xs text-ink-muted mt-0.5">For your security it expired. Please sign in again.</p>
        </div>
    @endif

    @php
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

        // "!" so the red error border wins over the input's normal (and focus)
        // border; the soft red glow makes it obvious at a glance.
        $invalidClasses = '!border-critical focus:!ring-critical !shadow-[0_0_0_3px_rgba(220,38,38,0.15)]';

        // Shake once per failed attempt (off for "reduce motion").
        $shake = $badCredentials ? 'motion-safe:animate-shake' : '';
    @endphp

    <form method="POST" action="{{ route('login') }}" class="space-y-4" novalidate>
        @csrf

        <div class="{{ $shake }}">
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block w-full {{ $emailInvalid ? $invalidClasses : '' }}" type="email" name="email" :value="old('email')" required :autofocus="$focus === 'email'" autocomplete="username" :aria-describedby="$badCredentials ? 'login-error' : 'email-error'" :aria-invalid="$emailInvalid ? 'true' : 'false'" />
            <x-input-error id="email-error" :messages="$errors->get('email')" class="mt-1.5 !text-xs" />
        </div>

        <div>
            <div class="{{ $shake }}">
                <x-input-label for="password" :value="__('Password')" />
                <x-password-input id="password" name="password" required :autofocus="$focus === 'password'" autocomplete="current-password" :aria-describedby="$badCredentials ? 'login-error' : 'password-error'" :aria-invalid="$passwordInvalid ? 'true' : 'false'" class="{{ $passwordInvalid ? $invalidClasses : '' }}" />
            </div>

            @if ($badCredentials)
                {{-- The sign-in problem, right under the fields (role=alert: read out
                     when it appears). E.g. "Invalid credentials." + "4 attempts left
                     before lockout.", or "Too many failed attempts." + "Try again in
                     10 minutes or ask an Admin." --}}
                {{-- Plain text (no box), sliding in under the fields. --}}
                <div id="login-error" role="alert" data-login-error class="mt-2 motion-safe:animate-error-in">
                    <p class="text-sm font-semibold text-critical">{{ $errors->first('login') }}</p>
                    @if ($errors->has('login_hint'))
                        <p class="text-xs text-critical mt-0.5">{{ $errors->first('login_hint') }}</p>
                    @endif
                </div>
            @else
                <x-input-error id="password-error" :messages="$errors->get('password')" class="mt-1.5 !text-xs" />
            @endif
        </div>

        <label for="remember_me" class="flex items-center gap-2 text-sm text-ink-muted">
            <input id="remember_me" type="checkbox" class="rounded border-line-strong text-accent shadow-sm focus:ring-accent" name="remember">
            {{ __('Remember me') }}
        </label>

        <div class="pt-2 flex flex-col items-center gap-3">
            <x-primary-button class="w-full">
                {{ __('Log in') }}
            </x-primary-button>

            @if (Route::has('password.request'))
                <a class="text-sm text-ink-muted hover:text-accent-ink underline underline-offset-2" href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </a>
            @endif
        </div>
    </form>
</x-guest-layout>
