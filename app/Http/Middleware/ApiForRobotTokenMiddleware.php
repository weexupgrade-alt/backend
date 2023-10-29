<?php

namespace App\Http\Middleware;

use App\Exceptions\LogicException;
use App\Helper;
use Closure;

class ApiForRobotTokenMiddleware
{
    protected $keepAliveUser = [];

    public function handle($request, Closure $next)
    {
        $authHeader = $request->header('authorization');
        $token = null;

        if ($authHeader) {
            $tokens = explode(' ', $authHeader);
            if (isset($tokens[1])) {
                $token = $tokens[1];
            }
            if ($token && $tokens[0] != 'Bearer') {
                throw new LogicException('Supports Bearer token authentication only, please check.');
            }
        }

        if (config('services.robot.api_for_robot_token') != $token) {
            throw new LogicException('Token must be filled in.');
        }

        $ip = Helper::getIp();
        Helper::WriteLog('api_for_robot', "[API Token]" . $token . ", " . $request->fullUrl() . ", " . $ip);

        return $next($request);
    }
}
