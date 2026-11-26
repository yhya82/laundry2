<?php

namespace App\Http\Requests\Auth;

use App\Models\LoginEvent;
use App\Models\User;
use App\Support\SecurityPolicy;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Login with the Security Center's lockout policy (attempts + minutes are
 * configurable). Problems are reported under the `login` error key, shown
 * as one alert at the top of the login form; field problems (empty email,
 * etc.) stay under their own field.
 *
 * "Invalid credentials." is identical for an unknown email, a wrong
 * password and a deactivated account, so the page can't be used to
 * discover accounts -- the real reason is only in the Admin-only login log.
 */
class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Enter your email address.',
            'email.email' => 'Enter a valid email address, like name@example.com.',
            'password.required' => 'Enter your password.',
        ];
    }

    /**
     * Unknown email, wrong password and a deactivated account all get the
     * SAME answer, "Invalid credentials.", in the same time -- so this page
     * can't be used to find out which emails are staff accounts. The real
     * reason is recorded in the Admin-only login log.
     *
     * Three limits, each counting failed sign-ins:
     *  - this email on this device: the Security Center's lockout setting;
     *  - this device/network, across ANY emails: stops password spraying;
     *  - this account, from ANY devices: a real account lock.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $email = (string) $this->string('email');
        $password = (string) $this->input('password');
        $user = User::where('email', $email)->first();

        // Every path below does exactly ONE password check, so they all take
        // about the same time.

        if (! $user) {
            // Spend the time a real check would take, then refuse.
            Hash::check($password, self::dummyHash());
            LoginEvent::record('failed', ['email' => $email, 'reason' => 'unknown_email']);
            $this->failed();
        }

        // Deactivated: refused BEFORE signing in (no session, no "signed in"
        // row), with the same answer as a wrong password.
        if (! $user->is_active) {
            $reason = Hash::check($password, $user->password) ? 'deactivated' : 'wrong_password';
            LoginEvent::record('failed', ['user_id' => $user->id, 'email' => $user->email, 'reason' => $reason]);
            $this->failed();
        }

        // Wrong password is logged by the Failed event (RecordAuthenticationEvents).
        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            $this->failed();
        }

        // Safety net: deactivated between the check above and now.
        if (! Auth::user()->is_active) {
            Auth::logout();
            $this->failed();
        }

        RateLimiter::clear($this->throttleKey());
        RateLimiter::clear($this->accountKey());

        // A password set before the policy was tightened still lets them in,
        // but they must choose a compliant one before anything else
        // (EnforcePasswordPolicy). Only now is the real password available.
        if (! SecurityPolicy::meetsCurrentPolicy($password)) {
            $this->session()->put('password_below_policy', true);
        }
    }

    /**
     * Counts the failure on all three limits and answers "Invalid
     * credentials." -- or the lock message if this was the last one allowed.
     *
     * @throws ValidationException
     */
    protected function failed(): never
    {
        $seconds = SecurityPolicy::lockoutMinutes() * 60;

        RateLimiter::hit($this->throttleKey(), $seconds);
        RateLimiter::hit($this->deviceKey(), SecurityPolicy::DEVICE_FAILURE_MINUTES * 60);
        RateLimiter::hit($this->accountKey(), $seconds);

        // This failure was the last one allowed -- lock now (and alert
        // Admins) rather than on the next try.
        if ($this->isRateLimited()) {
            event(new Lockout($this));

            throw $this->lockedException();
        }

        $left = RateLimiter::remaining($this->throttleKey(), SecurityPolicy::lockoutAttempts());

        throw ValidationException::withMessages([
            'login' => 'Invalid credentials.',
            // Tells the form to outline both fields and put the cursor back
            // in the password field (never says WHICH was wrong).
            'login_fields' => 'invalid',
            // No time here (only on the lock message itself).
            'login_hint' => $left.' '.Str::plural('attempt', $left).' left before lockout.',
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! $this->isRateLimited()) {
            return;
        }

        event(new Lockout($this));

        throw $this->lockedException();
    }

    protected function isRateLimited(): bool
    {
        return RateLimiter::tooManyAttempts($this->throttleKey(), SecurityPolicy::lockoutAttempts())
            || RateLimiter::tooManyAttempts($this->deviceKey(), SecurityPolicy::DEVICE_FAILURE_LIMIT)
            || RateLimiter::tooManyAttempts($this->accountKey(), SecurityPolicy::accountLockoutAttempts());
    }

    protected function lockedException(): ValidationException
    {
        $seconds = max(
            RateLimiter::tooManyAttempts($this->throttleKey(), SecurityPolicy::lockoutAttempts()) ? RateLimiter::availableIn($this->throttleKey()) : 0,
            RateLimiter::tooManyAttempts($this->deviceKey(), SecurityPolicy::DEVICE_FAILURE_LIMIT) ? RateLimiter::availableIn($this->deviceKey()) : 0,
            RateLimiter::tooManyAttempts($this->accountKey(), SecurityPolicy::accountLockoutAttempts()) ? RateLimiter::availableIn($this->accountKey()) : 0,
        );
        $minutes = max(1, (int) ceil($seconds / 60));

        return ValidationException::withMessages([
            'login' => 'Too many failed attempts.',
            'login_fields' => 'locked',
            'login_hint' => 'Try again in '.$minutes.' '.Str::plural('minute', $minutes).' or ask an Admin.',
        ]);
    }

    /** This email on this device (the Security Center's lockout setting). */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }

    /** This device/network, whatever email is typed. */
    public function deviceKey(): string
    {
        return 'login-device|'.$this->ip();
    }

    /** This account, from any device. */
    public function accountKey(): string
    {
        return 'login-account|'.Str::transliterate(Str::lower($this->string('email')));
    }

    /**
     * A real bcrypt hash of a random string, made once per process, so the
     * "unknown email" path costs the same as checking a real password.
     */
    protected static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(40));
    }
}
