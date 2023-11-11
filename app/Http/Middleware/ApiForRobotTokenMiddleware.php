<?php

namespace App\Http\Middleware;

use App\Helper;
use Closure;
use Illuminate\Http\Response;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Facades\Cache;
use Spatie\ArrayToXml\ArrayToXml;

class ApiForRobotTokenMiddleware
{
    public function handle($request, Closure $next)
    {
        $authHeader = $request->header('authorization');
        $token = null;

        if (!$authHeader) {
            return $this->responseXml('Authorization is empty.');
        }

        $tokens = explode(' ', $authHeader);
        if (isset($tokens[1])) {
            $token = $tokens[1];
        }
        if ($token && $tokens[0] != 'Bearer') {
            return $this->responseXml('Supports Bearer token authentication only, please check.');
        }

        if (!$currentToken = Cache::get('robot_access_token:locusServer-1')) {
            return $this->responseXml('The token is expired.');
        }

        if ($currentToken != $token) {
            return $this->responseXml('The token is not matched.');
        }

        $ip = Helper::getIp();
        Helper::WriteLog('api_for_robot', "[API Token]" . $token . ", " . $request->fullUrl() . ", " . $ip);

        return $next($request);
    }

    /**
     * 返回错误信息
     * @param string $errorInfo
     * @return Response|ResponseFactory
     * @throws BindingResolutionException
     */
    public function responseXml(string $errorInfo)
    {
        $data = ArrayToXml::convert(
            [
                'message' => 'Logic Exception',
                'errorInfo' => $errorInfo,
            ],
            'ZiptoResp'
        );
        return response($data, 422)->withHeaders([
            'Content-Type' => 'text/xml'
        ]);
    }
}
