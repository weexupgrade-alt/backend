<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

class V3ApiERPDataCaciquesStrategy implements ModifyStrategy
{
    /**
     * 允许访问的路由名称列表
     * 1. 仓库列表
     * 2. 物流渠道列表
     * 3. 库存列表
     * 4. 库存详情
     * 5. 创建出库单（一件代发）
     * 6. 出库单详情
     * 7. 运输费用试算
     * 8. 产品列表
     * 9. 作废出库单
     */
    protected array $disabledRoutesWithField = [
        // 1. 仓库列表
        'api.v3.warehouses.index',
        // 2. 物流渠道列表
        'api.v3.shipping-channels',
        // 3. 库存列表
        'api.v3.warehouse-storages.stocks',
        // 4. 库存详情
        'api.v3.warehouse-storages.stocks.stockInfo',
        // 5. 创建出库单（一件代发）
        'api.v3.outboundOrders.store',
        // 6. 出库单详情
        'api.v3.outboundOrders.show',
        // 7. 运输费用试算
        'api.v3.shipping-channels.charge-calculate',
        // 8. 产品列表
        'api.v3.commodities.index',
        // 9. 作废出库单
        'api.v3.outboundOrders.destroy',
    ];

    /**
     * 指定接口访问参数
     * 一件代发
     * api.v3.outbound-order.store
     * orderType = outbound_order
     */
    protected array $disabledRoutesWith = [
        'api.v3.outboundOrders.store' => [
            'orderType' => 'outbound_order',
        ],
    ];
    /**
     * @throws ApiV3Exception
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
                if ($request[$key] !== $value) {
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
