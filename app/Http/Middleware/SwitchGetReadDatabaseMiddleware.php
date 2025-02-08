<?php

namespace App\Http\Middleware;

use App\Helper;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * 请求中间件：通过此请求中间件，把RESTful下的GET【index/create/show/edit/其它自定义GET】的请求全切换到读写分离，读走从库，写走主库
 */
class SwitchGetReadDatabaseMiddleware
{

    private array $controllers = [
        //client产品管理
        \App\Http\Controllers\Home\CommoditiesController::class,
        //host产品管理
        \App\Http\Controllers\Admin\CommoditiesController::class,
        //client入库单管理
        \App\Http\Controllers\Home\WarehouseEntriesController::class,
        //host入库单管理
        \App\Http\Controllers\Admin\WarehouseEntriesController::class,
        //预约入库
        \App\Http\Controllers\Admin\ReservationController::class,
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
        if (config('database.master_slave_connection.request_get_enabled', false)) {
            // 获取当前路由对应的控制器名称
            $currentRouteAction = Route::currentRouteAction();
            $currentController = explode('@', $currentRouteAction)[0] ?? '';
            if ($request->method() === 'GET' && in_array($currentController, $this->controllers)) {
                Helper::switchReadDatabase(true);
            }
        }

        return $next($request);
    }
}
