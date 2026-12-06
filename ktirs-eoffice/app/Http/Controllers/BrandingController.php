<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class BrandingController extends Controller
{
    public function logo(): Response
    {
        $path = Setting::get('logo_path');
        if ($path && Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->response($path, 'logo', ['Cache-Control' => 'public, max-age=86400']);
        }

        return response()->file(public_path('images/ktirs-logo.png'), ['Cache-Control' => 'public, max-age=86400']);
    }
}
