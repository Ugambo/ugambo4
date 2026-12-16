<?php

namespace App\Http\Controllers;

use App\Models\LeadershipProfile;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public images: the logo, and the pictures an administrator uploads for the
 * landing and sign-in pages. Each is stored privately and served from here.
 */
class BrandingController extends Controller
{
    private const CACHE = ['Cache-Control' => 'public, max-age=86400'];

    public function logo(): Response
    {
        $path = Setting::get('logo_path');
        if ($path && Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->response($path, 'logo', self::CACHE);
        }

        return response()->file(public_path('images/ktirs-logo.png'), self::CACHE);
    }

    public function governmentLogo(): Response
    {
        return $this->stored('government_logo_path', 'government-logo');
    }

    public function hero(): Response
    {
        return $this->stored('landing_hero_path', 'hero');
    }

    public function loginBackground(): Response
    {
        return $this->stored('login_background_path', 'background');
    }

    /** A published leadership photo for the landing page. */
    public function leaderPhoto(string $slot): Response
    {
        $profile = LeadershipProfile::where('slot', $slot)->where('is_published', true)->first();
        abort_unless($profile && $profile->photo_path && Storage::disk('local')->exists($profile->photo_path), 404);

        return Storage::disk('local')->response($profile->photo_path, 'photo', ['Cache-Control' => 'public, max-age=3600']);
    }

    private function stored(string $key, string $name): Response
    {
        $path = Setting::get($key);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $name, self::CACHE);
    }
}
