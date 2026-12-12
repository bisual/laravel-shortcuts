<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge;

use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeCaptchaVerifier;
use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeGuard;
use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeOtpNotifier;
use Bisual\LaravelShortcuts\Challenge\Defaults\AllowAllChallengeGuard;
use Bisual\LaravelShortcuts\Challenge\Defaults\MailChallengeOtpNotifier;
use Bisual\LaravelShortcuts\Challenge\Defaults\NullChallengeCaptchaVerifier;
use Illuminate\Database\Eloquent\Model;

/**
 * Typed access to `config('shortcuts.challenge.*')` with the package defaults.
 */
final class ChallengeConfig
{
    /**
     * @return class-string<Model>
     */
    public static function userModel(): string
    {
        /** @var class-string<Model> $model */
        $model = config('shortcuts.challenge.user_model') ?? config('auth.providers.users.model');

        return $model;
    }

    public static function table(): string
    {
        return (string) config('shortcuts.challenge.table', 'user_challenges');
    }

    public static function header(): string
    {
        return (string) config('shortcuts.challenge.header', 'X-Challenge-Token');
    }

    public static function captchaField(): string
    {
        return (string) config('shortcuts.challenge.captcha_field', 'captcha_token');
    }

    public static function otpLength(): int
    {
        return (int) config('shortcuts.challenge.otp_length', 6);
    }

    public static function pendingTtlMinutes(): int
    {
        return (int) config('shortcuts.challenge.pending_ttl_minutes', 10);
    }

    public static function maxAttempts(): int
    {
        return (int) config('shortcuts.challenge.max_attempts', 5);
    }

    public static function storePerMinute(): int
    {
        return (int) config('shortcuts.challenge.throttle.store_per_minute', 1);
    }

    public static function verifyPerMinute(): int
    {
        return (int) config('shortcuts.challenge.throttle.verify_per_minute', 5);
    }

    public static function pruneAfterDays(): int
    {
        return (int) config('shortcuts.challenge.prune_after_days', 30);
    }

    public static function routePrefix(): string
    {
        return (string) config('shortcuts.challenge.route_prefix', 'user-challenges');
    }

    /**
     * @return class-string<ChallengeCaptchaVerifier>
     */
    public static function captchaVerifier(): string
    {
        /** @var class-string<ChallengeCaptchaVerifier> */
        return config('shortcuts.challenge.captcha_verifier') ?? NullChallengeCaptchaVerifier::class;
    }

    /**
     * @return class-string<ChallengeOtpNotifier>
     */
    public static function otpNotifier(): string
    {
        /** @var class-string<ChallengeOtpNotifier> */
        return config('shortcuts.challenge.otp_notifier') ?? MailChallengeOtpNotifier::class;
    }

    /**
     * @return class-string<ChallengeGuard>
     */
    public static function guard(): string
    {
        /** @var class-string<ChallengeGuard> */
        return config('shortcuts.challenge.guard') ?? AllowAllChallengeGuard::class;
    }
}
