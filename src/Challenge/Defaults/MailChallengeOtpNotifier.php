<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Defaults;

use Bisual\LaravelShortcuts\Challenge\ChallengeConfig;
use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeOtpNotifier;
use Bisual\LaravelShortcuts\Challenge\Models\UserChallenge;
use Bisual\LaravelShortcuts\Challenge\Notifications\UserChallengeOtpNotification;
use Illuminate\Contracts\Auth\Authenticatable;
use LogicException;

/**
 * Sends the code with a mail-only notification. The user model must use Notifiable.
 */
final class MailChallengeOtpNotifier implements ChallengeOtpNotifier
{
    public function send(Authenticatable $user, string $code, UserChallenge $challenge): void
    {
        if (! method_exists($user, 'notify')) {
            throw new LogicException('The user model must use the Notifiable trait to receive challenge codes.');
        }

        $user->notify(new UserChallengeOtpNotification($code, ChallengeConfig::pendingTtlMinutes()));
    }
}
