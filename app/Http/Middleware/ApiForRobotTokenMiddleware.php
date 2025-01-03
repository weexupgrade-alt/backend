<?php

namespace App\Http\Middleware;

use App\Helper;
use Closure;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Spatie\ArrayToXml\ArrayToXml;

class ApiForRobotTokenMiddleware
{
    private array $requestLog;

    public function handle(Request $request, Closure $next)
    {
        $authHeader = $request->header('authorization');
        $token = null;

        $requestLog = [
            'authHeader' => $authHeader,
            'url' => $request->fullUrl(),
            'method' => $request->method(),
            'ip' => Helper::getIp(),
            'requestBody' => $request->getContent(),
        ];
        $this->requestLog = $requestLog;
        Helper::WriteLog('api_for_robot', $requestLog);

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

        // 记录错误日志
        $this->requestLog['responseBody'] = $data;
        Helper::WriteLog('api_for_robot_error', $this->requestLog);

        return response($data, 422)->withHeaders([
            'Content-Type' => 'text/xml'
        ]);
    }
}
