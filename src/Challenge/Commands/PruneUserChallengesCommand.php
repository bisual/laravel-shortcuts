<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Commands;

use Bisual\LaravelShortcuts\Challenge\ChallengeManager;
use Illuminate\Console\Command;

final class PruneUserChallengesCommand extends Command
{
    protected $signature = 'shortcuts:prune-user-challenges {--days= : Delete challenges older than this many days (default: shortcuts.challenge.prune_after_days)}';

    protected $description = 'Delete old user challenges';

    public function handle(ChallengeManager $manager): int
    {
        $days = $this->option('days');
        $deleted = $manager->prune($days === null ? null : (int) $days);

        $this->info("Deleted {$deleted} user challenges.");

        return self::SUCCESS;
    }
}
