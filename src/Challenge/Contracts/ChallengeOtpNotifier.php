<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Contracts;

use Bisual\LaravelShortcuts\Challenge\Models\UserChallenge;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Delivers the one-time code of an e-mail challenge. The code must never be persisted
 * (no database notification channel, no logs).
 */
interface ChallengeOtpNotifier
{
    public function send(Authenticatable $user, string $code, UserChallenge $challenge): void;
}
