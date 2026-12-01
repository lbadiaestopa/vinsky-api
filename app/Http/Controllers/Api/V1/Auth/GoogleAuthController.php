<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\Auth\GoogleAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

class GoogleAuthController extends Controller
{
    public function __construct(
        private GoogleAuthService $googleAuthService
    ) {}

    public function redirect(): RedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): JsonResponse
    {
        if ($request->has('error')) {
            return response()->json([
                'message' => 'Google authentication was cancelled or denied.',
            ], 400);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            return response()->json([
                'message' => 'Invalid authentication state.',
            ], 403);
        }

        $user = $this->googleAuthService->authenticate($googleUser);

        return response()->json([
            'user' => new UserResource($user),
        ]);
    }
}