<?php

namespace App\Http\Middleware;

use App\Helper;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/**
 * 请求中间件：通过此请求中间件，把RESTful下的GET【index/create/show/edit/其它自定义GET】的请求全切换到读写分离，读走从库，写走主库
 */
class SwitchGetReadDatabaseMiddleware
{
    /*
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
        //host待办任务/产品转移管理
        \App\Http\Controllers\Admin\WarehouseStorageTaskController::class,
        //host退件管理
        \App\Http\Controllers\Admin\ReturnOrdersController::class,
        //host退仓管理
        \App\Http\Controllers\Admin\ReturnPlanEntriesController::class,
        //host异常货物
        \App\Http\Controllers\Admin\ReturnPlanEntryErrorsController::class,
        //host消息管理
        \App\Http\Controllers\Admin\MessagesController::class,
        //host系统设置
        \App\Http\Controllers\Admin\PackingMaterialsController::class,
        \App\Http\Controllers\Admin\ShippingChannelsController::class,
        \App\Http\Controllers\Admin\AdminRolesController::class,
        \App\Http\Controllers\Admin\AdminUsersController::class,
        \App\Http\Controllers\Admin\AccountController::class,

        //client退件订单管理
        \App\Http\Controllers\Home\ReturnOrdersController::class,
        //client退仓订单管理
        \App\Http\Controllers\ReturnPlan\IndexController::class,
        \App\Http\Controllers\ReturnPlan\ReturnPlanEntriesController::class,
        \App\Http\Controllers\ReturnPlan\ReturnPlanEntryErrorsController::class,
        //client 消息管理
        \App\Http\Controllers\Home\MessagesController::class,
        //client 账号管理
        \App\Http\Controllers\Home\AccountController::class,
        \App\Http\Controllers\Home\BackendTaskController::class,
        \App\Http\Controllers\Home\SupportTicketsController::class,
        \App\Http\Controllers\Home\UserEmployeeRolesController::class,
        \App\Http\Controllers\Home\UserEmployeesController::class,

        //0306新增加入出库单和仓储管理
        \App\Http\Controllers\Admin\OutboundOrdersController::class,
        \App\Http\Controllers\Admin\BatchOutboundOrdersController::class,
        \App\Http\Controllers\Admin\WarehouseStorageController::class,
        \App\Http\Controllers\Admin\WarehouseCommoditiesController::class,
        \App\Http\Controllers\Admin\CommodityDiscardController::class,
        \App\Http\Controllers\Admin\InventoryLogsController::class,

        \App\Http\Controllers\Home\OutboundOrdersController::class,
        \App\Http\Controllers\Home\OutboundOrderDeliveriesController::class,
        \App\Http\Controllers\Home\WarehouseCommoditiesController::class,
        \App\Http\Controllers\Home\CommodityDiscardController::class,
        \App\Http\Controllers\Home\InventoryLogsController::class,
    ];
    */

    /**
     * @var array|string[]
     * @todo 由于从库在性能存在差异，慢查询很容易 timeout。所以把以下控制不切换到从库，强制走主库。
     */
    private array $masterControllers = [
        \App\Http\Controllers\Admin\OutboundOrdersController::class,
        \App\Http\Controllers\Home\OutboundOrdersController::class,
        \App\Http\Controllers\Admin\BatchOutboundOrdersController::class,
        \App\Http\Controllers\Admin\InventoryLogsController::class,
        \App\Http\Controllers\Admin\ReminderSortingController::class,
        \App\Http\Controllers\Home\WarehouseCommoditiesController::class,
        \App\Http\Controllers\Admin\WarehouseCommoditiesController::class,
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
            $this->switchReadDatabase($request, $request->method(), $currentController);
        }

        return $next($request);
    }

    /**
     * @param string $method
     * @param string $controller
     * @return void
     */
    private function switchReadDatabase(Request $request, string $method, string $controller): void
    {
        $currDatabaseHost = 'write';
        $isSwitchSlaveRead = false;
        $readDbLoadBalanceConfig = config('database.master_slave_connection.read_db_load_balancer');
        $enabled = $readDbLoadBalanceConfig['enabled'] ?? false;
        //有启用主从读数据负载均衡
        if ($enabled) {
            $type = $readDbLoadBalanceConfig['type'] ?? '';
            $servers = $readDbLoadBalanceConfig['servers'] ?? [];
            $loadBalancer = \App\Services\Global\LoadBalancer\LoadBalancerFactory::create($type, $servers);
            $userId = Auth::user() ? Auth::user()->id : 0;
            //以 “ip-用户id“ 为KEY 来做一致性哈希算法
            $loadBalancerKey = sprintf("%s-%d", $request->getClientIp(), $userId);
            //负载均衡算法
            $loadBalancerHost = $loadBalancer->getServer($loadBalancerKey);
            if ($loadBalancerHost) {
                $currDatabaseHost = $loadBalancerHost;
            }
        }
        //如当前读host为read，表示需要切换到从库读取数据
        if ($currDatabaseHost == 'read') {
            $isSwitchSlaveRead = true;
        }

        //in_array($controller, $this->controllers)
        if ($method === 'GET' && $isSwitchSlaveRead) {
            if (!in_array($controller, $this->masterControllers)) {
                //切换当前数据库为主从读写分离
                Helper::switchReadDatabase(true);
            }
        }
    }
}
