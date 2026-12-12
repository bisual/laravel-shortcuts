<?php

declare(strict_types=1);

use Bisual\LaravelShortcuts\Challenge\ChallengeManager;
use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeCaptchaVerifier;
use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeGuard;
use Bisual\LaravelShortcuts\Challenge\Enums\UserChallengeStatusEnum;
use Bisual\LaravelShortcuts\Challenge\Models\UserChallenge;
use Bisual\LaravelShortcuts\Challenge\Notifications\UserChallengeOtpNotification;
use Bisual\LaravelShortcuts\Tests\Fixtures\ChallengeEnvironment;
use Bisual\LaravelShortcuts\Tests\Fixtures\ChallengeUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    ChallengeEnvironment::setUp();
});

/**
 * Creates a password challenge and verifies it; returns the token.
 */
function passChallenge(ChallengeUser $user, string $duration = '5m'): string
{
    $id = test()->actingAs($user)
        ->postJson('/api/user-challenges', ['type' => 'password', 'duration_option' => $duration])
        ->assertCreated()
        ->json('id');

    return test()->actingAs($user)
        ->postJson("/api/user-challenges/{$id}/verify", ['password' => 'secret-password'])
        ->assertOk()
        ->json('token');
}

it('answers 428 with the challenge payload when no token is sent', function (string $uri): void {
    $user = ChallengeEnvironment::makeUser();

    $this->actingAs($user)->getJson($uri)
        ->assertStatus(428)
        ->assertJsonPath('error_code', 'challenge_required')
        ->assertJsonPath('available_types', ['password', 'email'])
        ->assertJsonPath('duration_options.0.value', 'once_2m')
        ->assertJsonPath('duration_options.0.max_uses', 1)
        ->assertJsonPath('duration_options.2.ttl_minutes', 10);
})->with(['/api/protected-middleware', '/api/protected-trait']);

it('only offers email to users without password', function (): void {
    $user = ChallengeEnvironment::makeUser(password: null);

    $this->actingAs($user)->getJson('/api/protected-middleware')
        ->assertStatus(428)
        ->assertJsonPath('available_types', ['email']);

    $this->actingAs($user)
        ->postJson('/api/user-challenges', ['type' => 'password', 'duration_option' => '5m'])
        ->assertStatus(422);
});

it('passes a password challenge and unlocks protected endpoints with the token header', function (): void {
    $user = ChallengeEnvironment::makeUser();
    $token = passChallenge($user);

    $this->actingAs($user)->getJson('/api/protected-middleware', ['X-Challenge-Token' => $token])->assertOk();
    $this->actingAs($user)->getJson('/api/protected-trait', ['X-Challenge-Token' => $token])->assertOk();

    $challenge = UserChallenge::query()->sole();
    expect($challenge->status)->toBe(UserChallengeStatusEnum::PASSED)
        ->and($challenge->uses)->toBe(2)
        ->and($challenge->token_hash)->toBe(hash('sha256', $token))
        ->and($challenge->toArray())->not->toHaveKeys(['token_hash', 'otp_code_hash']);
});

it('stores only the hash of the token', function (): void {
    $user = ChallengeEnvironment::makeUser();
    $token = passChallenge($user);

    $raw = (array) DB::table('user_challenges')->first();

    expect(json_encode($raw))->not->toContain($token);
});

it('allows a single use with once_2m', function (): void {
    $user = ChallengeEnvironment::makeUser();
    $token = passChallenge($user, 'once_2m');

    $this->actingAs($user)->getJson('/api/protected-middleware', ['X-Challenge-Token' => $token])->assertOk();
    $this->actingAs($user)->getJson('/api/protected-middleware', ['X-Challenge-Token' => $token])
        ->assertStatus(428)
        ->assertJsonPath('error_code', 'challenge_expired');
});

it('expires the token after the chosen duration', function (): void {
    $user = ChallengeEnvironment::makeUser();
    $token = passChallenge($user, '5m');

    $this->travel(6)->minutes();

    $this->actingAs($user)->getJson('/api/protected-middleware', ['X-Challenge-Token' => $token])
        ->assertStatus(428)
        ->assertJsonPath('error_code', 'challenge_expired');
});

it('rejects unknown tokens and tokens of another user', function (): void {
    $owner = ChallengeEnvironment::makeUser();
    $other = ChallengeEnvironment::makeUser();
    $token = passChallenge($owner);

    $this->actingAs($other)->getJson('/api/protected-middleware', ['X-Challenge-Token' => $token])
        ->assertStatus(428)
        ->assertJsonPath('error_code', 'challenge_invalid');

    $this->actingAs($owner)->getJson('/api/protected-middleware', ['X-Challenge-Token' => 'nope'])
        ->assertStatus(428)
        ->assertJsonPath('error_code', 'challenge_invalid');
});

