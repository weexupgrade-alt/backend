<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;

/**
 * 全局缓存中间件
 */
class SequinGlobalCacheMiddleware
{
    private array $controllers = [
    ];

    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse) $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        // 获取当前路由对应的控制器名称
        $currentRouteAction = Route::currentRouteAction();
        $currentController = explode('@', $currentRouteAction)[0] ?? '';
        //全量放开所有控制走使用缓存配置，也可指定控制器不使用缓存结果
        if (in_array($currentController, $this->controllers)) {
            Config::set('sequin_global_cache.use_cache_result', false); // 不使用缓存结果
            Config::set('sequin_global_cache.check_cache_value_compare', true); // 对比缓存结果值对比
        } else {
            Config::set('sequin_global_cache.use_cache_result', true); // 使用缓存结果
            Config::set('sequin_global_cache.check_cache_value_compare', false); // 不对比缓存结果值对比
        }
        return $next($request);
    }
}
