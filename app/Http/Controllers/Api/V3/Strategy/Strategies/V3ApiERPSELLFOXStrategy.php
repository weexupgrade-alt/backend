<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

# 赛狐
class V3ApiERPSELLFOXStrategy implements ModifyStrategy
{
    /**
     * 不允许访问的路由名称列表
     */
    protected array $disabledRoutes = [
        // 入库单
        'api.v3.inbound-order.store',
        'api.v3.inbound-order.show',
        'api.v3.inbound-order.index',
        'api.v3.inbound-order.update',
        'api.v3.inbound-order.destroy',
        // 出库单限制 批量确认 批量确认查询
        'api.v3.outboundOrders.batchConfirm',
        'api.v3.outboundOrders.batchConfirmTask',
        // 运费计算
        'api.v3.shipping-channels.charge-calculate'
    ];

    /**
     * @throws ApiV3Exception
     */
    public function modifyRequest(array $request): array
    {
        $routeName = Route::currentRouteName();

        if (
            in_array($routeName, $this->disabledRoutes, true) &&
            App::environment() != 'develop'
        ) {
            throw new ApiV3Exception(Helper::trans('v3.not-open'));
        }
        // 如果是出库单接口 并且 orderType = bill_to_third 则不允许访问
        if (
            isset($this->disabledRoutesWithField[$routeName]) &&
            App::environment() != 'develop'
        ) {
            foreach ($this->disabledRoutesWithField[$routeName] as $key => $value) {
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
