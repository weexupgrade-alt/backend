<?php

namespace App\Http\Middleware;

use App\Exceptions\LogicException;
use Closure;

class ApiTokenMiddleware
{
    public function handle($request, Closure $next)
    {
        $auth_header = $request->header('authorization');
        $token = null;

        if ($auth_header) {
            $tokens = explode(' ', $auth_header);
            if (isset($tokens[1])) {
                $token = $tokens[1];
            }
        }

        $user = \App\User::where('api_token', $token)->where('state', '!=', 'disabled')->first();

        if (!$user) {
            throw new LogicException('Token 无效');
        }

        return $next($request);
    }
}
