<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Exceptions;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Error answering a challenge (verify endpoint). The status tells the client what to do:
 * - 422 wrong password / code, attempts left → ask again (`attempts_left`).
 * - 422 with `status: failed` → max attempts reached, restart the challenge.
 * - 409 challenge not pending anymore → restart.
 * - 410 pending challenge (e-mail code) expired → restart.
 */
final class ChallengeVerificationException extends HttpException
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        int $status,
        public readonly string $error_code,
        string $message,
        public readonly ?string $field = null,
        public readonly array $extra = [],
    ) {
        parent::__construct($status, $message);
    }

    public static function wrongAnswer(string $field, string $message, int $attempts_left): self
    {
        return new self(422, 'challenge_wrong_answer', $message, $field, ['attempts_left' => $attempts_left]);
    }

    public static function failed(string $field, string $message): self
    {
        return new self(422, 'challenge_failed', $message, $field, ['status' => 'failed', 'attempts_left' => 0]);
    }

    public static function notPending(string $message, string $status): self
    {
        return new self(409, 'challenge_not_pending', $message, null, ['status' => $status]);
    }

    public static function expired(string $message): self
    {
        return new self(410, 'challenge_expired', $message, null, ['status' => 'expired']);
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $payload = [
            'error_code' => $this->error_code,
            'message' => $this->getMessage(),
            ...$this->extra,
        ];

        if ($this->field !== null) {
            $payload['errors'] = [$this->field => [$this->getMessage()]];
        }

        return $payload;
    }

    public function render(): JsonResponse
    {
        return response()->json($this->payload(), $this->getStatusCode());
    }
}
