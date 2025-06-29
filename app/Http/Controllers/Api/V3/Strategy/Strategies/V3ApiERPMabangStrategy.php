<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

class V3ApiERPMabangStrategy implements ModifyStrategy
{
    /**
     * 指定接口 限制
     * 出库单(三方直连)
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
