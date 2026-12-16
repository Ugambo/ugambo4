<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class SettingsController extends Controller
{
    /** Image settings stored privately under storage/app/private/branding. */
    private const IMAGES = [
        'logo_path' => 'logo',
        'stamp_path' => 'stamp',
        'id_card_signature_path' => 'id_card_signature',
        'government_logo_path' => 'government_logo',
        'landing_hero_path' => 'landing_hero',
        'login_background_path' => 'login_background',
    ];

    /** Larger photos allowed for the landing page and sign-in backgrounds. */
    private const PHOTOS = ['landing_hero', 'login_background'];

    public function edit(): View
    {
        $values = [];
        foreach (array_keys(Setting::definitions()) as $key) {
            $values[$key] = Setting::get($key);
        }

        return view('admin.settings.edit', [
            'groups' => collect(Setting::definitions())->groupBy(fn ($def) => $def[3], preserveKeys: true),
            'values' => $values,
            'hasLogo' => (bool) Setting::get('logo_path'),
            'hasStamp' => (bool) Setting::get('stamp_path'),
            'hasCardSignature' => (bool) Setting::get('id_card_signature_path'),
            'hasGovLogo' => (bool) Setting::get('government_logo_path'),
            'hasHero' => (bool) Setting::get('landing_hero_path'),
            'hasLoginBg' => (bool) Setting::get('login_background_path'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (Setting::definitions() as $key => $def) {
            $rules[$key] = $def[2];
        }
        foreach (self::IMAGES as $key => $field) {
            $rules[$field] = in_array($field, self::PHOTOS, true)
                ? ['nullable', 'file', 'max:4096', 'mimes:png,jpg,jpeg,webp', 'dimensions:max_width=4000,max_height=4000']
                : ['nullable', 'file', 'max:2048', 'mimes:png,jpg,jpeg', 'dimensions:max_width=3000,max_height=3000'];
            $rules['remove_'.$field] = ['boolean'];
        }
        $validated = $request->validate($rules);

        foreach (array_keys(Setting::definitions()) as $key) {
            $value = $validated[$key] ?? null;
            if ($key === 'allowed_extensions') {
                $value = implode(',', array_unique(array_map(fn ($e) => strtolower(trim($e)), explode(',', $value))));
            }
            if ((string) Setting::get($key) !== (string) $value) {
                Setting::put($key, $value);
            }
        }

        foreach (self::IMAGES as $key => $field) {
            $old = Setting::get($key);
            if ($request->hasFile($field)) {
                $file = $request->file($field);
                $path = $file->storeAs('branding', $field.'-'.Str::random(24).'.'.$file->guessExtension(), 'local');
                Setting::put($key, $path);
                if ($old) {
                    Storage::disk('local')->delete($old);
                }
            } elseif ($request->boolean('remove_'.$field) && $old) {
                Storage::disk('local')->delete($old);
                Setting::put($key, null);
            }
        }

        return redirect()->route('admin.settings.edit')->with('status', 'Settings saved.');
    }

    /** Preview of the office stamp, for administrators only. */
    public function stamp(): Response
    {
        return $this->image('stamp_path', 'stamp');
    }

    /** Preview of the signature printed on ID cards, for administrators only. */
    public function cardSignature(): Response
    {
        return $this->image('id_card_signature_path', 'signature');
    }

    private function image(string $key, string $name): Response
    {
        $path = Setting::get($key);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $name, ['Cache-Control' => 'no-store, private']);
    }
}
