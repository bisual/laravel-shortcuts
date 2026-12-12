<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Challenge\Models;

use Bisual\LaravelShortcuts\Challenge\ChallengeConfig;
use Bisual\LaravelShortcuts\Challenge\Enums\UserChallengeDurationOptionEnum;
use Bisual\LaravelShortcuts\Challenge\Enums\UserChallengeStatusEnum;
use Bisual\LaravelShortcuts\Challenge\Enums\UserChallengeTypeEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A step-up verification (password or e-mail code) that, once passed, yields a short-lived token
 * sent back in the challenge header to unlock protected endpoints.
 *
 * @property int $id
 * @property int|string $user_id
 * @property UserChallengeTypeEnum $type
 * @property UserChallengeDurationOptionEnum $duration_option
 * @property UserChallengeStatusEnum $status
 * @property string|null $otp_code_hash
 * @property Carbon|null $otp_expires_at
 * @property int $attempts
 * @property string|null $token_hash
 * @property Carbon|null $token_expires_at
 * @property int|null $max_uses
 * @property int $uses
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon|null $passed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UserChallenge extends Model
{
    protected $fillable = [
        'user_id',
        'type',
        'duration_option',
        'status',
        'otp_code_hash',
        'otp_expires_at',
        'attempts',
        'token_hash',
        'token_expires_at',
        'max_uses',
        'uses',
        'ip',
        'user_agent',
        'passed_at',
    ];

    protected $hidden = [
        'otp_code_hash',
        'token_hash',
    ];

    protected $attributes = [
        'attempts' => 0,
        'uses' => 0,
    ];

    public function getTable(): string
    {
        return ChallengeConfig::table();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => UserChallengeTypeEnum::class,
            'duration_option' => UserChallengeDurationOptionEnum::class,
            'status' => UserChallengeStatusEnum::class,
            'otp_expires_at' => 'datetime',
            'token_expires_at' => 'datetime',
            'passed_at' => 'datetime',
            'attempts' => 'integer',
            'uses' => 'integer',
            'max_uses' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Model, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(ChallengeConfig::userModel(), 'user_id');
    }
}
