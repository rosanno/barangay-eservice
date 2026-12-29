<?php
// app/Http/Controllers/Api/ProfilePhotoController.php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProfilePhotoController extends Controller
{
    // The signed-in user's own photo.
    public function show(Request $request)
    {
        return $this->photoResponse($request->user());
    }

    // Back office (route requires users.manage), limited to the admin's own barangay.
    public function showForUser(Request $request, User $user)
    {
        abort_unless($user->barangay_id === $request->user()->barangay_id, 404);

        return $this->photoResponse($user);
    }

    private function photoResponse(User $user)
    {
        $path = $user->profile_photo_path;

        if (!$path || !Storage::disk('local')->exists($path)) {
            return response()->noContent();
        }

        return response()->file(
            Storage::disk('local')->path($path),
            [
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    public function store(Request $request)
    {
        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=2000,max_height=2000'],
        ]);

        $user = $request->user();
        $old = $user->profile_photo_path;

        $path = $request->file('photo')->store('profile-photos', 'local');
        abort_unless($path, 500, 'Could not save the photo.');

        $user->forceFill(['profile_photo_path' => $path])->save();

        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return response()->json(['message' => 'Profile photo updated.']);
    }

    public function destroy(Request $request)
    {
        $user = $request->user();

        if ($old = $user->profile_photo_path) {
            $user->forceFill(['profile_photo_path' => null])->save();
            Storage::disk('local')->delete($old);
        }

        return response()->noContent();
    }
}