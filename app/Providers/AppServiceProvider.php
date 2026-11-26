<?php

namespace App\Providers;

use App\Support\RecordingNotPwnedVerifier;
use App\Support\SecurityPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The breached-password check, but remembering whether the service
        // was reachable, so the Security Center can say when it was skipped.
        // extend() (not singleton()): Laravel's deferred ValidationServiceProvider
        // binds its own verifier later and would replace a plain binding.
        $this->app->extend(UncompromisedVerifier::class, fn ($verifier, $app) => new RecordingNotPwnedVerifier($app[HttpFactory::class]));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Settings → Security's password policy, for every password form that
        // uses Password::defaults(). A closure, so the settings are only read
        // when a password is actually being validated.
        Password::defaults(fn () => SecurityPolicy::passwordRule());

        // Request limits on the sign-in pages (on top of LoginRequest's own
        // failed-attempt lockouts). Over the limit -> 429 "Too many requests".
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('password-email', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('password-confirm', fn (Request $request) => Limit::perMinute(5)->by($request->user()?->id ?: $request->ip()));
    }
}
