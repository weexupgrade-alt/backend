<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

class V3ApiERPMiaoshouStrategy implements ModifyStrategy
{
    /**
     * 允许访问的路由名称列表
     * 1.仓库列表
     * 2.物流渠道列表
     * 3.产品列表
     * 4.库存列表
     * 5.创建产品
     * 6.创建出库单（一件代发、平台自提（上传））
     * 7.出库单详情
     * 8.作废出库单
     */
    protected array $enabledRoutesWithField = [
        // 仓库列表
        'api.v3.warehouses.index',
        // 物流渠道列表
        'api.v3.shipping-channels',
        // 产品列表
        'api.v3.commodities.index',
        // 创建产品
        'api.v3.commodities.store',
        // 库存列表
        'api.v3.warehouse-storages.stocks',
        // 创建出库单(一件代发、平台自提（上传））
        'api.v3.outboundOrders.store',
        // 出库单详情
        'api.v3.outboundOrders.show',
        // 作废出库单
        'api.v3.outboundOrders.destroy',
    ];

    /**
     * 指定接口 限制
     * 出库单(三方直连)
     * api.v3.outbound-order.store
     */
    protected array $disabledRoutesWithFieldOrderType = [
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
            !in_array($routeName, $this->enabledRoutesWithField) &&
            App::environment() != 'develop'
        ) {
            throw new ApiV3Exception(Helper::trans('v3.not-open'), 403);
        }
        // 如果是出库单接口 并且 orderType = bill_to_third 则不允许访问
        if (
            isset($this->disabledRoutesWithFieldOrderType[$routeName])
            &&
            App::environment() != 'develop'
        ) {
            foreach ($this->disabledRoutesWithFieldOrderType[$routeName] as $key => $value) {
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
