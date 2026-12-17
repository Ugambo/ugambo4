<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\JsonResponse;

/**
 * The web app manifest, so staff can install the e-Office on a phone or a computer ("Install app"
 * in Chrome or Edge, "Add to Home Screen" on an iPhone). The name follows the Service's short name
 * in Settings; the icons are the files in public/icons. The installed app is the same website in its
 * own window: it still signs in, and needs the server.
 */
class AppManifestController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            $short = Setting::get('org_short_name') ?: 'KTIRS';
            $orgName = Setting::get('org_name') ?: 'Katsina State Internal Revenue Service';
        } catch (\Throwable) {
            $short = 'KTIRS';
            $orgName = 'Katsina State Internal Revenue Service';
        }

        $icon = fn (string $file, string $size, string $purpose) => [
            'src' => asset('icons/'.$file), 'sizes' => $size, 'type' => 'image/png', 'purpose' => $purpose,
        ];
        $path = fn (string $route) => parse_url(route($route), PHP_URL_PATH) ?: '/';

        return response()->json([
            'id' => $path('dashboard'),
            'name' => $short.' e-Office',
            'short_name' => 'e-Office',
            'description' => 'The paperless office of the '.$orgName.'.',
            'lang' => 'en',
            'start_url' => $path('dashboard'),
            'scope' => rtrim($path('home'), '/').'/',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#ffffff',
            'theme_color' => '#0f3d2b',
            'icons' => [
                $icon('icon-192.png', '192x192', 'any'),
                $icon('icon-512.png', '512x512', 'any'),
                $icon('maskable-192.png', '192x192', 'maskable'),
                $icon('maskable-512.png', '512x512', 'maskable'),
            ],
            'shortcuts' => [
                ['name' => 'Inbox', 'url' => $path('inbox.index'), 'icons' => [$icon('icon-192.png', '192x192', 'any')]],
                ['name' => 'New document', 'url' => $path('documents.create'), 'icons' => [$icon('icon-192.png', '192x192', 'any')]],
                ['name' => 'My attendance', 'url' => $path('attendance.index'), 'icons' => [$icon('icon-192.png', '192x192', 'any')]],
            ],
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=3600',
        ], JSON_UNESCAPED_SLASHES);
    }
}
