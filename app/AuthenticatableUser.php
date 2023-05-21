<?php

namespace App;

use App\Traits\CanResetPassword;
use Illuminate\Auth\Authenticatable;
use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Foundation\Auth\Access\Authorizable;

/**
 * App\AuthenticatableUser
 * @package App
 *
 * @property string $email
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Commodity[]|User $commodities
 * @method static \Illuminate\Notifications\RoutesNotifications|User notify($value)
 */
class AuthenticatableUser extends AppModel implements
    AuthenticatableContract,
    AuthorizableContract,
    CanResetPasswordContract
{
    use Authenticatable;
    use Authorizable;
    use CanResetPassword;
    use MustVerifyEmail;
}
