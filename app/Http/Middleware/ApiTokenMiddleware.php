<?php

namespace App\Http\Middleware;

use Closure;
use App\Helper;
use App\Exceptions\LogicException;

class ApiTokenMiddleware
{
    public function handle($request, Closure $next)
    {
        $authHeader = $request->header('authorization');
        $token = null;

        if ($authHeader) {
            $tokens = explode(' ', $authHeader);
            if (isset($tokens[1])) {
                $token = $tokens[1];
            }
        }

        if (!$token) {
            throw new LogicException('Token 必须填写');
        }

        $user = \App\User::where('api_token', $token)->where('state', '!=', 'disabled')->first();

        if (!$user) {
            throw new LogicException('Token 无效');
        }

        $request->setUserResolver(function () use ($user) {
            return $user;
        });

        $ip = Helper::getIp();
        Helper::custom_logs('zipto_api', "[API Token]" . $token . ", " . $user->id . ", " . $request->fullUrl() . ", " . $ip);

        return $next($request);
    }
}
