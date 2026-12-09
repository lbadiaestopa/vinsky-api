<?php

use App\Models\User;
use App\Services\Auth\GoogleAuthCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as GoogleUser;
use App\Exceptions\GoogleAuthException;
use App\Services\Auth\GoogleAuthService;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'cache.default' => 'array',
        'app.frontend_url' => 'http://localhost:5173',
    ]);

    $this->codeService = app(GoogleAuthCodeService::class);
    $this->codeVerifier = Str::random(64);
    $this->codeChallenge = hash('sha256', $this->codeVerifier);

    $this->googleUser = (new GoogleUser())->setRaw([
        'sub' => '123456789',
        'email' => 'john@gmail.com',
        'email_verified' => true,
        'given_name' => 'John',
        'family_name' => 'Doe',
    ])->map([
        'id' => '123456789',
        'name' => 'John Doe',
        'email' => 'john@gmail.com',
    ]);
});

it('redirects to Google and stores the code challenge in the session', function () {
    Socialite::shouldReceive('driver')
        ->once()
        ->with('google')
        ->andReturnSelf();

    Socialite::shouldReceive('redirect')
        ->once()
        ->andReturn(redirect()->away('https://accounts.google.com'));

    $response = $this->get(
        '/api/v1/auth/google/redirect?code_challenge=' . $this->codeChallenge
    );

    $response->assertRedirect('https://accounts.google.com');

    $response->assertSessionHas(
        'google_auth_code_challenge',
        $this->codeChallenge
    );
});

it('rejects a redirect without a code challenge', function () {
    $this->getJson('/api/v1/auth/google/redirect')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['code_challenge']);
});

it('rejects an invalid code challenge', function () {
    $this->getJson('/api/v1/auth/google/redirect?code_challenge=invalid')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['code_challenge']);
});

it('generates an authentication code after a successful Google callback', function () {
    Socialite::shouldReceive('driver')
        ->once()
        ->with('google')
        ->andReturnSelf();

    Socialite::shouldReceive('user')
        ->once()
        ->andReturn($this->googleUser);

    $response = $this->withSession([
        'state' => 'oauth-state',
        'google_auth_code_challenge' => $this->codeChallenge,
    ])->get('/api/v1/auth/google/callback');

    $response->assertStatus(302)
        ->assertSessionMissing('google_auth_code_challenge')
        ->assertSessionMissing('state')
        ->assertHeader('Referrer-Policy', 'no-referrer');

    expect($response->headers->get('Cache-Control'))
        ->toContain('no-store');

    $location = $response->headers->get('Location');

    expect($location)->toStartWith(
        config('app.frontend_url') . '/auth/callback?code='
    );

    parse_str(parse_url($location, PHP_URL_QUERY), $query);

    expect($query['code'])->toHaveLength(64);

    $user = User::where('google_id', '123456789')->firstOrFail();

    expect($this->codeService->consume(
        $query['code'],
        $this->codeVerifier
    ))->toBe($user->id);
});

it('rejects a Google callback with an invalid state', function () {
    Socialite::shouldReceive('driver')
        ->once()
        ->with('google')
        ->andReturnSelf();

    Socialite::shouldReceive('user')
        ->once()
        ->andThrow(InvalidStateException::class);

    $this->withSession([
        'state' => 'oauth-state',
        'google_auth_code_challenge' => $this->codeChallenge,
    ])->get('/api/v1/auth/google/callback')
        ->assertStatus(302)
        ->assertRedirect(
            config('app.frontend_url') . '/auth/callback?error=invalid_state'
        )
        ->assertSessionMissing('state')
        ->assertSessionMissing('google_auth_code_challenge');

    $this->assertDatabaseCount('users', 0);
});

it('handles cancelled Google authentication', function () {
    Socialite::shouldReceive('driver')->never();

    $response = $this->withSession([
        'state' => 'oauth-state',
        'google_auth_code_challenge' => $this->codeChallenge,
    ])->get('/api/v1/auth/google/callback?error=access_denied');

    $response->assertStatus(302)
        ->assertRedirect(
            config('app.frontend_url') . '/auth/callback?error=authentication_cancelled'
        )
        ->assertSessionMissing('state')
        ->assertSessionMissing('google_auth_code_challenge')
        ->assertHeader('Referrer-Policy', 'no-referrer');

    expect($response->headers->get('Cache-Control'))
        ->toContain('no-store');

    $this->assertDatabaseCount('users', 0);
});

it('rejects a callback without a stored code challenge', function () {
    Socialite::shouldReceive('driver')
        ->once()
        ->with('google')
        ->andReturnSelf();

    Socialite::shouldReceive('user')
        ->once()
        ->andReturn($this->googleUser);

    $this->withSession([
        'state' => 'oauth-state',
    ])->get('/api/v1/auth/google/callback')
        ->assertStatus(302)
        ->assertRedirect(
            config('app.frontend_url') . '/auth/callback?error=invalid_request'
        )
        ->assertSessionMissing('state')
        ->assertSessionMissing('google_auth_code_challenge');

    $this->assertDatabaseCount('users', 0);
});

