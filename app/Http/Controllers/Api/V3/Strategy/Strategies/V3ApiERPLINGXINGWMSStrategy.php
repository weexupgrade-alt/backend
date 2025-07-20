<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

# 领星WMS（ERP_ LINGXING_WMS）接口范围
class V3ApiERPLINGXINGWMSStrategy implements ModifyStrategy
{
    /**
     * 允许访问的路由名称列表
     * 仓库列表
     * 物流渠道列表
     * 创建出库单(一件代发、平台自提（上传））
     * 作废出库单
     * 出库单详情
     * 批量确认订单
     */
    protected array $disabledRoutesWithField = [
        // 仓库列表
        'api.v3.warehouses.index',
        // 物流渠道列表
        'api.v3.shipping-channels',
        // 创建出库单(一件代发、平台自提（上传））
        'api.v3.outboundOrders.store',
        // 作废出库单
        'api.v3.outboundOrders.destroy',
        // 出库单详情
        'api.v3.outboundOrders.show',
        'api.v3.outboundOrders.erpShow',
        // 出库单限制 批量确认 批量确认查询
        'api.v3.outboundOrders.batchConfirm',
        'api.v3.outboundOrders.batchConfirmTask',
        // 产品详情
        'api.v3.commodities.show'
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
