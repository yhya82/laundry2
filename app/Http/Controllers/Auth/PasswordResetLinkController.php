<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    public const NEUTRAL_STATUS = 'If that email belongs to an active account, a password reset link is on its way. Check your inbox.';

    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // Only ACTIVE accounts get a link -- a deactivated account must not
        // be able to reset its way back in.
        $user = User::where('email', $request->input('email'))->first();

        if ($user?->is_active) {
            Password::sendResetLink($request->only('email'));
        }

        // The SAME answer whatever happened (sent, unknown email, deactivated,
        // or "wait before asking again"), so this page can't be used to find
        // out which emails are staff accounts.
        return back()->with('status', self::NEUTRAL_STATUS);
    }
}
