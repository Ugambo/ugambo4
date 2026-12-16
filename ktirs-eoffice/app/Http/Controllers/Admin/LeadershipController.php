<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LeadershipProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The Governor, the Executive Chairman and the Executive Directors shown on the landing page. */
class LeadershipController extends Controller
{
    public function index(): View
    {
        return view('admin.leadership.index', ['slots' => LeadershipProfile::slots()]);
    }

    public function edit(string $slot): View
    {
        return view('admin.leadership.edit', ['profile' => $this->find($slot)]);
    }

    public function update(Request $request, string $slot): RedirectResponse
    {
        $profile = $this->find($slot);
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'title' => ['nullable', 'string', 'max:150'],
            'short_profile' => ['nullable', 'string', 'max:1500'],
            'message' => ['nullable', 'string', 'max:3000'],
            'is_published' => ['boolean'],
            'photo' => ['nullable', 'file', 'max:3072', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=4000,max_height=4000'],
            'remove_photo' => ['boolean'],
        ]);

        $old = $profile->photo_path;
        $profile->fill([
            'full_name' => $data['full_name'],
            'title' => $data['title'] ?? null,
            'short_profile' => $data['short_profile'] ?? null,
            'message' => $data['message'] ?? null,
            'is_published' => $request->boolean('is_published'),
            'updated_by' => $request->user()->id,
        ]);
        if ($request->hasFile('photo')) {
            $file = $request->file('photo');
            $profile->photo_path = $file->storeAs('branding/leadership', $profile->slot.'-'.Str::random(24).'.'.$file->guessExtension(), 'local');
        } elseif ($request->boolean('remove_photo')) {
            $profile->photo_path = null;
        }
        $profile->save();
        if ($old && $old !== $profile->photo_path) {
            Storage::disk('local')->delete($old);
        }

        return redirect()->route('admin.leadership.index')
            ->with('status', $profile->is_published ? 'Saved and shown on the landing page.' : 'Saved. Not shown on the landing page until published.');
    }

    /** The photo, for the administrator, published or not. */
    public function photo(string $slot): Response
    {
        $profile = $this->find($slot);
        abort_unless($profile->photo_path && Storage::disk('local')->exists($profile->photo_path), 404);

        return Storage::disk('local')->response($profile->photo_path, 'photo', ['Cache-Control' => 'no-store, private']);
    }

    private function find(string $slot): LeadershipProfile
    {
        abort_unless(LeadershipProfile::validSlot($slot), 404);

        return LeadershipProfile::slots()->firstWhere('slot', $slot) ?? abort(404);
    }
}
