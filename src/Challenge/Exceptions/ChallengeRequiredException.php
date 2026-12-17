<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Exceptions;

use Bisual\LaravelShortcuts\Challenge\Enums\ChallengeErrorCodeEnum;
use Bisual\LaravelShortcuts\Challenge\Enums\UserChallengeDurationOptionEnum;
use Bisual\LaravelShortcuts\Challenge\Enums\UserChallengeTypeEnum;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * HTTP 428 Precondition Required: the endpoint needs a passed challenge.
 * The client opens the challenge dialog and retries with the token header.
 */
final class ChallengeRequiredException extends HttpException
{
    public const STATUS = 428;

    /**
     * @param  list<UserChallengeTypeEnum>  $available_types
     */
    public function __construct(
        public readonly ChallengeErrorCodeEnum $error_code,
        public readonly array $available_types,
        ?string $message = null,
    ) {
        parent::__construct(self::STATUS, $message ?? __('shortcuts::challenge.errors.'.$error_code->value));
    }

    /**
     * @return array{error_code: string, message: string, available_types: list<string>, duration_options: list<array{value: string, ttl_minutes: int, max_uses: int|null}>}
     */
    public function payload(): array
    {
        return [
            'error_code' => $this->error_code->value,
            'message' => $this->getMessage(),
            'available_types' => array_map(static fn (UserChallengeTypeEnum $type): string => $type->value, $this->available_types),
            'duration_options' => UserChallengeDurationOptionEnum::describe(),
        ];
    }

    public function render(): JsonResponse
    {
        return response()->json($this->payload(), self::STATUS);
    }
}
