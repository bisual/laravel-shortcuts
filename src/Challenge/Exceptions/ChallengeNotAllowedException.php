<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Exceptions;

use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeGuard;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * HTTP 409: the {@see ChallengeGuard} denied creating a challenge
 * (e.g. impersonation session).
 */
final class ChallengeNotAllowedException extends HttpException
{
    public const STATUS = 409;

    public function __construct(string $message)
    {
        parent::__construct(self::STATUS, $message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'error_code' => 'challenge_not_allowed',
            'message' => $this->getMessage(),
        ], self::STATUS);
    }
}
