<?php

namespace App\Services\Profile;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Illuminate\Support\Arr;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ProfileService
{
    public function update(User $user, array $data): User
    {
        $user->fill(Arr::only($data, ['name', 'last_name', 'email']));

        $emailChanged = $user->isDirty('email');

        DB::transaction(function () use ($user, $emailChanged) {
            if ($emailChanged) {
                $user->email_verified_at = null;
            }

            $user->save();

            if ($emailChanged) {
                $this->revokeTokens($user);
            }
        });

        if ($emailChanged) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (TransportExceptionInterface $exception) {
                report($exception);
            }
        }

        return $user;
    }

    public function updatePassword(User $user, string $password): User
    {
        $user->update([
            'password' => Hash::make($password),
        ]);

        return $user;
    }

    public function delete(User $user): void
    {
        if ($user->membership()->where('role', 'admin')->exists()) {
            throw new ConflictHttpException(
                'You cannot delete your account while you are an administrator of an orchestra.'
            );
        }

        $this->revokeTokens($user);

        $user->delete();
    }

    private function revokeTokens(User $user): void
    {
        DB::table('oauth_access_tokens')
            ->where('user_id', $user->id)
            ->update([
                'revoked' => true,
            ]);
    }
}
