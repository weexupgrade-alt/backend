<?php

namespace App\Http\Middleware;

use App\Helper;
use App\Services\SnowflakeService;
use App\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TemuTokenMiddleware
{
    /**
     * auth认证 & 保存请求响应日志
     *
     * @param Request $request
     * @param Closure(Request): (Response|RedirectResponse) $next
     * @return Response|RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        // TODO: https://github.com/firebase/php-jwt
        // 解析jwt数据&设置用户信息
        $user = User::where('id', 80000)->first();
        $request->setUserResolver(function () use ($user) {
            return $user;
        });
        // 设置auth信息
        auth()->login($user);
//        auth()->setUser($user);
        $response = $next($request);

//        Helper::writeLog('temu-request-response', $this->getOriginResponse($response,$request));

        return $response;
    }


    /**
     * @desc 获取原始响应日志数据
     * @param JsonResponse $response
     * @param Request $request
     * @return array
     */
    private function getOriginResponse(JsonResponse $response, Request $request): array
    {
        $requestId = SnowflakeService::getInstance()->getRequestId();

        return [
            'append' => [
                'request_id' => $requestId,
                'url' => $request->getUri(),
                'user_id' => auth()->id()
            ],
            'response' => json_decode($response->getContent(), true)
        ];
    }
}
