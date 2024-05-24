<?php

namespace App\Resolvers;

use App\UserEmployee;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;

class UserResolver implements \OwenIt\Auditing\Contracts\UserResolver
{
    /**
     * {@inheritdoc}
     */
    public static function resolve()
    {
        $guards = Config::get('audit.user.guards', [
            'web',
            'api',
        ]);

        foreach ($guards as $guard) {
            if (Auth::guard($guard)->check()) {
                if ('web' == $guard && $emplyeeToken = UserEmployee::getUserEmployeeToken()) {
                    return Auth::guard('user_employee')->setToken($emplyeeToken)->user();
                }
                return Auth::guard($guard)->user();
            }
        }
    }
}
