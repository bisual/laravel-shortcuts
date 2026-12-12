<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts;

use Bisual\LaravelShortcuts\Challenge\Challenge;
use Bisual\LaravelShortcuts\Challenge\ChallengeConfig;
use Bisual\LaravelShortcuts\Challenge\ChallengeManager;
use Bisual\LaravelShortcuts\Challenge\Commands\PruneUserChallengesCommand;
use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeCaptchaVerifier;
use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeGuard;
use Bisual\LaravelShortcuts\Challenge\Contracts\ChallengeOtpNotifier;
use Bisual\LaravelShortcuts\Challenge\Http\Middleware\RequireChallenge;
use Bisual\LaravelShortcuts\Commands\BisualResourceMakeCommand;
use Bisual\LaravelShortcuts\Commands\DtoMakeCommand;
use Bisual\LaravelShortcuts\Commands\McpCrudResourceMakeCommand;
use Bisual\LaravelShortcuts\Commands\McpToolMakeCommand;
use Bisual\LaravelShortcuts\Commands\RepositoryMakeCommand;
use Bisual\LaravelShortcuts\Commands\RequestDtoMakeCommand;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class LaravelShortcutsServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laravel-shortcuts')
            ->hasConfigFile('shortcuts')
            ->hasTranslations()
            ->hasMigration('create_user_challenges_table')
            ->hasCommands(
                RepositoryMakeCommand::class,
                DtoMakeCommand::class,
                RequestDtoMakeCommand::class,
                BisualResourceMakeCommand::class,
                McpCrudResourceMakeCommand::class,
                McpToolMakeCommand::class,
                PruneUserChallengesCommand::class,
            );
    }

    public function packageRegistered(): void
    {
        // Apps override these by setting shortcuts.challenge.* or binding the contract themselves.
        $this->app->bind(ChallengeCaptchaVerifier::class, fn ($app) => $app->make(ChallengeConfig::captchaVerifier()));
        $this->app->bind(ChallengeOtpNotifier::class, fn ($app) => $app->make(ChallengeConfig::otpNotifier()));
        $this->app->bind(ChallengeGuard::class, fn ($app) => $app->make(ChallengeConfig::guard()));
        $this->app->bind(ChallengeManager::class);
    }

    public function packageBooted(): void
    {
        /** @var Router $router */
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('challenge', RequireChallenge::class);

        RateLimiter::for(Challenge::THROTTLE_STORE, function (Request $request): Limit {
            return Limit::perMinute(ChallengeConfig::storePerMinute())
                ->by('user-challenges:'.($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for(Challenge::THROTTLE_VERIFY, function (Request $request): Limit {
            return Limit::perMinute(ChallengeConfig::verifyPerMinute())
                ->by('user-challenges-verify:'.($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });
    }
}
