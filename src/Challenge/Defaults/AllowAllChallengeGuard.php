<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Defaults;

use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

final class AllowAllChallengeGuard implements ChallengeGuard
{
    public function denyReason(Authenticatable $user, Request $request): ?string
    {
        return null;
    }
}
