<?php

namespace App\Http\Controllers;

use App\Support\SignatureImage;
use App\Support\SigningGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** A user's own signature image and signing PIN. */
class SignatureController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'signature_file' => ['nullable', 'required_without:signature_data', 'file', 'max:2048', 'mimes:png,jpg,jpeg'],
            'signature_data' => ['nullable', 'required_without:signature_file', 'string', 'max:3000000'],
        ], ['signature_file.required_without' => 'Upload an image or draw your signature.']);

        $png = $request->hasFile('signature_file')
            ? SignatureImage::fromUpload($request->file('signature_file'))
            : SignatureImage::fromDataUrl($request->input('signature_data'));

        $user = $request->user();
        $replaced = $user->hasSignature();
        SignatureImage::storeFor($user, $png);

        activity('auth')->causedBy($user)->performedOn($user)->event('signature')
            ->log($replaced ? 'Replaced signature' : 'Added signature');

        return redirect()->route('profile.edit')->withFragment('signature')->with('status', 'Signature saved.');
    }

    /** Streams the signed-in user's own signature (for the preview on the profile page). */
    public function show(Request $request): Response
    {
        $path = $request->user()->signature_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'signature.png', [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function updatePin(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'pin' => ['required', 'digits:6', 'confirmed'],
        ], [
            'pin.digits' => 'The PIN must be exactly 6 digits.',
            'current_password.current_password' => 'Your password is not correct.',
        ]);

        if (SigningGuard::isWeakPin($data['pin'])) {
            throw ValidationException::withMessages(['pin' => 'Choose a PIN that is not a repeated or running sequence (e.g. not 111111 or 123456).']);
        }

        $user = $request->user();
        $replaced = $user->hasSigningPin();
        $user->forceFill(['signing_pin' => Hash::make($data['pin']), 'pin_set_at' => now()])->save();

        activity('auth')->causedBy($user)->performedOn($user)->event('pin')
            ->log($replaced ? 'Changed signing PIN' : 'Set signing PIN');

        return redirect()->route('profile.edit')->withFragment('signature')->with('status', 'Signing PIN saved.');
    }
}
