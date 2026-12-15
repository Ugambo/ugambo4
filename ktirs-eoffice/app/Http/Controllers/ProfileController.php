<?php

namespace App\Http\Controllers;

use App\Services\Sms\SmsSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Staff can change their own phone number, email and text-message preferences and password.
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
            'sms_alerts' => ['boolean'],
        ]);
        if ($request->boolean('sms_alerts') && SmsSender::normalise($validated['phone'] ?? null) === null) {
            throw ValidationException::withMessages(['phone' => 'Give a mobile number to receive text messages.']);
        }

        $request->user()->update([
            'phone' => $validated['phone'] ?? null,
            'email_notifications' => $request->boolean('email_notifications'),
            'sms_alerts' => $request->boolean('sms_alerts'),
        ]);

        return redirect()->route('profile.edit')->with('status', 'Profile saved.');
    }
}
