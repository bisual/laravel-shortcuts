<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Enums;

/**
 * How long a passed challenge keeps protected endpoints unlocked.
 */
enum UserChallengeDurationOptionEnum: string
{
    /** One single use within 2 minutes. */
    case ONCE_2M = 'once_2m';

    /** Unlimited uses for 5 minutes. */
    case FIVE_MINUTES = '5m';

    /** Unlimited uses for 10 minutes. */
    case TEN_MINUTES = '10m';

    /**
     * Max uses of the token (null = unlimited while it is not expired).
     */
    public function maxUses(): ?int
    {
        return match ($this) {
            self::ONCE_2M => 1,
            self::FIVE_MINUTES, self::TEN_MINUTES => null,
        };
    }

    public function ttlMinutes(): int
    {
        return match ($this) {
            self::ONCE_2M => 2,
            self::FIVE_MINUTES => 5,
            self::TEN_MINUTES => 10,
        };
    }

    /**
     * @return list<array{value: string, ttl_minutes: int, max_uses: int|null}>
     */
    public static function describe(): array
    {
        return array_map(
            static fn (self $option): array => [
                'value' => $option->value,
                'ttl_minutes' => $option->ttlMinutes(),
                'max_uses' => $option->maxUses(),
            ],
            self::cases(),
        );
    }
}
