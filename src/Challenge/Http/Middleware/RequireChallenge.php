<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Http\Middleware;

use Bisual\LaravelShortcuts\Challenge\ChallengeConfig;
use Bisual\LaravelShortcuts\Challenge\ChallengeManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware alias `challenge`: the request needs a passed challenge token.
 * Put it after `auth` (and after `can:` when the route authorizes with a middleware).
 */
final class RequireChallenge
{
    public function __construct(private readonly ChallengeManager $manager) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->manager->assertPassed($request->user(), $request->header(ChallengeConfig::header()));

        return $next($request);
    }
}
