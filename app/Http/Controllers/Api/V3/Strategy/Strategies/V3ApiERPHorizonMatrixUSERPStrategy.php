<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

class V3ApiERPHorizonMatrixUSERPStrategy implements ModifyStrategy
{
    /**
     * 指定接口 限制
     *  接口白名单：
     * 1. 仓库列表
     * 2. 切换当前仓库
     * 3. 产品列表
     * 4. 创建产品
     * 5. 产品详情
     * 6. 库存列表
     * 7. 库存详情
     * 8. 创建入库单
     * 9. 入库单列表
     * 10. 入库单详情
     * 11. 出库单列表
     * 12. 创建出库单（一件代发、三方上传、三方直连）
     * 13. 出库单详情
     * 14. 批量确认出库单
     * 15. 物流信息详情
     */
    protected array $allowedRoutes = [
        //1. 仓库列表
        'api.v3.warehouses.index',
        //2. 切换当前仓库
        'api.v3.warehouses.set-default',
        //3. 产品列表
        'api.v3.commodities.index',
        //4. 创建产品
        'api.v3.commodities.store',
        //5. 产品详情
        'api.v3.commodities.show',
        //6. 库存列表
        'api.v3.warehouse-storages.stocks',
        //7. 库存详情
        'api.v3.warehouse-storages.stocks.stockInfo',
        //8. 创建入库单
        'api.v3.inbound-order.store',
        //9. 入库单列表
        'api.v3.inbound-order.index',
        //10. 入库单详情
        'api.v3.inbound-order.show',
        //11. 出库单列表
        'api.v3.outboundOrders.index',
        //12. 创建出库单（一件代发、三方上传、三方直连）
        'api.v3.outboundOrders.store',
        //13. 出库单详情
        'api.v3.outboundOrders.show',
        //14. 批量确认出库单
        'api.v3.outboundOrders.batchConfirm',
        //15. 物流信息详情
        'api.v3.shipping-channels.tracking-info',
    ];
    /**
     * @throws \Exception
     * 马帮接口范围
     * 仓库接口
     * 产品接口
     * 库存接口
     * 入库单接口
     * 出库单（一件代发、平台自提、批量确认）
     * 物流渠道
     * 运费试算
     */
    public function modifyRequest(array $request): array
    {
        $routeName = Route::currentRouteName();
        // 检查当前路由是否在可用接口列表中，不在则抛出异常
        if (
            !in_array($routeName, $this->allowedRoutes) &&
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
