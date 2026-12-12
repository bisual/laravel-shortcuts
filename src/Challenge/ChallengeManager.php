<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge;

use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeCaptchaVerifier;
use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeGuard;
use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeOtpNotifier;
use Bisual\LaravelShortcuts\Challenge\Enums\ChallengeErrorCodeEnum;
use Bisual\LaravelShortcuts\Challenge\Enums\UserChallengeDurationOptionEnum;
use Bisual\LaravelShortcuts\Challenge\Enums\UserChallengeStatusEnum;
use Bisual\LaravelShortcuts\Challenge\Enums\UserChallengeTypeEnum;
use Bisual\LaravelShortcuts\Challenge\Exceptions\ChallengeNotAllowedException;
use Bisual\LaravelShortcuts\Challenge\Exceptions\ChallengeRequiredException;
use Bisual\LaravelShortcuts\Challenge\Exceptions\ChallengeVerificationException;
use Bisual\LaravelShortcuts\Challenge\Models\UserChallenge;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates, verifies and consumes user challenges.
 */
class ChallengeManager
{
    public function __construct(
        private readonly ChallengeCaptchaVerifier $captcha_verifier,
        private readonly ChallengeOtpNotifier $otp_notifier,
        private readonly ChallengeGuard $guard,
    ) {}

    /**
     * Challenge types the user can complete: password only when the account has one.
     *
     * @return list<UserChallengeTypeEnum>
     */
    public function availableTypes(Authenticatable $user): array
    {
        // Accounts created by SSO / invitation may have no password (the contract says string, the column is nullable).
        return blank($user->getAuthPassword())
            ? [UserChallengeTypeEnum::EMAIL]
            : [UserChallengeTypeEnum::PASSWORD, UserChallengeTypeEnum::EMAIL];
    }

