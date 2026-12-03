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
use App\Exceptions\GoogleAuthException;
use Throwable;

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

    public function callback(Request $request): RedirectResponse
    {
        if ($request->has('error')) {
            $request->session()->forget(['state', 'google_auth_code_challenge']);

            return $this->redirectToFrontend([
                'error' => 'authentication_cancelled',
            ]);
        }

        try {
            $googleUser = Socialite::driver('google')->user();

            $codeChallenge = $request->session()->pull(
                'google_auth_code_challenge'
            );

            if (! $codeChallenge) {
                return $this->redirectToFrontend([
                    'error' => 'invalid_request',
                ]);
            }

            $user = $this->googleAuthService->authenticate($googleUser);

            $code = $this->googleAuthCodeService->generate(
                $user->id,
                $codeChallenge
            );

            return $this->redirectToFrontend([
                'code' => $code,
            ]);
        } catch (InvalidStateException) {
            return $this->redirectToFrontend([
                'error' => 'invalid_state',
            ]);
        } catch (GoogleAuthException $exception) {
            return $this->redirectToFrontend([
                'error' => $exception->errorCode,
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return $this->redirectToFrontend([
                'error' => 'authentication_failed',
            ]);
        } finally {
            $request->session()->forget(['state', 'google_auth_code_challenge']);
        }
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

    private function redirectToFrontend(array $parameters): RedirectResponse
    {
        return redirect()->away(
            rtrim(config('app.frontend_url'), '/')
                . '/auth/callback?'
                . http_build_query($parameters)
        )->withHeaders([
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
