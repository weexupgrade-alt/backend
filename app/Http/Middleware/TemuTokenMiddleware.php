<?php

namespace App\Http\Middleware;

use App\Helper;
use App\Services\SnowflakeService;
use App\User;
use Closure;
use DomainException;
use Firebase\JWT\BeforeValidException;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;
use UnexpectedValueException;

class TemuTokenMiddleware
{
    private const NOT_AUTHORIZED = [
        'temu.warehouses.warehouse-list',      // 仓库列表
        'temu.cooperation.create',             // 合作意向推送接口
    ];


    /**
     * auth认证 & 保存请求响应日志
     *
     * @param Request $request
     * @param Closure(Request): (Response|RedirectResponse) $next
     * @return Response|JsonResponse|RedirectResponse
     */
    public function handle(Request $request, Closure $next): Response|JsonResponse|RedirectResponse
    {

        // 设置不需要认证的路由
        if (!in_array($request->route()->getName(), self::NOT_AUTHORIZED)) {
            $cwAccessToken = $request->input('cwAccessToken');

            if (!$cwAccessToken) {
                return response()->json(['errors' => 'No Unauthorized'], 401);
            }

            $check = $this->checkToken($cwAccessToken);
            if (!$check['auth']) {
                return response()->json(['errors' => $check['message']], 401);
            }

            $decoded = $check['data'];

            $userId = $decoded->data->user_id;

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
     * @param JsonResponse|RedirectResponse $response
     * @param Request $request
     * @return array
     */
    private function getOriginResponse(JsonResponse|RedirectResponse $response, Request $request): array
    {
        $requestId = SnowflakeService::getInstance()->getRequestId();

        return [
            'append' => [
                'request_id' => $requestId,
                'url' => $request->getUri(),
                'user_id' => auth()->id() ?? 0
            ],
            'response' => json_decode($response->getContent(), true)
        ];
    }

    /**
     * @desc 校验token
     * @param string $cwAccessToken
     * @return array
     */
    private function checkToken(string $cwAccessToken): array
    {
        $authKey = config('temu.auth_key');
        try {
            $decoded = JWT::decode($cwAccessToken, new Key($authKey, 'HS256'));
            return ['auth' => true, 'message' => 'success', 'data' => $decoded];
        } catch (InvalidArgumentException $e) {
            return ['auth' => false, 'message' => 'Unauthorized InvalidArgument'];
        } catch (DomainException $e) {
            return ['auth' => false, 'message' => 'Unauthorized Domain'];
        } catch (SignatureInvalidException $e) {
            return ['auth' => false, 'message' => 'Unauthorized Signature'];
        } catch (BeforeValidException $e) {
            return ['auth' => false, 'message' => 'Unauthorized Not Ready'];
        } catch (ExpiredException $e) {
            return ['auth' => false, 'message' => 'Unauthorized Expire'];
        } catch (UnexpectedValueException $e) {
            return ['auth' => false, 'message' => 'Unauthorized Wrong'];
        }
    }
}
