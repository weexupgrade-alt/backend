<?php

namespace App\Http\Middleware;

use App\Helper;
use App\Models\TemuSkuMap;
use App\Services\SnowflakeService;
use App\Services\Temu\Tools\TemuTools;
use App\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TemuTokenMiddleware
{
    private const NOT_AUTHORIZED = [
        'temu.warehouses.warehouse-list',      // 仓库列表
        'temu.cooperation.create',             // 合作意向推送接口
        'warehouse-token-verify'              // 授权信息检测接口
    ];


    /**
     * auth认证 & 保存请求响应日志
     *
     * @param Request $request
     * @param Closure(Request): (Response|JsonResponse) $next
     * @return Response|JsonResponse
     */
    public function handle(Request $request, Closure $next): Response|JsonResponse
    {

        // 设置不需要认证的路由
        if (!in_array($request->route()->getName(), self::NOT_AUTHORIZED)) {        /**@phpstan-ignore-line*/
            $cwAccessToken = $request->input('cwAccessToken');

            if (!$cwAccessToken) {
                return response()->json(['errors' => 'Not Found Token'], 401);
            }

            $check = $this->checkToken($cwAccessToken);
            if (!$check['auth']) {
                return response()->json(['errors' => $check['message']], 401);
            }

            $decoded = $check['data'];

            $userId = $decoded->data->user_id;

            // 检查是不是temu用户
            $temuUser = TemuSkuMap::where('user_id', $userId)->where('cw_access_token', $cwAccessToken)->first();
            if (!$temuUser) {
                return response()->json(['errors' => 'Unauthorized Temu User'], 401);
            }

            // 检查 cwAccessToken 和 cwCustomCode 是否匹配
            if ($request->input('cwCustomCode') && $temuUser->cw_custom_code !== $request->input('cwCustomCode')) {
                return response()->json(['errors' => 'Wrong CustomCode'], 401);
            }

            // 解析jwt数据&设置用户信息
            $user = User::where('id', $userId)->first();
            if (!$user) {
                return response()->json(['errors' => 'Unauthorized User'], 401);
            }

            $request->setUserResolver(function () use ($user) {
                return $user;
            });

            // 设置auth信息
            auth()->login($user);
        }

        $response = $next($request);

        // 保存请求响应日志
        Helper::writeLog('temu-request-response', $this->getOriginResponse($response, $request));

        return $response;
    }


    /**
     * @desc 获取原始响应日志数据
     * @param JsonResponse|Response $response
     * @param Request $request
     * @return array
     */
    private function getOriginResponse(JsonResponse|Response $response, Request $request): array
    {
        if ($response instanceof JsonResponse) {
            // 原始数组
            return [
                'append' => [
                    'request_id' => SnowflakeService::getInstance()->getRequestId(),
                    'url' => $request->getUri(),
                    'user_id' => auth()->id() ?? 0
                ],
                'response' => json_decode($response->getContent(), true)
            ];
        }
        return [
            'append' => [
                'request_id' => SnowflakeService::getInstance()->getRequestId(),
                'url' => $request->getUri(),
                'user_id' => auth()->id() ?? 0
            ],
            'response' => $response->getContent()
        ];
    }

    /**
     * @desc 校验token
     * @param string $cwAccessToken
     * @return array
     */
    private function checkToken(string $cwAccessToken): array
    {
        return TemuTools::checkToken($cwAccessToken);
    }
}
