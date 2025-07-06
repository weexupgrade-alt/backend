<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

class V3ApiERPODOOStrategy implements ModifyStrategy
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
        // 物流渠道列表
        'api.v3.shipping-channels',
        // 产品详情
        'api.v3.commodities.show',
        // 创建出库单(一件代发）
        'api.v3.outboundOrders.store',
        // 出库单详情
        'api.v3.outboundOrders.show',
        'api.v3.outboundOrders.erpShow',
        // 创建入库单
        'api.v3.inbound-order.store',
        // 入库单详情
        'api.v3.inbound-order.show',
        // 物流信息
        'api.v3.shipping-channels.tracking-info'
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
