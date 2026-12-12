<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge;

use Illuminate\Http\Request;

/**
 * Step 4 of a protected endpoint (authenticate → validate → authorize → challenge → process).
 * Call `$this->challenge($request)` after authorizing; it consumes one use of the token or throws a 428.
 */
trait RequiresChallenge
{
    protected function challenge(Request $request): void
    {
        app(ChallengeManager::class)->assertPassed($request->user(), $request->header(ChallengeConfig::header()));
    }
}
