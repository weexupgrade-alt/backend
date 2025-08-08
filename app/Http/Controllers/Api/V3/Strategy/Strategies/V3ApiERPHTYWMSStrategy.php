<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

class V3ApiERPHTYWMSStrategy implements ModifyStrategy
{
    /**
     * 允许访问的路由名称列表
     * 1.查询产品
     * 2.创建入库单
     * 3.查询入库单详情
     * 4.创建出库单
     * 5.创建出库单(一件代发、平台自提（上传）
     * 6.作废出库单
     */
    protected array $disabledRoutesWithField = [
        // 1. 查询产品
        'api.v3.commodities.index',
        // 2. 创建入库单
        'api.v3.inbound-order.store',
        // 3. 入库单详情
        'api.v3.inbound-order.show',
        // 4. 5. 创建出库单
        'api.v3.outboundOrders.store',
        // 6. 作废出库单
        'api.v3.outboundOrders.destroy',
        // 7. 出库单详情查询
        'api.v3.outboundOrders.show',
    ];

    protected array $disabledRoutesWith = [
        'api.v3.outboundOrders.store' => [
            'orderType' => 'bill_to_third',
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
