<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

class V3ApiERPjherpStrategy implements ModifyStrategy
{
    /**
     * 指定接口 限制 白名单 可访问名单
     * 出库单(三方直连)
     * 仓库列表 /api/v3/warehouses api.v3.warehouses.index
     * 物流渠道列表 /api/v3/shipping-channels
     * 产品列表 /api/v3/commodities api.v3.commodities.index
     * 库存列表 /api.v3.warehouse-storages.stocks
     * 出库单创建 /api/v3/outbound-orders
     * 出库单列表 /api/v3/outbound-orders api.v3.outboundOrders.index
     * 出库单详情 /api/v3/outbound-orders/{id}
     */
    protected array $disabledRoutesWithField = [
        'api.v3.outboundOrders.index',
        'api.v3.warehouses.index',
        'api.v3.commodities.index',
        'api.v3.warehouse-storages.stocks',
        'api.v3.outboundOrders.show',
        'api.v3.outboundOrders.erpShow',
        'api.v3.outboundOrders.store',
        'api.v3.shipping-channels',
    ];
    /**
     * @throws \Exception
     */
    public function modifyRequest(array $request): array
    {
        $routeName = Route::currentRouteName();

        // 检查当前路由是否在可用接口列表中，不在则抛出异常
        if (
            !in_array($routeName, $this->disabledRoutesWithField) &&
            App::environment() != 'develop'
        ) {
            throw new ApiV3Exception(Helper::trans('v3.not-open'), 403);
        }
        return $request; // 默认不修改
    }

    public function modifyResponse($response)
    {
        return $response; // 默认不修改
    }
}
