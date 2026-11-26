<?php

/*
| AUTHENTICATION -- login, lockout, password reset, sessions.
| Each test states the CORRECT behaviour; a failure means a fixed problem has come back.
*/

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

it('locks out one device that sprays a password across many different emails', function () {
    // Password spraying: same IP, a new email each time.
    foreach (range(1, 30) as $i) {
        $this->post('/login', ['email' => "nobody{$i}@example.com", 'password' => 'Summer2026!']);
    }

    $user = User::factory()->create(['password' => 'correct-horse-battery']);
    $response = $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-battery']);

    // After 30 failures in a row from one device, it should be slowed down
    // (429 or a "too many attempts" error) -- not signed straight in.
    expect(auth()->check())->toBeFalse('30 failed logins from one IP across different emails were never throttled');
    expect($response->status() === 429 || session('errors')?->has('login'))->toBeTrue();
});

it('really locks the ACCOUNT, not only the email+device pair', function () {
    $user = User::factory()->create(['password' => 'correct-horse-battery']);

    // Attacker on device A uses up the attempts.
    foreach (range(1, 10) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->post('/login', ['email' => $user->email, 'password' => "wrong-{$i}"]);
    }

    // Same attacker continues from device B, which "This account is locked" implies is impossible.
    foreach (range(1, 10) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->post('/login', ['email' => $user->email, 'password' => "wrong-b-{$i}"]);
    }
    $last = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.3'])
        ->post('/login', ['email' => $user->email, 'password' => 'still-wrong']);

    expect(session('errors')?->first('login'))->toContain('Too many');
});

it('gives the same forgot-password answer for unknown and known emails (no account discovery)', function () {
    $user = User::factory()->create();

    $known = $this->post('/forgot-password', ['email' => $user->email]);
    $knownMessage = session('status') ?? session('errors')?->first('email');

    $this->flushSession();

    $unknown = $this->post('/forgot-password', ['email' => 'not-a-user@example.com']);
    $unknownMessage = session('status') ?? session('errors')?->first('email');

    expect($unknownMessage)->toBe($knownMessage, 'forgot-password reveals which emails have accounts');
});

it('does not send password reset links to deactivated accounts', function () {
    Notification::fake();
    $user = User::factory()->create(['is_active' => false]);

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertNotSentTo($user, ResetPassword::class);
});

it('throttles the forgot-password endpoint per device', function () {
    foreach (range(1, 30) as $i) {
        $last = $this->post('/forgot-password', ['email' => "spam{$i}@example.com"]);
    }

    expect($last->status())->toBe(429, 'forgot-password can be hammered with no limit');
});

it('regenerates the session id at login (no session fixation)', function () {
    $user = User::factory()->create(['password' => 'correct-horse-battery']);
    $this->get('/login');
    $before = session()->getId();

    $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-battery']);

    expect(auth()->check())->toBeTrue()
        ->and(session()->getId())->not->toBe($before);
});

it('blocks a deactivated user even with the right password', function () {
    $user = User::factory()->create(['password' => 'correct-horse-battery', 'is_active' => false]);

    $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-battery']);

    expect(auth()->check())->toBeFalse();
});

it('forces a temporary password to be changed before any other page', function () {
    $user = admin(['must_change_password' => true]);

    foreach (['/dashboard', '/customers', '/orders', '/settings', '/users'] as $url) {
        $this->actingAs($user)->get($url)->assertRedirect(route('password.change'));
    }
});

it('does not let a signed-in user permanently delete their own account', function () {
    // Users are deactivated, never deleted -- orders, payments and the audit
    // log need a real name attached (see UserController::toggleActive).
    $user = laundryStaff(['password' => 'correct-horse-battery']);

    $this->actingAs($user)->delete('/profile', ['password' => 'correct-horse-battery']);

    expect(User::find($user->id))->not->toBeNull('a user deleted their own account via DELETE /profile');
});

it('throttles wrong guesses on the confirm-password screen', function () {
    $user = admin(['password' => 'correct-horse-battery']);

    foreach (range(1, 20) as $i) {
        $last = $this->actingAs($user)->post('/confirm-password', ['password' => "guess-{$i}"]);
    }

    expect($last->status() === 429 || str_contains((string) session('errors')?->first('password'), 'Too many'))
        ->toBeTrue('confirm-password allows unlimited guesses');
});

it('does not reveal internal health details to anonymous visitors', function () {
    $json = $this->get('/health')->json();

    expect($json)->not->toHaveKey('checks', '/health exposes database/migration/queue/disk details publicly');
});

it('sends basic security headers on app pages', function () {
    $response = $this->actingAs(admin())->get('/dashboard');

    expect($response->headers->get('X-Frame-Options') ?? $response->headers->get('Content-Security-Policy'))
        ->not->toBeNull('no clickjacking protection (X-Frame-Options / CSP frame-ancestors)');
    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});
