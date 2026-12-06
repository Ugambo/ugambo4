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

        // Only active accounts get a link. The answer is the same whether or not
        // the address exists, so the form cannot be used to discover staff emails.
        $user = User::where('email', strtolower($request->string('email')))->first();
        if ($user && $user->is_active) {
            Password::sendResetLink(['email' => $user->email]);
        }

        return back()->with('status', 'If that email belongs to an active e-Office account, a password reset link has been sent to it.');
    }
}
