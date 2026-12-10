<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\LoginEvent;
use App\Support\SecurityPolicy;
use App\Support\UserAgent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        $user = $request->user();

        // Your own sign-ins (and failed tries on your email) from the Security log.
        $recentLogins = LoginEvent::where('user_id', $user->id)
            ->whereIn('event', ['login', 'failed', 'lockout'])
            ->latest()->latest('id')->limit(5)->get()
            ->map(fn (LoginEvent $e) => [
                'device' => ($ua = UserAgent::describe($e->user_agent))['browser'] === 'Unknown browser' ? $ua['device'] : Str::before($ua['browser'], ' ').' · '.$ua['os'],
                'ip' => $e->ip_address,
                'when' => $e->created_at->isToday() ? 'Today '.$e->created_at->format('H:i')
                    : ($e->created_at->isYesterday() ? 'Yesterday '.$e->created_at->format('H:i') : $e->created_at->format('D j M H:i')),
                'ok' => $e->event === 'login',
                'result' => match ($e->event) {
                    'login' => 'OK',
                    'lockout' => 'Locked',
                    default => 'Failed',
                },
            ]);

        $lastLogin = LoginEvent::where('user_id', $user->id)->where('event', 'login')->latest()->latest('id')->value('created_at');

        return view('profile.edit', [
            'user' => $user,
            'recentLogins' => $recentLogins,
            'lastLogin' => $lastLogin ? Carbon::parse($lastLogin) : null,
            'expiryDays' => SecurityPolicy::passwordExpiryDays(),
            'expiresAt' => $user->passwordExpiresAt(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    // No "delete my account": staff are deactivated by an Admin, never
    // deleted, so every order, payment and audit row they touched keeps
    // their name (the foreign keys would otherwise be set to null).
}
