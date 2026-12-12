<?php

declare(strict_types=1);

use Bisual\LaravelShortcuts\DTOs\ShortcutsConfigDTO;

return [
    ...(new ShortcutsConfigDTO(
        is_logging_enabled: env('SHOULD_LOG_LARAVEL_SHORTCUTS', false) !== false,
    ))->toArray(),

    /*
    |--------------------------------------------------------------------------
    | Challenge (step-up verification for sensitive endpoints)
    |--------------------------------------------------------------------------
    |
    | Flow of a protected endpoint: authenticate → validate → authorize → challenge → process.
    | Register the routes with `Bisual\LaravelShortcuts\Challenge\Challenge::routes()` inside your
    | authenticated route group and publish the migration (`--tag=shortcuts-migrations`).
    |
    */
    'challenge' => [
        // Authenticatable model that owns the challenges (null = auth.providers.users.model).
        'user_model' => null,

        'table' => 'user_challenges',

        // Header that carries the token of a passed challenge.
        'header' => 'X-Challenge-Token',

        // Request field with the captcha token sent when creating a challenge.
        'captcha_field' => 'captcha_token',

        // Route prefix used by Challenge::routes().
        'route_prefix' => 'user-challenges',

        'otp_length' => 6,

        // Minutes a pending challenge (e-mail code or password prompt) stays verifiable.
        'pending_ttl_minutes' => 10,

        // Wrong answers before a pending challenge is marked as failed.
        'max_attempts' => 5,

        'throttle' => [
            // Challenges a user can create per minute (also limits e-mail resends).
            'store_per_minute' => 1,
            // Verification requests per user and minute.
            'verify_per_minute' => 5,
        ],

        'prune_after_days' => 30,

        // Implementations of the app-specific contracts (null = package default).
        'captcha_verifier' => null, // Contracts\ChallengeCaptchaVerifier — default: no captcha
        'otp_notifier' => null,     // Contracts\ChallengeOtpNotifier — default: mail notification
        'guard' => null,            // Contracts\ChallengeGuard — default: allow every user
    ],
];
