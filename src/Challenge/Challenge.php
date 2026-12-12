<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge;

use Bisual\LaravelShortcuts\Challenge\Http\Controllers\UserChallengeController;
use Illuminate\Support\Facades\Route;

final class Challenge
{
    public const THROTTLE_STORE = 'user-challenges';

    public const THROTTLE_VERIFY = 'user-challenges-verify';

    /**
     * Registers `POST {prefix}` and `POST {prefix}/{user_challenge}/verify`.
     * Call it inside your authenticated API route group so it inherits its prefix and middleware.
     */
    public static function routes(?string $prefix = null): void
    {
        $prefix ??= ChallengeConfig::routePrefix();

        Route::post($prefix, [UserChallengeController::class, 'store'])
            ->middleware('throttle:'.self::THROTTLE_STORE)
            ->name('user-challenges.store');

        Route::post($prefix.'/{user_challenge}/verify', [UserChallengeController::class, 'verify'])
            ->middleware('throttle:'.self::THROTTLE_VERIFY)
            ->name('user-challenges.verify');
    }
}
