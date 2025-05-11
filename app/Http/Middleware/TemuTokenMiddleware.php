<?php

namespace App\Http\Middleware;

use App\Helper;
use App\Models\TemuSkuMap;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Services\Global\SnowflakeService;
use App\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TemuTokenMiddleware
{
    private array $notAuthorized = [
        'temu.warehouses.warehouse-list',               // 仓库列表
        'temu.cooperation.create',                      // 合作意向推送接口
        'warehouse-token-verify'                       // 授权信息检测接口
    ];

    // 可能需要认证的路由
    private const MAY_AUTHORIZED = [
        'temu.logistics.product.list.batch.get'         // 批量查询某个仓库支持的物流产品
    ];

    private const MIDDLEWARE_NOT_FOUND_TOKEN = ['code' => '100040', 'msg' => 'Authorization failed. Please check your credentials.'];
    private const MIDDLEWARE_UNAUTHORIZED_TEMU_USER = ['code' => '100041', 'msg' => 'Authorization failed. Please check your credentials.'];
    private const MIDDLEWARE_WRONG_CUSTOM_CODE = ['code' => '100042', 'msg' => 'Authorization failed. Please check your credentials.'];
    private const MIDDLEWARE_AUTH_FAILED = ['code' => '100043', 'msg' => 'Authorization failed. Please check your credentials.'];
    private const MIDDLEWARE_UNAUTHORIZED_USER = ['code' => '100045', 'msg' => 'Authorization failed. Please check your credentials.'];


    /**
     * auth认证 & 保存请求响应日志
     *
     * @param Request $request
     * @param Closure(Request): (Response|JsonResponse) $next
     * @return Response|JsonResponse
     */
    public function handle(Request $request, Closure $next): Response|JsonResponse
    {
        $cwAccessToken = $request->input('cwAccessToken');
        $routeName = $request->route()->getName();/**@phpstan-ignore-line*/

        if (in_array($routeName, self::MAY_AUTHORIZED) && !$cwAccessToken) {
            $this->notAuthorized[] = $routeName;
        }

        // 设置不需要认证的路由
        if (!in_array($routeName, $this->notAuthorized)) {
            if (!$cwAccessToken) {
                return response()->json([
                    'success' => false,
                    'serverTime' => time(),
                    'errorCode' => self::MIDDLEWARE_NOT_FOUND_TOKEN['code'],
                    'errorMsg' => self::MIDDLEWARE_NOT_FOUND_TOKEN['msg'],
                    'result' => []
                ]);
            }

            $check = $this->checkToken($cwAccessToken);
            if (!$check['auth']) {
                return response()->json([
                    'success' => false,
                    'serverTime' => time(),
                    'errorCode' => self::MIDDLEWARE_AUTH_FAILED['code'],
                    'errorMsg' => $check['message'],
                    'result' => []
                ]);
            }

            $decoded = $check['data'];

            $userId = $decoded->data->user_id;

            // 检查是不是temu用户
            $temuUser = TemuSkuMap::where('user_id', $userId)->where('cw_access_token', $cwAccessToken)->first();
            if (!$temuUser) {
                return response()->json([
                    'success' => false,
                    'serverTime' => time(),
                    'errorCode' => self::MIDDLEWARE_UNAUTHORIZED_TEMU_USER['code'],
                    'errorMsg' => self::MIDDLEWARE_UNAUTHORIZED_TEMU_USER['msg'],
                    'result' => []
                ]);
            }

            // 检查 cwAccessToken 和 cwCustomCode 是否匹配
            if ($request->input('cwCustomCode') && $temuUser->cw_custom_code !== $request->input('cwCustomCode')) {
                return response()->json([
                    'success' => false,
                    'serverTime' => time(),
                    'errorCode' => self::MIDDLEWARE_WRONG_CUSTOM_CODE['code'],
                    'errorMsg' => self::MIDDLEWARE_WRONG_CUSTOM_CODE['msg'],
                    'result' => []
                ]);
            }

            // 检查用户是否被禁用
            $checkUserDisabled = TemuTools::checkUserDisabled($userId, $routeName, $request);
            if ($checkUserDisabled['disabled']) {
                return response()->json($checkUserDisabled['response']);
            }

            // 解析jwt数据&设置用户信息
            $user = User::where('id', $userId)->first();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'serverTime' => time(),
                    'errorCode' => self::MIDDLEWARE_UNAUTHORIZED_USER['code'],
                    'errorMsg' => self::MIDDLEWARE_UNAUTHORIZED_USER['msg'],
                    'result' => []
                ]);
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
