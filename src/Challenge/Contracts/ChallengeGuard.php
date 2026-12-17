<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

/**
 * Decides whether the current session may create challenges at all
 * (e.g. block impersonation tokens). Return a message to deny, null to allow.
 */
interface ChallengeGuard
{
    public function denyReason(Authenticatable $user, Request $request): ?string;
}
