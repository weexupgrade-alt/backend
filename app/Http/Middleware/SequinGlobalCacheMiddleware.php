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
        //包材管理
        \App\Http\Controllers\Admin\PackingMaterialsController::class,
        //client产品管理
        \App\Http\Controllers\Home\CommoditiesController::class,
        //host产品管理
        \App\Http\Controllers\Admin\CommoditiesController::class,
        //client入库单管理
        \App\Http\Controllers\Home\WarehouseEntriesController::class,
        //host入库单管理
        \App\Http\Controllers\Admin\WarehouseEntriesController::class,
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
        if (in_array($currentController, $this->controllers)) {
            Config::set('sequin_global_cache.use_cache_result', true); // 使用缓存结果
            Config::set('sequin_global_cache.check_cache_value_compare', false); // 不对比缓存结果值对比
        }
        return $next($request);
    }
}
