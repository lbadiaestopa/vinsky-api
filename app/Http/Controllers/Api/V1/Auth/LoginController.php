<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Services\Auth\AuthService;
use App\Http\Resources\UserResource;

class LoginController extends Controller
{
    public function __construct(
        private AuthService $authService
    ) {}

    /**
     * Login
     *
     * Authenticates a user using their email address and local
     * password and returns a Laravel Passport access token.
     *
     * Only users with a verified email address can log in.
     * Users who have changed their email address must verify
     * the new address before signing in again.
     *
     * Accounts registered exclusively through Google cannot
     * authenticate using this endpoint and must use the
     * Google authentication flow instead.
     *
     * @unauthenticated
     *
     * @group Authentication
     *
     * @response 200 {
     *   "user": {
     *     "id": 1,
     *     "name": "Ludwig",
     *     "last_name": "van Beethoven",
     *     "email": "beethoven@admin.com",
     *     "is_google_account": false,
     *     "has_local_password": true
     *   },
     *   "token": "example-access-token"
     * }
     *
     * @response 401 scenario="Invalid credentials or account without local password" {
     *   "message": "Invalid credentials"
     * }
     *
     * @response 403 scenario="Email address not verified" {
     *   "message": "Please verify your email address before logging in."
     * }
     *
     * @response 422 scenario="Validation failed" {
     *   "message": "The email field is required.",
     *   "errors": {
     *     "email": [
     *       "The email field is required."
     *     ]
     *   }
     * }
     *
     * @responseField user.is_google_account boolean Whether the account is associated with Google authentication.
     * @responseField user.has_local_password boolean Whether the user has a local password.
     * @responseField token string Laravel Passport personal access token used to authenticate subsequent API requests.
     */
    public function store(LoginRequest $request)
    {
        $user = $this->authService->attemptLogin(
            $request->validated()
        );

        if (! $user) {
            return response()->json([
                'message' => 'Invalid credentials',
            ], 401);
        }

        if (! $user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Please verify your email address before logging in.',
            ], 403);
        }

        $token = $this->authService->issueToken($user);

        return response()->json([
            'user' => new UserResource($user),
            'token' => $token,
        ], 200);
    }
}
