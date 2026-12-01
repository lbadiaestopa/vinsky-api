<?php

use App\Services\Auth\GoogleAuthCodeService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['cache.default' => 'array']);

    $this->service = new GoogleAuthCodeService();
    $this->userId = 1;
    $this->codeVerifier = Str::random(64);
    $this->codeChallenge = hash('sha256', $this->codeVerifier);
});

it('generates and stores an authentication code', function () {
    $code = $this->service->generate(
        $this->userId,
        $this->codeChallenge
    );

    expect($code)->toBeString()->toHaveLength(64);

    expect(Cache::get('google_auth_code:' . hash('sha256', $code)))
        ->toBe([
            'user_id' => $this->userId,
            'code_challenge' => $this->codeChallenge,
        ]);
});

it('generates unique authentication codes', function () {
    $firstCode = $this->service->generate(
        $this->userId,
        $this->codeChallenge
    );

    $secondCode = $this->service->generate(
        $this->userId,
        $this->codeChallenge
    );

    expect($firstCode)->not->toBe($secondCode);
});

it('consumes a valid authentication code', function () {
    $code = $this->service->generate(
        $this->userId,
        $this->codeChallenge
    );

    expect($this->service->consume($code, $this->codeVerifier))
        ->toBe($this->userId);

    expect(Cache::has('google_auth_code:' . hash('sha256', $code)))
        ->toBeFalse();
});

it('rejects an invalid authentication code', function () {
    expect($this->service->consume(Str::random(64), $this->codeVerifier))
        ->toBeNull();
});

it('rejects an invalid code verifier without consuming the code', function () {
    $code = $this->service->generate(
        $this->userId,
        $this->codeChallenge
    );

    expect($this->service->consume($code, Str::random(64)))
        ->toBeNull();

    expect($this->service->consume($code, $this->codeVerifier))
        ->toBe($this->userId);
});

it('prevents an authentication code from being reused', function () {
    $code = $this->service->generate(
        $this->userId,
        $this->codeChallenge
    );

    expect($this->service->consume($code, $this->codeVerifier))
        ->toBe($this->userId);

    expect($this->service->consume($code, $this->codeVerifier))
        ->toBeNull();
});

it('rejects an expired authentication code', function () {
    $code = $this->service->generate(
        $this->userId,
        $this->codeChallenge
    );

    $this->travel(61)->seconds();

    expect($this->service->consume($code, $this->codeVerifier))
        ->toBeNull();

    $this->travelBack();
});

it('rejects consumption while an authentication code is locked', function () {
    $code = $this->service->generate(
        $this->userId,
        $this->codeChallenge
    );

    $lock = Cache::lock(
        'google_auth_code:' . hash('sha256', $code) . ':lock',
        10
    );

    expect($lock->get())->toBeTrue();

    try {
        expect($this->service->consume($code, $this->codeVerifier))
            ->toBeNull();
    } finally {
        $lock->release();
    }

    expect($this->service->consume($code, $this->codeVerifier))
        ->toBe($this->userId);
});