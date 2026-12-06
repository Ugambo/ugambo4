<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Staff can change their own phone number, email preference and password.
 * Name, email, staff ID, rank and posting are managed by the administrator.
 * Accounts are never deleted (deactivated by the admin instead).
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()->load('directorate', 'department', 'roles')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'email_notifications' => ['boolean'],
        ]);

        $request->user()->update([
            'phone' => $validated['phone'] ?? null,
            'email_notifications' => $request->boolean('email_notifications'),
        ]);

        return redirect()->route('profile.edit')->with('status', 'Profile saved.');
    }
}
