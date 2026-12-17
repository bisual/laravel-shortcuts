<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Tests\Fixtures;

use Bisual\LaravelShortcuts\Challenge\Challenge;
use Bisual\LaravelShortcuts\Challenge\RequiresChallenge;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

final class ChallengeEnvironment
{
    public static function setUp(): void
    {
        config()->set('auth.providers.users.model', ChallengeUser::class);

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('email');
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        $migration = include __DIR__.'/../../database/migrations/create_user_challenges_table.php.stub';
        $migration->up();

        Route::middleware('auth')->prefix('api')->group(function (): void {
            Challenge::routes();

            Route::get('protected-middleware', fn () => response()->json(['ok' => true]))->middleware('challenge');
            Route::get('protected-trait', [ChallengeProtectedController::class, 'show']);
        });
    }

    public static function makeUser(?string $password = 'secret-password'): ChallengeUser
    {
        return ChallengeUser::query()->create([
            'email' => 'user'.random_int(1, 1_000_000).'@example.com',
            'password' => $password === null ? null : Hash::make($password),
        ]);
    }
}

final class ChallengeProtectedController extends Controller
{
    use RequiresChallenge;

    public function show(Request $request): JsonResponse
    {
        $this->challenge($request);

        return response()->json(['ok' => true]);
    }
}
