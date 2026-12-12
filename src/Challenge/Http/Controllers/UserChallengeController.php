<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Http\Controllers;

use Bisual\LaravelShortcuts\Challenge\ChallengeConfig;
use Bisual\LaravelShortcuts\Challenge\ChallengeManager;
use Bisual\LaravelShortcuts\Challenge\Enums\UserChallengeDurationOptionEnum;
use Bisual\LaravelShortcuts\Challenge\Enums\UserChallengeTypeEnum;
use Bisual\LaravelShortcuts\Challenge\Models\UserChallenge;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class UserChallengeController extends Controller
{
    public function __construct(private readonly ChallengeManager $manager) {}

    public function store(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $captcha_field = ChallengeConfig::captchaField();

        $data = $request->validate([
            'type' => ['required', Rule::enum(UserChallengeTypeEnum::class)],
            'duration_option' => ['required', Rule::enum(UserChallengeDurationOptionEnum::class)],
            $captcha_field => ['nullable', 'string', 'max:4096'],
        ]);

        $challenge = $this->manager->create(
            $user,
            UserChallengeTypeEnum::from($data['type']),
            UserChallengeDurationOptionEnum::from($data['duration_option']),
            $data[$captcha_field] ?? null,
            $request,
        );

        return response()->json([
            'id' => $challenge->id,
            'type' => $challenge->type->value,
            'duration_option' => $challenge->duration_option->value,
            'otp_expires_at' => $challenge->otp_expires_at?->toIso8601String(),
        ], 201);
    }

    public function verify(Request $request, int|string $user_challenge): JsonResponse
    {
        $user = $this->user($request);

        /** @var UserChallenge $challenge */
        $challenge = UserChallenge::query()
            ->whereKey($user_challenge)
            ->where('user_id', $user->getAuthIdentifier())
            ->firstOrFail();

        $field = $challenge->type === UserChallengeTypeEnum::PASSWORD ? 'password' : 'code';

        $data = $request->validate([
            $field => ['required', 'string', 'max:1024'],
        ]);

        return response()->json($this->manager->verify($user, $challenge, $data[$field]));
    }

    private function user(Request $request): Authenticatable
    {
        $user = $request->user();

        if (! $user instanceof Authenticatable) {
            throw new HttpException(401, 'Unauthenticated.');
        }

        return $user;
    }
}
