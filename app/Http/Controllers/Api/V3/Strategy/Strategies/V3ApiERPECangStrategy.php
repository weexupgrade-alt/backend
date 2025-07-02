<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;
use App\Helper;

class V3ApiERPECangStrategy implements ModifyStrategy
{
    //易仓（ERP_YICANG）接口范围
    //仓库接口
    //产品接口
    //库存接口
    //出库单（一件代发、平台自提（上传）、批量确认）
    //物流渠道
    //运费试算
    /**
     * 不允许访问的路由名称列表
     */
    protected array $disabledRoutes = [
        'api.v3.inbound-order.store',
        'api.v3.inbound-order.show',
        'api.v3.inbound-order.index',
        'api.v3.inbound-order.update',
        'api.v3.inbound-order.destroy',
    ];

    /**
     * 指定接口 限制
     * 出库单(三方上传)
     * api.v3.outbound-order.store
     * orderType = customer_label
     */
    protected array $disabledRoutesWithField = [
        'api.v3.outboundOrders.store' => [
            'orderType' => 'bill_to_third'
        ]
    ];
    /**
     * @throws \Exception
     */
    public function modifyRequest(array $request): array
    {
        // 易仓 关闭 头程 相关接口 ，请求的如下接口则返回 该接口未开放
        $routeName = Route::currentRouteName();

        if (
            in_array($routeName, $this->disabledRoutes, true)
            &&
            App::environment() != 'develop'
        ) {
            throw new ApiV3Exception(Helper::trans('api.v3.strategy.e-cang.modify-request.not-open'));
        }

        // 如果是出库单接口 并且 orderType = bill_to_third 则不允许访问
        if (
            isset($this->disabledRoutesWithField[$routeName])
            &&
            App::environment() != 'develop'
        ) {
            foreach ($this->disabledRoutesWithField[$routeName] as $key => $value) {
                if (isset($request[$key]) && $request[$key] === $value) {
                    throw new ApiV3Exception(Helper::trans('api.v3.strategy.e-cang.modify-request.not-open'));
                }
            }
        }
        return $request;
    }

    public function modifyResponse($response)
    {
        return $response;
    }
}
