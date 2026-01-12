<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use App\InboundOrder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

class V3ApiERPJSTERPStrategy implements ModifyStrategy
{
    /**
     * 指定接口 限制 白名单 可访问名单
     * 出库单(三方直连)
     * 1.仓库列表
     * 2.物流渠道列表
     * 3.创建出库单 （一件代发、平台自提（上传））
     * 4.出库单详情
     * 5.作废出库单
     * 6.库存列表
     * 7.创建入库单
     * 8.入库单详情
     * 9.运费试算
     */
    protected array $disabledRoutesWithField = [
        'api.v3.warehouses.index',
        'api.v3.shipping-channels',
        'api.v3.outboundOrders.store',
        'api.v3.outboundOrders.show',
        'api.v3.outboundOrders.erpShow',
        'api.v3.outboundOrders.destroy',
        'api.v3.warehouse-storages.stocks',
        'api.v3.inbound-order.store',
        'api.v3.inbound-order.show',
        'api.v3.shipping-channels.charge-calculate'
    ];

    /**
     * 指定接口 限制
     * 出库单(三方上传),创建入库单（只允许散卡类型）
     * api.v3.outbound-order.store
     * orderType = customer_label
     */
    protected array $disabledRoutesWithFieldOrderType = [
        'api.v3.outboundOrders.store' => [
            'orderType' => 'bill_to_third'
        ],
    ];

    /**
     * 指定入库单类型 只允许 散卡 类型
     */
    protected array $allowedOrderTypes = [
        'api.v3.inbound-order.store' => [
            'entryType' => InboundOrder::TYPE_PARTLY
        ]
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
        // 指定入库单类型 只允许 散卡 类型
        if (
            isset($this->allowedOrderTypes[$routeName])
            &&
            App::environment() != 'develop'
        ) {
            foreach ($this->allowedOrderTypes[$routeName] as $key => $value) {
                if (isset($request[$key]) && $request[$key] != $value) {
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
