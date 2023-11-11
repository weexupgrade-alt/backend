<?php

namespace App\Http\Middleware;

use App\Helper;
use Closure;
use Spatie\ArrayToXml\ArrayToXml;

class ApiForRobotTokenMiddleware
{
    private $responseHeaders = [
        'Content-Type' => 'text/xml'
    ];

    public function handle($request, Closure $next)
    {
        $authHeader = $request->header('authorization');
        $token = null;

        if (!$authHeader) {
            $data = ArrayToXml::convert(
                [
                    'message' => 'Logic Exception',
                    'errorInfo' => 'Authorization is empty.',
                ],
                'ZiptoResp'
            );
            return response($data, 422)->withHeaders($this->responseHeaders);
        }

        $tokens = explode(' ', $authHeader);
        if (isset($tokens[1])) {
            $token = $tokens[1];
        }
        if ($token && $tokens[0] != 'Bearer') {
            $data = ArrayToXml::convert(
                [
                    'message' => 'Logic Exception',
                    'errorInfo' => 'Supports Bearer token authentication only, please check.',
                ],
                'ZiptoResp'
            );
            return response($data, 422)->withHeaders($this->responseHeaders);
        }

        if (config('services.robot.api_for_robot_token') != $token) {
            $data = ArrayToXml::convert(
                [
                    'message' => 'Logic Exception',
                    'errorInfo' => 'The token is not matched.',
                ],
                'ZiptoResp'
            );
            return response($data, 422)->withHeaders($this->responseHeaders);
        }

        $ip = Helper::getIp();
        Helper::WriteLog('api_for_robot', "[API Token]" . $token . ", " . $request->fullUrl() . ", " . $ip);

        return $next($request);
    }
}
