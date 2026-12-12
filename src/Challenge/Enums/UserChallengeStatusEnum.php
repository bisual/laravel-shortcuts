<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Enums;

enum UserChallengeStatusEnum: string
{
    case PENDING = 'pending';
    case PASSED = 'passed';
    case FAILED = 'failed';
    case EXPIRED = 'expired';
}
