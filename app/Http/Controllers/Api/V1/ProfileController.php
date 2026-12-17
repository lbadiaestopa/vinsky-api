<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Resources\UserResource;
use App\Services\Profile\ProfileService;
use App\Http\Requests\Api\V1\Profile\ProfileUpdateRequest;
use App\Http\Requests\Api\V1\Profile\UpdatePasswordRequest;

/**
 * @group Users
 */
class ProfileController extends Controller
{
    public function __construct(
        private ProfileService $profileService
    ) {}

    /**
     * Get profile
     *
     * Returns the authenticated user's profile, including
     * information about their authentication method.
     *
     * @response 200 {
     *   "data": {
     *     "id": 1,
     *     "name": "John",
     *     "last_name": "Doe",
     *     "email": "john@example.com",
     *     "is_google_account": false,
     *     "has_local_password": true
     *   }
     * }
     *
     * @responseField data.is_google_account boolean Whether the account is associated with Google authentication.
     * @responseField data.has_local_password boolean Whether the user has a local password.
     */
    public function show(Request $request)
    {
        return new UserResource($request->user());
    }

    /**
     * Update profile
     *
     * Updates the authenticated user's personal information.
     *
     * Changing the email address requires the current password,
     * resets email verification, and revokes all access tokens.
     * A verification email is requested for the new address.
     * The user must verify it before signing in again.
     *
     * Google accounts can update their name and last name,
     * but cannot change their email address.
     *
     * @response 200 {
     *   "data": {
     *     "id": 1,
     *     "name": "Updated John",
     *     "last_name": "Doe",
     *     "email": "updated@example.com",
     *     "is_google_account": false,
     *     "has_local_password": true
     *   }
     * }
     *
     * @response 422 scenario="Invalid or missing current password" {
     *   "message": "The current password is required and must be correct to change your email address.",
     *   "errors": {
     *     "current_password": [
     *       "The current password is required and must be correct to change your email address."
     *     ]
     *   }
     * }
     *
     * @response 422 scenario="Google account email change" {
     *   "message": "Google accounts cannot change their email address.",
     *   "errors": {
     *     "email": [
     *       "Google accounts cannot change their email address."
     *     ]
     *   }
     * }
     *
     * @response 422 scenario="Email already in use" {
     *   "message": "The email has already been taken.",
     *   "errors": {
     *     "email": [
     *       "The email has already been taken."
     *     ]
     *   }
     * }
     */
    public function update(ProfileUpdateRequest $request)
    {
        $user = $request->user();

        $updatedUser = $this->profileService->update(
            $user,
            $request->validated()
        );

        return new UserResource($updatedUser);
    }

    /**
     * Update password
     *
     * Updates the authenticated user's local password.
     * The current password must be provided and validated.
     *
     * Accounts without a local password, including accounts
     * registered exclusively through Google, cannot use this endpoint.
     *
     * @response 200 {
     *   "message": "Password updated successfully."
     * }
     *
     * @response 422 scenario="Incorrect current password" {
     *   "message": "The current password is incorrect.",
     *   "errors": {
     *     "current_password": [
     *       "The current password is incorrect."
     *     ]
     *   }
     * }
     *
     * @response 422 scenario="Account without local password" {
     *   "message": "Your account does not have a local password.",
     *   "errors": {
     *     "current_password": [
     *       "Your account does not have a local password."
     *     ]
     *   }
     * }
     */
    public function updatePassword(UpdatePasswordRequest $request)
    {
        $user = $request->user();

        $this->profileService->updatePassword(
            $user,
            $request->password
        );

        return response()->json([
            'message' => 'Password updated successfully.',
        ]);
    }

    /**
     * Delete profile
     *
     * Permanently deletes the authenticated user's account
     * and revokes all associated access tokens.
     *
     * Users who administer an orchestra cannot delete their
     * account while they retain that responsibility.
     *
     * @response 204
     * @response 409 scenario="User is an orchestra administrator"
     */
    public function destroy(Request $request)
    {
        $this->profileService->delete($request->user());

        return response()->noContent();
    }
}
