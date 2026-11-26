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

    {{-- Login problems (wrong details, locked, deactivated) as one clear alert. --}}
    @if ($errors->has('login'))
        <div class="mb-5 flex items-start gap-2.5 rounded-xl border border-critical bg-critical-soft px-3.5 py-3" role="alert">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" class="w-5 h-5 flex-none text-critical" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
            </svg>
            <div class="min-w-0">
                <p class="text-sm font-semibold text-critical">{{ $errors->first('login') }}</p>
                @if ($errors->has('login_fields'))
                    {{-- Helpful without saying WHICH field was wrong. --}}
                    <p class="text-xs text-ink-muted mt-0.5">Check your email and password, and that Caps Lock is off.</p>
                @endif
                @if ($errors->has('login_hint'))
                    <p class="text-xs text-ink-muted mt-0.5">{{ $errors->first('login_hint') }}</p>
                @endif
                @if (Route::has('password.request'))
                    <a href="{{ route('password.request') }}" class="mt-1.5 inline-block text-xs font-semibold text-accent-ink hover:underline">Forgot your password?</a>
                @endif
            </div>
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
        // Wrong email or password: both fields are outlined (we never say
        // WHICH one was wrong) and the cursor goes back to the password.
        $badCredentials = $errors->has('login_fields');
        $emailInvalid = $errors->has('email') || $badCredentials;
        $passwordInvalid = $errors->has('password') || $badCredentials;

        // The cursor starts in the first field that needs attention.
        $focus = match (true) {
            $errors->has('email') => 'email',
            $errors->has('password'), $badCredentials => 'password',
            default => 'email',
        };

        // "!" so the red error border wins over the input's normal (and focus) border.
        $invalidClasses = '!border-critical focus:!ring-critical';
    @endphp

    <form method="POST" action="{{ route('login') }}" class="space-y-4" novalidate>
        @csrf

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block w-full {{ $emailInvalid ? $invalidClasses : '' }}" type="email" name="email" :value="old('email')" required :autofocus="$focus === 'email'" autocomplete="username" aria-describedby="email-error" :aria-invalid="$emailInvalid ? 'true' : 'false'" />
            <x-input-error id="email-error" :messages="$errors->get('email')" class="mt-1.5 !text-xs" />
        </div>

        <div>
            <x-input-label for="password" :value="__('Password')" />
            <x-password-input id="password" name="password" required :autofocus="$focus === 'password'" autocomplete="current-password" aria-describedby="password-error" :aria-invalid="$passwordInvalid ? 'true' : 'false'" class="{{ $passwordInvalid ? $invalidClasses : '' }}" />
            @if ($badCredentials)
                {{-- Shown in the alert box above; kept here only for screen readers (aria-describedby). --}}
                <p id="password-error" class="sr-only">Invalid credentials. Check your email and password, and that Caps Lock is off.</p>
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
