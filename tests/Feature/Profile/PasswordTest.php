<?php

use App\Models\User;
use Laravel\Passport\Passport;
use Illuminate\Support\Facades\Hash;

it('allows authenticated user to change password', function () {

    $user = User::factory()->create([
        'password' => Hash::make('old-password'),
    ]);

    Passport::actingAs($user);

    $response = $this->putJson('/api/v1/me/password', [
        'current_password' => 'old-password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertStatus(200);

    $this->assertTrue(
        Hash::check('new-password', $user->fresh()->password)
    );
});

it('fails when current password is incorrect', function () {

    $user = User::factory()->create([
        'password' => Hash::make('old-password'),
    ]);

    Passport::actingAs($user);

    $response = $this->putJson('/api/v1/me/password', [
        'current_password' => 'wrong-password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertStatus(422);

    $this->assertTrue(
        Hash::check('old-password', $user->fresh()->password)
    );
});

it('prevents users without a local password from changing their password', function () {

    $user = User::factory()->create([
        'google_id' => '123456789',
        'password' => null,
        'email_verified_at' => now(),
    ]);

    Passport::actingAs($user);

    $response = $this->putJson('/api/v1/me/password', [
        'current_password' => 'random-password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertStatus(422);

    $response->assertJsonValidationErrors([
        'current_password' => 'Your account does not have a local password.',
    ]);

    expect($user->fresh()->password)->toBeNull();
});
