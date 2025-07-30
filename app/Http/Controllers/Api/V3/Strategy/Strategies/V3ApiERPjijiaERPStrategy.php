<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

class V3ApiERPjijiaERPStrategy implements ModifyStrategy
{
    /**
     * 指定接口 限制 白名单 可访问名单
     * 出库单(三方直连)
     *
     * 1.查询仓库 /api/v3/warehouses api.v3.warehouses.index
     * 2.查询物流渠道列表 /api/v3/shipping-channels
     * 3.查询库存 /api.v3.warehouse-storages.stocks
     * 4.查询产品 /api/v3/commodities api.v3.commodities.index
     * 5.推送订单(一件代发、平台自提（上传））/api/v3/outbound-orders
     * 6.查询订单 /api/v3/outbound-orders api.v3.outboundOrders.index
     * 7.取消订单 /api/v3/outbound-orders/{id}
     */
    protected array $disabledRoutesWithField = [
        // 1. 查询仓库
        'api.v3.warehouses.index',
        // 2. 查询物流渠道列表
        'api.v3.shipping-channels',
        // 3. 查询库存
        'api.v3.warehouse-storages.stocks',
        // 4. 产品列表
        'api.v3.commodities.index',
        // 5. 出库单创建
        'api.v3.outboundOrders.store',
        // 6. 查询出库单 详情以及列表
        'api.v3.outboundOrders.index',
        'api.v3.outboundOrders.show',
        'api.v3.outboundOrders.erpShow',
        // 7. 取消出库单
        'api.v3.outboundOrders.destroy',
    ];

    /**
     * 指定接口访问参数
     * 一件代发\三方上传
     * api.v3.outbound-order.store
     * orderType = outbound_order
     */
    protected array $disabledRoutesWith = [
        'api.v3.outboundOrders.store' => [
            'orderType' => ['outbound_order', 'customer_label'],
        ],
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

        // 如果是出库单接口 并且 orderType != outbound_order 则不允许访问
        if (
            isset($this->disabledRoutesWith[$routeName]) &&
            App::environment() != 'develop'
        ) {
            foreach ($this->disabledRoutesWith[$routeName] as $key => $value) {
                if (isset($request[$key]) && is_array($value) && !in_array($request[$key], $value)) {
                    throw new ApiV3Exception(Helper::trans('v3.not-open'));
                }
            }
        }
        return $request; // 默认不修改
    }

    public function modifyResponse($response)
    {
        return $response; // 默认不修改
    }
}
