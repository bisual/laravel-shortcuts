<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

/**
 * Verifies the captcha sent when a challenge is created (e.g. Cloudflare Turnstile).
 * Return true to skip the captcha for a given request (local env, desktop app…).
 */
interface ChallengeCaptchaVerifier
{
    public function verify(Authenticatable $user, ?string $captcha_token, Request $request): bool;
}