    /**
     * @throws ChallengeNotAllowedException|ValidationException
     */
    public function create(
        Authenticatable $user,
        UserChallengeTypeEnum $type,
        UserChallengeDurationOptionEnum $duration_option,
        ?string $captcha_token,
        Request $request,
    ): UserChallenge {
        $deny_reason = $this->guard->denyReason($user, $request);

        if ($deny_reason !== null) {
            throw new ChallengeNotAllowedException($deny_reason);
        }

        if (! in_array($type, $this->availableTypes($user), true)) {
            throw ValidationException::withMessages([
                'type' => __('shortcuts::challenge.errors.type_not_available'),
            ]);
        }

        if (! $this->captcha_verifier->verify($user, $captcha_token, $request)) {
            throw ValidationException::withMessages([
                ChallengeConfig::captchaField() => __('shortcuts::challenge.errors.captcha'),
            ]);
        }

        $code = null;

        $challenge = new UserChallenge([
            'user_id' => $user->getAuthIdentifier(),
            'type' => $type,
            'duration_option' => $duration_option,
            'status' => UserChallengeStatusEnum::PENDING,
            'otp_expires_at' => now()->addMinutes(ChallengeConfig::pendingTtlMinutes()),
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);

        if ($type === UserChallengeTypeEnum::EMAIL) {
            $code = $this->generateCode();
            $challenge->otp_code_hash = Hash::make($code);
        }

        $challenge->save();

        if ($code !== null) {
            $this->otp_notifier->send($user, $code, $challenge);
        }

        return $challenge;
    }

    /**
     * Checks the password / e-mail code and issues the token (returned in clear only here).
     *
     * @return array{token: string, token_expires_at: string, uses_left: int|null}
     *
     * @throws ChallengeVerificationException
     */
    public function verify(Authenticatable $user, UserChallenge $challenge, string $secret): array
    {
        $field = $challenge->type === UserChallengeTypeEnum::PASSWORD ? 'password' : 'code';

        if ($challenge->status !== UserChallengeStatusEnum::PENDING) {
            throw ChallengeVerificationException::notPending(__('shortcuts::challenge.errors.not_pending'), $challenge->status->value);
        }

        if ($challenge->otp_expires_at !== null && $challenge->otp_expires_at->isPast()) {
            $challenge->update(['status' => UserChallengeStatusEnum::EXPIRED]);

            throw ChallengeVerificationException::expired(__('shortcuts::challenge.errors.pending_expired'));
        }

        $is_valid = match ($challenge->type) {
            UserChallengeTypeEnum::PASSWORD => $this->checkPassword($user, $secret),
            UserChallengeTypeEnum::EMAIL => $challenge->otp_code_hash !== null && Hash::check($secret, $challenge->otp_code_hash),
        };

        if (! $is_valid) {
            $attempts = $challenge->attempts + 1;
            $failed = $attempts >= ChallengeConfig::maxAttempts();

            $challenge->update([
                'attempts' => $attempts,
                'status' => $failed ? UserChallengeStatusEnum::FAILED : UserChallengeStatusEnum::PENDING,
            ]);

            if ($failed) {
                throw ChallengeVerificationException::failed($field, __('shortcuts::challenge.errors.too_many_attempts'));
            }

            $attempts_left = ChallengeConfig::maxAttempts() - $attempts;

            throw ChallengeVerificationException::wrongAnswer(
                $field,
                __('shortcuts::challenge.errors.wrong_'.$field, ['attempts_left' => $attempts_left]),
                $attempts_left,
            );
        }

        $token = Str::random(64);
        $expires_at = now()->addMinutes($challenge->duration_option->ttlMinutes());
        $max_uses = $challenge->duration_option->maxUses();

        $challenge->update([
            'status' => UserChallengeStatusEnum::PASSED,
            'attempts' => $challenge->attempts + 1,
            'otp_code_hash' => null,
            'token_hash' => self::hashToken($token),
            'token_expires_at' => $expires_at,
            'max_uses' => $max_uses,
            'uses' => 0,
            'passed_at' => now(),
        ]);

        return [
            'token' => $token,
            'token_expires_at' => $expires_at->toIso8601String(),
            'uses_left' => $max_uses,
        ];
    }

    /**
     * Consumes one use of the token atomically or throws the 428 that makes the client open the dialog.
     *
     * @throws ChallengeRequiredException
     */
    public function assertPassed(?Authenticatable $user, ?string $token): void
    {
        if ($user === null) {
            throw new ChallengeRequiredException(ChallengeErrorCodeEnum::REQUIRED, [UserChallengeTypeEnum::EMAIL]);
        }

        if ($token === null || $token === '') {
            throw new ChallengeRequiredException(ChallengeErrorCodeEnum::REQUIRED, $this->availableTypes($user));
        }

        $token_hash = self::hashToken($token);

        $consumed = UserChallenge::query()
            ->where('token_hash', $token_hash)
            ->where('user_id', $user->getAuthIdentifier())
            ->where('status', UserChallengeStatusEnum::PASSED->value)
            ->where('token_expires_at', '>', now())
            ->where(function (Builder $query): void {
                $query->whereNull('max_uses')
                    ->orWhereColumn('uses', '<', 'max_uses');
            })
            ->update(['uses' => DB::raw('uses + 1'), 'updated_at' => now()]);

        if ($consumed > 0) {
            return;
        }

        $exists = UserChallenge::query()
            ->where('token_hash', $token_hash)
            ->where('user_id', $user->getAuthIdentifier())
            ->exists();

        throw new ChallengeRequiredException(
            $exists ? ChallengeErrorCodeEnum::EXPIRED : ChallengeErrorCodeEnum::INVALID,
            $this->availableTypes($user),
        );
    }

    /**
     * Deletes the challenges of a user (e.g. when revoking access).
     */
    public function forgetUser(Authenticatable $user): int
    {
        return UserChallenge::query()->where('user_id', $user->getAuthIdentifier())->delete();
    }

    public function prune(?int $days = null): int
    {
        $before = Carbon::now()->subDays($days ?? ChallengeConfig::pruneAfterDays());

        return UserChallenge::query()->where('created_at', '<', $before)->delete();
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private function checkPassword(Authenticatable $user, string $password): bool
    {
        $hash = $user->getAuthPassword();

        return ! blank($hash) && Hash::check($password, $hash);
    }

    private function generateCode(): string
    {
        $length = ChallengeConfig::otpLength();

        return str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
    }
}
