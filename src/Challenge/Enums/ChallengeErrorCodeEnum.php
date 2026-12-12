<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Enums;

enum ChallengeErrorCodeEnum: string
{
    /** No challenge token was sent. */
    case REQUIRED = 'challenge_required';

    /** The token does not exist or belongs to another user. */
    case INVALID = 'challenge_invalid';

    /** The token existed but is expired or has no uses left. */
    case EXPIRED = 'challenge_expired';
}
