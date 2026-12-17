<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $email
 * @property string|null $password
 */
final class ChallengeUser extends BaseUser
{
    use Notifiable;

    protected $table = 'users';

    protected $guarded = [];

    protected $hidden = ['password'];
}
