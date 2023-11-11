<?php

namespace App\Http\Middleware;

use App\Helper;
use Closure;
use Spatie\ArrayToXml\ArrayToXml;

class ApiForRobotTokenMiddleware
{
    protected $keepAliveUser = [];
    private $responseHeaders = [
        'Content-Type' => 'text/xml'
    ];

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
                $data = ArrayToXml::convert(
                    [
                        'message' => 'fail',
                        'errorInfo' => 'Supports Bearer token authentication only, please check.',
                    ],
                    'OrderJobResult'
                );
                return response($data, 422)->withHeaders($this->responseHeaders);
            }
        }

        if (config('services.robot.api_for_robot_token') != $token) {
            $data = ArrayToXml::convert(
                [
                    'message' => 'fail',
                    'errorInfo' => 'Token must be filled in.',
                ],
                'OrderJobResult'
            );
            return response($data, 422)->withHeaders($this->responseHeaders);
        }

        $ip = Helper::getIp();
        Helper::WriteLog('api_for_robot', "[API Token]" . $token . ", " . $request->fullUrl() . ", " . $ip);

        return $next($request);
    }
}
