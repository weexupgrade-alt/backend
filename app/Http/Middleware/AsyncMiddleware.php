<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class AsyncMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Request  $request
     * @param Closure $next
     * @return mixed
     */
    public function handle($request, Closure $next): mixed
    {
        $token = $request->header('Authorization');

        if (!$token || $token !== 'Bearer ' . config('async_api.api_token')) {
            return response()->json([
                'success'    => false,
                'serverTime' => time(),
                'errorCode'  => '100001',
                'errorMsg'   => 'Unauthorized access. Invalid or missing token.',
                'result'     => []
            ], 401);
        }
        // 如果验证通过，继续处理请求
        return $next($request);
    }
}
