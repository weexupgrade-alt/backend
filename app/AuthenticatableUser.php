<?php

namespace App;

use Illuminate\Auth\Authenticatable;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Foundation\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;

/**
 * App\AuthenticatableUser
 *
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AuthenticatableUser newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AuthenticatableUser newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AuthenticatableUser query()
 * @mixin \Eloquent
 */
class AuthenticatableUser extends AppModel implements
    AuthenticatableContract,
    AuthorizableContract,
    CanResetPasswordContract
{
    use Authenticatable, Authorizable, CanResetPassword;
}
