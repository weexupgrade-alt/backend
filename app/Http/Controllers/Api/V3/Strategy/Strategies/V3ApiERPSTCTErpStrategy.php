<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

class V3ApiERPSTCTErpStrategy implements ModifyStrategy
{
    /**
     * 允许访问的路由名称列表
     * 1.仓库列表
     * 2.物流渠道列表
     * 3.产品列表
     * 4.库存列表
     * 5.创建入库单
     * 6.入库单详情
     */
    protected array $disabledRoutesWithField = [
        // 1. 仓库列表
        'api.v3.warehouses.index',
        // 2. 物流渠道列表
        'api.v3.shipping-channels',
        // 3. 产品列表
        'api.v3.commodities.index',
        // 4. 库存列表
        'api.v3.warehouse-storages.stocks',
        // 5. 创建入库单
        'api.v3.inbound-order.store',
        // 6. 入库单详情
        'api.v3.inbound-order.show',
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
        return $request; // 默认不修改
    }

    public function modifyResponse($response)
    {
        return $response; // 默认不修改
    }
}
