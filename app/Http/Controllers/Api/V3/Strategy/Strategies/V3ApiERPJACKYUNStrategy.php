<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

class V3ApiERPJACKYUNStrategy implements ModifyStrategy
{
    /**
     * 指定接口 限制 白名单 可访问名单
     * 出库单(三方直连)
     * 1.查询产品
     * 2.查询库存
     * 3.仓库列表
     * 4.出库单创建
     * 5.作废出库单
     * 6.出库单详情
     * 7.批量确认订单
     * 8.物流渠道列表查询
     */
    protected array $disabledRoutesWithField = [
        'api.v3.commodities.index',//查询产品
        'api.v3.commodities.show',//查询产品
        'api.v3.warehouse-storages.stocks',//查询库存
        'api.v3.warehouses.index',//仓库列表
        'api.v3.outboundOrders.store',//出库单创建
        'api.v3.outboundDirectOrders.destroy',//作废出库单
        'api.v3.outboundOrders.show',//出库单详情
        'api.v3.outboundOrders.erpShow',
        'api.v3.outboundOrders.batchConfirm',//批量确认订单
        'api.v3.shipping-channels',//物流渠道列表查询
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
