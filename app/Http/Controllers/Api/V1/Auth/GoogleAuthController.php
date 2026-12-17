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

/**
 * @group Authentication
 *
 * Google OAuth 2.0 authentication using Laravel Socialite
 * and a secure, PKCE-inspired authorization code exchange.
 */

class GoogleAuthController extends Controller
{
    public function __construct(
        private GoogleAuthService $googleAuthService,
        private GoogleAuthCodeService $googleAuthCodeService,
        private AuthService $authService
    ) {}

    /**
     * Redirect to Google
     *
     * Initiates Google OAuth 2.0 authentication and stores the
     * SHA-256 code challenge in the user's session.
     * The browser is redirected to Google's authorization page.
     *
     * @unauthenticated
     *
     * @response 302 scenario="Redirect to Google"
     * @response 422 scenario="Invalid code challenge" {
     *   "message": "The code challenge field format is invalid.",
     *   "errors": {
     *     "code_challenge": [
     *       "The code challenge field format is invalid."
     *     ]
     *   }
     * }
     */

    public function redirect(GoogleRedirectRequest $request): RedirectResponse
    {
        $request->session()->put(
            'google_auth_code_challenge',
            $request->validated('code_challenge')
        );

        return Socialite::driver('google')->redirect();
    }

    /**
     * Google authentication callback
     *
     * Handles Google's OAuth 2.0 callback, validates the session
     * state, and authenticates or registers the user.
     *
     * On success, redirects to the frontend with a short-lived,
     * single-use authentication code.
     *
     * On failure, redirects to the frontend with an error code.
     * This endpoint is intended to be called by Google as part
     * of the browser-based authentication flow.
     *
     * @unauthenticated
     *
     * @queryParam code string The authorization code returned by Google. No-example
     * @queryParam state string The OAuth state used to validate the authentication session. No-example
     * @queryParam error string The error returned by Google if authorization fails or is cancelled. No-example
     *
     * @response 302 scenario="Successful authentication"
     * @response 302 scenario="Authentication failed or cancelled"
     */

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

    /**
     * Exchange Google authentication code
     *
     * Exchanges a single-use authentication code and its associated
     * code verifier for a Laravel Passport access token.
     *
     * The authentication code expires after 60 seconds and cannot
     * be reused after a successful exchange.
     *
     * @unauthenticated
     *
     * @response 200 {
     *   "user": {
     *     "id": 1,
     *     "name": "John",
     *     "last_name": "Doe",
     *     "email": "john@example.com",
     *     "is_google_account": true,
     *     "has_local_password": false
     *   },
     *   "token": "example-access-token"
     * }
     * @response 401 scenario="Invalid or expired authentication code" {
     *   "message": "Invalid or expired authentication code."
     * }
     * @response 401 scenario="User authentication failed" {
     *   "message": "Unable to authenticate user."
     * }
     * @response 422 scenario="Validation failed" {
     *   "message": "The code field is required.",
     *   "errors": {
     *     "code": ["The code field is required."]
     *   }
     * }
     * @response 429 scenario="Too many requests" {
     *   "message": "Too Many Attempts."
     * }
     */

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
