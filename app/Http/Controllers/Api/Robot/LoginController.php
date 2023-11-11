<?php

namespace App\Http\Controllers\Api\Robot;

use App\Http\Controllers\Api\Robot\ApiController;
use App\Models\RobotUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Spatie\ArrayToXml\ArrayToXml;
use Tymon\JWTAuth\Facades\JWTAuth;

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
        if ($token && $tokens[0] != 'Basic') {
            $data = ArrayToXml::convert(
                [
                    'message' => 'Logic Exception',
                    'errorInfo' => 'Supports Basic token authentication only, please check.',
                ],
                'ZiptoResp'
            );
            return response($data, 422)->withHeaders($this->responseHeaders);
        }

        if (config('services.robot.api_for_robot_token') != $token) {
            $data = ArrayToXml::convert(
                [
                    'message' => 'Logic Exception',
                    'errorInfo' => 'The Basic token is not matched.',
                ],
                'ZiptoResp'
            );
            return response($data, 422)->withHeaders($this->responseHeaders);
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
}
