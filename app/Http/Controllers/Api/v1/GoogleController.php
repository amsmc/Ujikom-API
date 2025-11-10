<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use Laravel\Socialite\Facades\Socialite;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use App\Models\User;

class GoogleController extends Controller
{
    public function redirectToGoogle()
    {
        try {
            $url = Socialite::driver('google')->stateless()->redirect()->getTargetUrl();
            return response()->json([
                'status' => 'success',
                'url' => $url
            ]);
        } catch (\Exception $e) {
            Log::error('Google redirect error: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Google OAuth not configured properly: ' . $e->getMessage()
            ], 500);
        }
    }

    public function handleGoogleCallback()
    {
        try {
            $googleUser = Socialite::driver('google')->stateless()->user();

            // Check if user exists, otherwise create
            $user = User::where('email', $googleUser->getEmail())->first();

            if ($user) {
                // Update profile photo if changed
                if ($googleUser->getAvatar() && $user->profile_photo !== $googleUser->getAvatar()) {
                    $user->update(['profile_photo' => $googleUser->getAvatar()]);
                }
            } else {
                // Create new user
                $user = User::create([
                    'name' => $googleUser->getName(),
                    'email' => $googleUser->getEmail(),
                    'password' => bcrypt(Str::random(16)),
                    'role' => 'user',
                    'email_verified_at' => now(),
                    'profile_photo' => $googleUser->getAvatar()
                ]);
            }

            // Create token
            $token = $user->createToken('auth_token')->plainTextToken;

            Log::info('Google login successful for: ' . $user->email);

            // Redirect to frontend with token and user data
            $userData = base64_encode(json_encode($user));
            return redirect('http://localhost:5173/auth/callback?token=' . $token . '&user=' . $userData);

} catch (\Exception $e) {
    Log::error('Google redirect error: ' . $e->getMessage());
    return response()->json([
        'status' => 'error',
        'message' => 'Google OAuth not configured properly: ' . $e->getMessage() // <-- Ini yang akan muncul
    ], 500);
}
    }
}