it('exchanges a valid authentication code for a Passport token', function () {
    $user = User::factory()->create([
        'google_id' => '123456789',
        'password' => null,
        'email_verified_at' => now(),
    ]);

    $code = $this->codeService->generate(
        $user->id,
        $this->codeChallenge
    );

    $response = $this->postJson('/api/v1/auth/google/exchange', [
        'code' => $code,
        'code_verifier' => $this->codeVerifier,
    ]);

    $response->assertStatus(200)
        ->assertJsonStructure([
            'user' => [
                'id',
                'name',
                'email',
                'is_google_account',
                'has_local_password',
            ],
            'token',
        ])
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.is_google_account', true)
        ->assertJsonPath('user.has_local_password', false);

    $this->withToken($response->json('token'))
        ->getJson('/api/v1/me')
        ->assertStatus(200);
});

it('rejects an exchange with missing credentials', function () {
    $this->postJson('/api/v1/auth/google/exchange', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['code', 'code_verifier']);
});

it('rejects an exchange with an invalid authentication code', function () {
    $this->postJson('/api/v1/auth/google/exchange', [
        'code' => Str::random(64),
        'code_verifier' => $this->codeVerifier,
    ])->assertStatus(401)
        ->assertJsonPath('message', 'Invalid or expired authentication code.');
});

it('rejects an exchange with an incorrect code verifier', function () {
    $user = User::factory()->create([
        'google_id' => '123456789',
    ]);

    $code = $this->codeService->generate(
        $user->id,
        $this->codeChallenge
    );

    $this->postJson('/api/v1/auth/google/exchange', [
        'code' => $code,
        'code_verifier' => Str::random(64),
    ])->assertStatus(401)
        ->assertJsonMissingPath('token');
});

it('rejects an exchange for a user with an unverified email', function () {
    $user = User::factory()->create([
        'google_id' => '123456789',
        'email_verified_at' => null,
    ]);

    $code = $this->codeService->generate(
        $user->id,
        $this->codeChallenge
    );

    $this->postJson('/api/v1/auth/google/exchange', [
        'code' => $code,
        'code_verifier' => $this->codeVerifier,
    ])->assertStatus(401)
        ->assertJsonMissingPath('token');
});

it('rejects an exchange for a deleted user', function () {
    $user = User::factory()->create([
        'google_id' => '123456789',
    ]);

    $code = $this->codeService->generate(
        $user->id,
        $this->codeChallenge
    );

    $user->delete();

    $this->postJson('/api/v1/auth/google/exchange', [
        'code' => $code,
        'code_verifier' => $this->codeVerifier,
    ])->assertStatus(401)
        ->assertJsonMissingPath('token');
});

it('rejects an exchange for a user without a linked Google account', function () {
    $user = User::factory()->create([
        'google_id' => null,
    ]);

    $code = $this->codeService->generate(
        $user->id,
        $this->codeChallenge
    );

    $this->postJson('/api/v1/auth/google/exchange', [
        'code' => $code,
        'code_verifier' => $this->codeVerifier,
    ])->assertStatus(401)
        ->assertJsonMissingPath('token');
});

it('redirects to the frontend with the corresponding Google authentication error', function (
    string $errorCode,
    int $statusCode
) {
    Socialite::shouldReceive('driver')
        ->once()
        ->with('google')
        ->andReturnSelf();

    Socialite::shouldReceive('user')
        ->once()
        ->andReturn($this->googleUser);

    $this->mock(GoogleAuthService::class)
        ->shouldReceive('authenticate')
        ->once()
        ->with($this->googleUser)
        ->andThrow(new GoogleAuthException(
            $errorCode,
            'Authentication error',
            $statusCode
        ));

    $response = $this->withSession([
        'state' => 'oauth-state',
        'google_auth_code_challenge' => $this->codeChallenge,
    ])->get('/api/v1/auth/google/callback');

    $response->assertStatus(302)
        ->assertRedirect(
            config('app.frontend_url') . '/auth/callback?error=' . $errorCode
        )
        ->assertSessionMissing('state')
        ->assertSessionMissing('google_auth_code_challenge')
        ->assertHeader('Referrer-Policy', 'no-referrer');

    expect($response->headers->get('Cache-Control'))
        ->toContain('no-store');
})->with([
    'unverified identity' => ['identity_not_verified', 403],
    'unsupported account' => ['unsupported_account', 403],
    'unverified local email' => ['email_not_verified', 403],
    'existing local account' => ['account_exists', 409],
]);

it('handles unexpected Google authentication errors without exposing internal details', function () {
    Socialite::shouldReceive('driver')
        ->once()
        ->with('google')
        ->andReturnSelf();

    Socialite::shouldReceive('user')
        ->once()
        ->andThrow(new RuntimeException('Internal authentication error'));

    $response = $this->withSession([
        'state' => 'oauth-state',
        'google_auth_code_challenge' => $this->codeChallenge,
    ])->get('/api/v1/auth/google/callback');

    $response->assertStatus(302)
        ->assertRedirect(
            config('app.frontend_url') . '/auth/callback?error=authentication_failed'
        )
        ->assertSessionMissing('state')
        ->assertSessionMissing('google_auth_code_challenge')
        ->assertHeader('Referrer-Policy', 'no-referrer');

    expect($response->headers->get('Cache-Control'))
        ->toContain('no-store');

    expect($response->headers->get('Location'))
        ->not->toContain('Internal authentication error');

    $this->assertDatabaseCount('users', 0);
});