it('answers 422 with attempts left on a wrong password and fails after max attempts', function (): void {
    $user = ChallengeEnvironment::makeUser();

    $id = $this->actingAs($user)
        ->postJson('/api/user-challenges', ['type' => 'password', 'duration_option' => '5m'])
        ->json('id');

    foreach ([4, 3, 2, 1] as $left) {
        $this->actingAs($user)->postJson("/api/user-challenges/{$id}/verify", ['password' => 'wrong'])
            ->assertStatus(422)
            ->assertJsonPath('attempts_left', $left)
            ->assertJsonValidationErrors('password');
    }

    $this->actingAs($user)->postJson("/api/user-challenges/{$id}/verify", ['password' => 'wrong'])
        ->assertStatus(422)
        ->assertJsonPath('status', 'failed');

    $this->travel(61)->seconds();

    $this->actingAs($user)->postJson("/api/user-challenges/{$id}/verify", ['password' => 'secret-password'])
        ->assertStatus(409);
});

it('sends a mail-only code for email challenges and verifies it', function (): void {
    Notification::fake();
    $user = ChallengeEnvironment::makeUser();

    $id = $this->actingAs($user)
        ->postJson('/api/user-challenges', ['type' => 'email', 'duration_option' => '10m'])
        ->assertCreated()
        ->assertJsonStructure(['id', 'type', 'duration_option', 'otp_expires_at'])
        ->json('id');

    $code = null;
    Notification::assertSentTo($user, UserChallengeOtpNotification::class, function (UserChallengeOtpNotification $notification, array $channels) use (&$code, $user): bool {
        $code = collect($notification->toMail($user)->introLines)->first(fn (string $line): bool => preg_match('/^\*\*\d{6}\*\*$/', $line) === 1);

        return $channels === ['mail'];
    });

    $code = trim((string) $code, '*');

    expect(UserChallenge::query()->sole()->otp_code_hash)->not->toBe($code);

    $this->actingAs($user)->postJson("/api/user-challenges/{$id}/verify", ['code' => $code])
        ->assertOk()
        ->assertJsonPath('uses_left', null);
});

it('answers 410 when the email code has expired', function (): void {
    Notification::fake();
    $user = ChallengeEnvironment::makeUser();

    $id = $this->actingAs($user)
        ->postJson('/api/user-challenges', ['type' => 'email', 'duration_option' => '5m'])
        ->json('id');

    $this->travel(11)->minutes();

    $this->actingAs($user)->postJson("/api/user-challenges/{$id}/verify", ['code' => '123456'])
        ->assertStatus(410);
});

it('answers 404 when verifying a challenge of another user', function (): void {
    $owner = ChallengeEnvironment::makeUser();
    $other = ChallengeEnvironment::makeUser();

    $id = $this->actingAs($owner)
        ->postJson('/api/user-challenges', ['type' => 'password', 'duration_option' => '5m'])
        ->json('id');

    $this->actingAs($other)->postJson("/api/user-challenges/{$id}/verify", ['password' => 'secret-password'])
        ->assertNotFound();
});

it('throttles challenge creation to one per minute', function (): void {
    $user = ChallengeEnvironment::makeUser();

    $this->actingAs($user)->postJson('/api/user-challenges', ['type' => 'password', 'duration_option' => '5m'])->assertCreated();
    $this->actingAs($user)->postJson('/api/user-challenges', ['type' => 'password', 'duration_option' => '5m'])->assertStatus(429);
});

it('answers 409 when the app guard denies the session', function (): void {
    app()->bind(ChallengeGuard::class, fn () => new class implements ChallengeGuard
    {
        public function denyReason(Authenticatable $user, Request $request): ?string
        {
            return 'Impersonating';
        }
    });

    $user = ChallengeEnvironment::makeUser();

    $this->actingAs($user)->postJson('/api/user-challenges', ['type' => 'password', 'duration_option' => '5m'])
        ->assertStatus(409)
        ->assertJsonPath('message', 'Impersonating');
});

it('validates the captcha with the app verifier, which receives the request', function (): void {
    app()->bind(ChallengeCaptchaVerifier::class, fn () => new class implements ChallengeCaptchaVerifier
    {
        public function verify(Authenticatable $user, ?string $captcha_token, Request $request): bool
        {
            return $request->header('X-Client') === 'electron' || $captcha_token === 'good';
        }
    });

    $user = ChallengeEnvironment::makeUser();

    $this->actingAs($user)->postJson('/api/user-challenges', ['type' => 'password', 'duration_option' => '5m', 'captcha_token' => 'bad'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('captcha_token');

    $this->travel(61)->seconds();

    $this->actingAs($user)->postJson('/api/user-challenges', ['type' => 'password', 'duration_option' => '5m'], ['X-Client' => 'electron'])
        ->assertCreated();
});

it('prunes old challenges', function (): void {
    $user = ChallengeEnvironment::makeUser();
    passChallenge($user);

    $this->travel(31)->days();

    $this->artisan('shortcuts:prune-user-challenges')->assertSuccessful();

    expect(UserChallenge::query()->count())->toBe(0);
});

it('forgets every challenge of a user', function (): void {
    $user = ChallengeEnvironment::makeUser();
    passChallenge($user);

    expect(app(ChallengeManager::class)->forgetUser($user))->toBe(1);
});
