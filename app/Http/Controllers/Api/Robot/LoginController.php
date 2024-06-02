<?php

namespace App\Http\Controllers\Api\Robot;

use App\Helper;
use App\Http\Controllers\Api\Robot\ApiController;
use App\Models\RobotUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Spatie\ArrayToXml\ArrayToXml;
use Tymon\JWTAuth\Facades\JWTAuth;
use Illuminate\Http\Response;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Contracts\Container\BindingResolutionException;

class LoginController extends ApiController
{
    private $responseHeaders = [
        'Content-Type' => 'text/xml'
    ];
    private array $requestLog;

    public function login(Request $request)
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
        if ($token && $tokens[0] != 'Basic') {
            return $this->responseXml('Supports Basic token authentication only, please check.');
        }

        if (!$token || !in_array($token, [config('services.robot.api_for_robot_token'), config('services.robot.api_for_robot_token_old')])) {
            return $this->responseXml('The Basic token is not matched.');
        }

        $robotUserId = 'locusServer-1';
        $token = JWTAuth::fromUser(new RobotUser($robotUserId));
        Cache::put("robot_access_token:$robotUserId", $token, \now()->addHours(8));

        $data = ArrayToXml::convert(
            [
                'Token' => $token,
                'Expiry' => 480,
            ],
            'ZiptoResp'
        );
        return response($data, 200)->withHeaders($this->responseHeaders);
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

        return response($data, 422)->withHeaders($this->responseHeaders);
    }
}
