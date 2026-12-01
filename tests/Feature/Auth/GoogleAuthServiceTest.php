<?php

use App\Models\User;
use App\Services\Auth\GoogleAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Two\User as GoogleUser;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->service = new GoogleAuthService();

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

it('creates a new user from a Google account', function () {
    $user = $this->service->authenticate($this->googleUser);

    expect($user->name)->toBe('John')
        ->and($user->last_name)->toBe('Doe')
        ->and($user->email)->toBe('john@gmail.com')
        ->and($user->google_id)->toBe('123456789')
        ->and($user->password)->toBeNull()
        ->and($user->hasVerifiedEmail())->toBeTrue();

    $this->assertDatabaseHas('users', [
        'email' => 'john@gmail.com',
        'google_id' => '123456789',
    ]);
});

it('authenticates an existing Google user without creating a duplicate', function () {
    $existingUser = User::factory()->create([
        'email' => 'john@gmail.com',
        'google_id' => '123456789',
        'password' => null,
        'email_verified_at' => now(),
    ]);

    $user = $this->service->authenticate($this->googleUser);

    expect($user->id)->toBe($existingUser->id);

    $this->assertDatabaseCount('users', 1);
});

it('rejects a Google account when its email belongs to an existing local user', function () {
    User::factory()->create([
        'email' => 'john@gmail.com',
        'google_id' => null,
    ]);

    expect(fn() => $this->service->authenticate($this->googleUser))
        ->toThrow(ConflictHttpException::class);

    $this->assertDatabaseCount('users', 1);

    $this->assertDatabaseHas('users', [
        'email' => 'john@gmail.com',
        'google_id' => null,
    ]);
});

it('rejects a Google account with an unverified email', function () {
    $this->googleUser->setRaw([
        ...$this->googleUser->getRaw(),
        'email_verified' => false,
    ]);

    expect(fn() => $this->service->authenticate($this->googleUser))
        ->toThrow(AccessDeniedHttpException::class);

    $this->assertDatabaseCount('users', 0);
});

it('rejects a Google account without an identifier', function () {
    $this->googleUser->map(['id' => null]);

    expect(fn() => $this->service->authenticate($this->googleUser))
        ->toThrow(AccessDeniedHttpException::class);

    $this->assertDatabaseCount('users', 0);
});

it('rejects a Google account without an email address', function () {
    $this->googleUser->map(['email' => null]);

    expect(fn() => $this->service->authenticate($this->googleUser))
        ->toThrow(AccessDeniedHttpException::class);

    $this->assertDatabaseCount('users', 0);
});

it('rejects an existing Google user with an unverified local email', function () {
    User::factory()->create([
        'email' => 'john@gmail.com',
        'google_id' => '123456789',
        'password' => null,
        'email_verified_at' => null,
    ]);

    expect(fn() => $this->service->authenticate($this->googleUser))
        ->toThrow(AccessDeniedHttpException::class);
});

it('accepts a verified Google Workspace account', function () {
    $this->googleUser->setRaw([
        ...$this->googleUser->getRaw(),
        'email' => 'john@company.com',
        'hd' => 'company.com',
    ])->map([
        'email' => 'john@company.com',
    ]);

    $user = $this->service->authenticate($this->googleUser);

    expect($user->email)->toBe('john@company.com')
        ->and($user->hasVerifiedEmail())->toBeTrue();

    $this->assertDatabaseHas('users', [
        'email' => 'john@company.com',
        'google_id' => '123456789',
    ]);
});

it('rejects a Google account with an external email address', function () {
    $this->googleUser->setRaw([
        ...$this->googleUser->getRaw(),
        'email' => 'john@outlook.com',
    ])->map([
        'email' => 'john@outlook.com',
    ]);

    expect(fn() => $this->service->authenticate($this->googleUser))
        ->toThrow(
            AccessDeniedHttpException::class,
            'Only Gmail and Google Workspace accounts are supported.'
        );

    $this->assertDatabaseCount('users', 0);
});

it('rejects an unverified Google Workspace account', function () {
    $this->googleUser->setRaw([
        ...$this->googleUser->getRaw(),
        'email' => 'john@company.com',
        'hd' => 'company.com',
        'email_verified' => false,
    ])->map([
        'email' => 'john@company.com',
    ]);

    expect(fn() => $this->service->authenticate($this->googleUser))
        ->toThrow(
            AccessDeniedHttpException::class,
            'Google could not verify your identity.'
        );

    $this->assertDatabaseCount('users', 0);
});
