<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\TwoFactor;
use App\Support\UserSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * My profile → Two-step sign-in: set it up with an authenticator app (scan the QR code, then type a
 * code to prove it works), see the recovery codes once, make new ones, or turn it off (where it is
 * required, that means setting it up again on a new phone). An administrator can reset it for someone
 * who has lost their phone and their codes.
 */
class TwoFactorController extends Controller
{
    private const SETUP = 'two_factor.setup_secret';

    public function show(Request $request): View
    {
        $user = $request->user();
        $secret = null;
        if (! TwoFactor::isOn($user)) {
            $secret = $request->session()->get(self::SETUP) ?: TwoFactor::newSecret();
            $request->session()->put(self::SETUP, $secret);
        }

        return view('profile.two-factor', [
            'user' => $user,
            'on' => TwoFactor::isOn($user),
            'required' => TwoFactor::isRequiredFor($user),
            'expected' => TwoFactor::isExpectedOf($user),
            'secret' => $secret ? TwoFactor::readable($secret) : null,
            'qr' => $secret ? TwoFactor::qrDataUri($user, $secret) : null,
            'codes' => $request->session()->get('recovery_codes'),
            'codesLeft' => TwoFactor::codesLeft($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $secret = $request->session()->get(self::SETUP);
        if (TwoFactor::isOn($user)) {
            return redirect()->route('profile.two-factor');
        }
        $step = $secret ? TwoFactor::verifyNew($secret, $data['code']) : null;
        if ($step === null) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Make sure you scanned this page\'s QR code, and that the time on your phone is correct.']);
        }
        $codes = TwoFactor::enable($user, $secret, $step);
        $request->session()->forget(self::SETUP);
        activity('auth')->causedBy($user)->performedOn($user)->event('two_factor_on')->withProperties(['ip' => $request->ip()])->log('Turned on two-step sign-in');

        return redirect()->route('profile.two-factor')->with('recovery_codes', $codes)
            ->with('status', 'Two-step sign-in is on. Keep the recovery codes below somewhere safe.');
    }

    public function regenerate(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(TwoFactor::isOn($user), 404);
        $codes = TwoFactor::regenerateCodes($user);
        activity('auth')->causedBy($user)->performedOn($user)->event('two_factor_codes')->withProperties(['ip' => $request->ip()])->log('Made new recovery codes');

        return redirect()->route('profile.two-factor')->with('recovery_codes', $codes)->with('status', 'New recovery codes made; the old ones no longer work.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $required = TwoFactor::isRequiredFor($user);
        TwoFactor::disable($user);
        UserSessions::endOthers($user);
        $request->session()->forget(self::SETUP);
        activity('auth')->causedBy($user)->performedOn($user)->event('two_factor_off')->withProperties(['ip' => $request->ip()])
            ->log($required ? 'Started two-step sign-in again (new phone)' : 'Turned off two-step sign-in');

        // Where it is required, turning it off only means setting it up again (a new phone)
        return redirect()->route('profile.two-factor')->with('status', $required
            ? 'Now scan the new QR code with the authenticator app on your new phone.'
            : 'Two-step sign-in is off.');
    }

    /** Admin → Users: for someone who has lost their phone and their recovery codes (they set it up again). */
    public function reset(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 403, 'Ask another administrator to reset your own two-step sign-in.');
        if (! TwoFactor::isOn($user)) {
            return back()->with('status', $user->name.' has no two-step sign-in to reset.');
        }
        TwoFactor::disable($user);
        UserSessions::endOthers($user);
        activity('admin')->causedBy($request->user())->performedOn($user)->event('two_factor_reset')->log('Reset two-step sign-in');

        return back()->with('status', 'Two-step sign-in reset for '.$user->name.'.'.(TwoFactor::isRequiredFor($user) ? ' They will set it up again at their next sign-in.' : ''));
    }
}
