<?php

namespace App\Http\Controllers\Api\Robot;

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

    public function login(Request $request)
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
        if ($token && $tokens[0] != 'Basic') {
            return $this->responseXml('Supports Basic token authentication only, please check.');
        }

        if (config('services.robot.api_for_robot_token') != $token) {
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
        return response($data, 422)->withHeaders($this->responseHeaders);
    }
}
