<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

class V3ApiERPNetsuiteStrategy implements ModifyStrategy
{
    /**
     * 指定接口 限制 白名单 可访问名单
     * 出库单(三方直连)
     * 1.仓库列表
     * 2.物流渠道列表
     * 3.产品列表
     * 4.库存列表
     * 5.创建入库单
     * 6.入库单详情
     * 7.创建出库单
     * 8.出库单详情
     * 9.废作出库单
     * 10. 创建出库单-批量中转类型
     */
    protected array $disabledRoutesWithField = [
        // 1. 仓库列表
        'api.v3.warehouses.index',
        // 2. 物流渠道列表查询
        'api.v3.shipping-channels',
        // 3. 查询产品
        'api.v3.commodities.index',
        // 4. 查询库存
        'api.v3.warehouse-storages.stocks',
        // 5. 创建入库单
        'api.v3.inbound-order.store',
        // 6. 入库单详情
        'api.v3.inbound-order.show',
        // 7. 入库单列表
        'api.v3.inbound-order.index',
        // 8. 出库单创建
        'api.v3.outboundOrders.store',
        // 9. 出库单详情
        'api.v3.outboundOrders.show',
        // 10. 作废出库单
        'api.v3.outboundOrders.destroy',
        // 11. 出库单列表
        'api.v3.outboundOrders.index',
        // 12. 创建出库单-批量中转类型
        'api.v3.outboundOrders.storeTransfer',
    ];

    /**
     * 指定接口 限制只允许一件代发
     * api.v3.outbound-order.store
     * orderType = bill_to_third
     */
    protected array $disabledRoutesWith = [
        'api.v3.outboundOrders.store' => [
            'orderType' => 'outbound_order',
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
        // 如果是出库单接口 仅开通一件代发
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
