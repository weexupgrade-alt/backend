<?php

namespace App\Http\Middleware;

use Closure;
use App\Helper;
use Illuminate\Http\Response;
use RuntimeException;

class ThrottleMiddleware extends \Illuminate\Routing\Middleware\ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        if ($user = $request->user()) {
            Helper::custom_logs('zipto_api', "[API Token] User " . $user->id . " resolved.");
            return sha1($user->getAuthIdentifier());
        }

        if ($route = $request->route()) {
            $ip = Helper::getIp();
            Helper::custom_logs('zipto_api', "[API Token] Route resolved.");
            return sha1($route->getDomain() . '|' . $ip());
        }

        throw new RuntimeException('Unable to generate the request signature. Route unavailable.');
    }
}
