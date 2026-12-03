<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Exceptions\GoogleAuthException;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Contracts\User as SocialiteUser;

class GoogleAuthService
{
    public function authenticate(SocialiteUser $googleUser): User
    {
        $googleId = $googleUser->getId();
        $email = $googleUser->getEmail();
        $data = $googleUser->getRaw();

        if (! $googleId || ! $email || ($data['email_verified'] ?? false) !== true) {
            throw new GoogleAuthException(
                'identity_not_verified',
                'Google could not verify your identity.'
            );
        }

        $isGmail = str_ends_with(strtolower($email), '@gmail.com');
        $isWorkspace = ! empty($data['hd']);

        if (! $isGmail && ! $isWorkspace) {
            throw new GoogleAuthException(
                'unsupported_account',
                'Only Gmail and Google Workspace accounts are supported.'
            );
        }

        return DB::transaction(function () use ($googleId, $email, $data) {
            $user = User::where('google_id', $googleId)->first();

            if ($user) {
                if (! $user->hasVerifiedEmail()) {
                    throw new GoogleAuthException(
                        'email_not_verified',
                        'Please verify your email address before logging in.'
                    );
                }

                return $user;
            }

            if (User::where('email', $email)->exists()) {
                throw new GoogleAuthException(
                    'account_exists',
                    'An account with this email already exists. Please use your usual login method.',
                    409
                );
            }

            $user = new User([
                'name' => $data['given_name'] ?? 'Google User',
                'last_name' => $data['family_name'] ?? '',
                'email' => $email,
                'google_id' => $googleId,
                'password' => null,
            ]);

            $user->email_verified_at = now();
            $user->save();

            return $user;
        });
    }
}