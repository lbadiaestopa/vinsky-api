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
use App\Http\Requests\Api\V1\Auth\GoogleRedirectRequest;
use App\Http\Requests\Api\V1\Auth\GoogleExchangeRequest;
use App\Services\Auth\GoogleAuthCodeService;
use App\Services\Auth\AuthService;
use App\Models\User;

class GoogleAuthController extends Controller
{
    public function __construct(
        private GoogleAuthService $googleAuthService,
        private GoogleAuthCodeService $googleAuthCodeService,
        private AuthService $authService
    ) {}

    public function redirect(GoogleRedirectRequest $request): RedirectResponse
    {
        $request->session()->put(
            'google_auth_code_challenge',
            $request->validated('code_challenge')
        );

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): JsonResponse|RedirectResponse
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

        $codeChallenge = $request->session()->pull('google_auth_code_challenge');

        if (! $codeChallenge) {
            return response()->json([
                'message' => 'Missing authentication code challenge.',
            ], 400);
        }

        $user = $this->googleAuthService->authenticate($googleUser);

        $code = $this->googleAuthCodeService->generate(
            $user->id,
            $codeChallenge
        );

        return redirect()->away(
            config('app.frontend_url') . '/auth/callback?code=' . $code
        )->withHeaders([
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function exchange(GoogleExchangeRequest $request): JsonResponse
    {
        $userId = $this->googleAuthCodeService->consume(
            $request->validated('code'),
            $request->validated('code_verifier')
        );

        if (! $userId) {
            return response()->json([
                'message' => 'Invalid or expired authentication code.',
            ], 401);
        }

        $user = User::find($userId);

        if (! $user || ! $user->google_id || ! $user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Unable to authenticate user.',
            ], 401);
        }

        return response()->json([
            'user' => new UserResource($user),
            'token' => $this->authService->issueToken($user),
        ])->header('Cache-Control', 'no-store');
    }
}
