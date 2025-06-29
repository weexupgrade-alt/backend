<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

# 领星（ERP_LINGXING）接口范围
class V3ApiERPLINGXINGStrategy implements ModifyStrategy
{
    /**
     * 允许访问的路由名称列表
     * 1.仓库列表
     * 2.产品列表
     * 3.库存列表
     * 4.创建出库单（一件代发、平台自提（上传））
     * 5.出库单详情
     * 6.作废出库单
     * 7.物流渠道列表
    */
    protected array $disabledRoutesWithField = [
        // 仓库列表
        'api.v3.warehouses.index',
        // 查询产品
        'api.v3.commodities.index',
        // 查询库存
        'api.v3.warehouse-storages.stocks',
        // 创建出库单(一件代发、平台自提（上传））
        'api.v3.outboundOrders.store',
        // 出库单详情
        'api.v3.outboundOrders.show',
        'api.v3.outboundOrders.erpShow',
        // 物流渠道列表
        'api.v3.shipping-channels',
        // 作废出库单
        'api.v3.outboundDirectOrders.destroy',
    ];

    /**
     * 指定接口 限制
     * 平台自提（直连）
     * api.v3.outbound-order.store
     * orderType = bill_to_third
     */
    protected array $disabledRoutesWith = [
        'api.v3.outboundOrders.store' => [
            'orderType' => 'bill_to_third'
        ]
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
        // 如果是出库单接口 并且 orderType = bill_to_third 则不允许访问
        if (
            isset($this->disabledRoutesWith[$routeName]) &&
            App::environment() != 'develop'
        ) {
            foreach ($this->disabledRoutesWith[$routeName] as $key => $value) {
                if (isset($request[$key]) && $request[$key] === $value) {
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
