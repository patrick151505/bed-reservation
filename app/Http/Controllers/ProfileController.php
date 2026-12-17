<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** The logged-in admin's own name, email, photo and password. */
class ProfileController extends Controller
{
    private const DISK = 'local'; // private: photos are served through avatar() to logged-in users only

    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
            // So people can spot a sign-in that wasn't them.
            'devices' => $request->user()->trustedDevices()->where('expires_at', '>', now())->latest('last_used_at')->latest('id')->get(),
            'currentDevice' => \App\Models\TrustedDevice::fromRequest($request)?->id,
            'logins' => \App\Models\LoginLog::where('user_id', $request->user()->id)->latest('created_at')->latest('id')->limit(6)->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validateWithBag('profile', [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=64,min_height=64'],
            'remove_avatar' => ['nullable', 'boolean'],
        ], [
            'avatar.max' => 'The photo must be 2 MB or smaller.',
            'avatar.dimensions' => 'The photo must be at least 64 × 64 pixels.',
        ]);

        $user->fill(['name' => $data['name'], 'email' => $data['email']]);

        if ($request->hasFile('avatar') || $request->boolean('remove_avatar')) {
            if ($user->avatar_path) {
                Storage::disk(self::DISK)->delete($user->avatar_path);
            }
            $user->avatar_path = $request->hasFile('avatar') ? $request->file('avatar')->store('avatars', self::DISK) : null;
        }

        $user->save();

        return back()->with('success', 'Profile updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers(), 'different:current_password'],
        ], [
            'current_password.current_password' => 'Your current password is not correct.',
            'password.different' => 'The new password must be different from the current one.',
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make($request->input('password')),
            'remember_token' => Str::random(60), // "Remember me" on other browsers stops working
        ])->save();
        // PIN logins on other devices stop working; this browser keeps its PIN if it has one.
        $user->trustedDevices()->whereKeyNot(\App\Models\TrustedDevice::fromRequest($request)?->id ?? 0)->delete();

        return back()->with('success', 'Password changed.');
    }

    public function avatar(User $user)
    {
        abort_unless($user->avatar_path && Storage::disk(self::DISK)->exists($user->avatar_path), 404);

        return Storage::disk(self::DISK)->response($user->avatar_path, null, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
