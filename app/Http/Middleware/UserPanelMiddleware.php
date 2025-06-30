<?php

namespace App\Http\Middleware;

use Closure;

class UserPanelMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        $token = $request->header('Authorization');

        if (!$token || $token !== 'Bearer ' . config('user_panel_api.api_token')) {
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
