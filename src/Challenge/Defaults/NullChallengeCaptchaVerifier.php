<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Defaults;

use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeCaptchaVerifier;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

final class NullChallengeCaptchaVerifier implements ChallengeCaptchaVerifier
{
    public function verify(Authenticatable $user, ?string $captcha_token, Request $request): bool
    {
        return true;
    }
}
