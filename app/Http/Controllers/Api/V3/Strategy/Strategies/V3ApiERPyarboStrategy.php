<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

class V3ApiERPyarboStrategy implements ModifyStrategy
{
    /**
     * 指定接口 限制 白名单 可访问名单
     * 出库单(一件代发)
     * 1. 库存列表
     * 2. 创建出库单（一件代发）
     * 3. 出库单详情
     */
    protected array $disabledRoutesWithField = [
        'api.v3.warehouse-storages.stocks',//查询库存 1
        'api.v3.outboundOrders.store',//出库单创建 3
        'api.v3.outboundOrders.show',//出库单详情 4
        'api.v3.outboundOrders.erpShow',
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
