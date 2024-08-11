<?php

namespace App\Http\Middleware;

use App\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TemuTokenMiddleware
{
    /**
     * Handle an incoming request.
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
        return $next($request);
    }
}
