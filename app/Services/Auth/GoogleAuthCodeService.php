<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

class GoogleAuthCodeService
{
    private const TTL = 60;

    public function generate(int $userId, string $codeChallenge): string
    {
        $code = Str::random(64);

        $stored = Cache::put(
            $this->cacheKey($code),
            [
                'user_id' => $userId,
                'code_challenge' => $codeChallenge,
            ],
            self::TTL
        );

        if (! $stored) {
            throw new RuntimeException('Unable to store authentication code.');
        }

        return $code;
    }

    private function cacheKey(string $code): string
    {
        return 'google_auth_code:' . hash('sha256', $code);
    }

    public function consume(string $code, string $codeVerifier): ?int
    {
        $key = $this->cacheKey($code);

        return Cache::lock($key . ':lock', 10)->get(function () use ($key, $codeVerifier) {
            $data = Cache::get($key);

            if (! $data) {
                return null;
            }

            if (! hash_equals(
                $data['code_challenge'],
                hash('sha256', $codeVerifier)
            )) {
                return null;
            }

            if (! Cache::forget($key)) {
                return null;
            }

            return $data['user_id'];
        }) ?: null;
    }
}
