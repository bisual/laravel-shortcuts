<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Enums;

enum UserChallengeTypeEnum: string
{
    case PASSWORD = 'password';
    case EMAIL = 'email';
}
