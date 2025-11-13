<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CheckTokenMiddleware
{
    /**
     * auth认证 & 保存请求响应日志
     *
     * @param Request $request
     * @param Closure(Request): (Response|JsonResponse) $next
     *
     * @return Response|JsonResponse
     */
    public function handle(Request $request, Closure $next): Response|JsonResponse
    {
        $token = $request->header('Authorization');
        $tokenConfigs = array_values(config('check.tokens'));
        $tokenValue = str_replace('Bearer ', '', $token);

        if (!$token || !in_array($tokenValue, $tokenConfigs)) {
            return response()->json([
                'success' => false,
                'serverTime' => time(),
                'errorCode' => '100001',
                'errorMsg' => 'Unauthorized access. Invalid or missing token.',
                'result' => []
            ], 401);
        }
        // 如果验证通过，继续处理请求
        return $next($request);
    }
}
