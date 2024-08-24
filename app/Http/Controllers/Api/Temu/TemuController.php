<?php

namespace App\Http\Controllers\Api\Temu;

use App\Commodity;
use App\Http\Controllers\Controller;

class TemuController extends Controller
{
    public const SIGN_ERROR = ['code' => '100003', 'msg' => 'Sign Error'];
    public const SIGN_MISSING = ['code' => '100004', 'msg' => 'Sign Missing'];
    public const WAREHOUSE_LIST_ERROR = ['code' => '100001', 'msg' => 'warehouse_list_error'];
    public const WAREHOUSE_SHIPPING_CHANNEL_LIST_ERROR = [
        'code' => '100002',
        'msg' => 'warehouse_shipping_channel_list_error'
    ];
    public const COOPERATION_CREATE_ERROR = ['code' => '100005', 'msg' => 'cooperation_create_error'];
    public const COMMODITY_QUERY_FAILED = ['code' => '100007', 'msg' => 'commodity_query_failed'];
    public const COMMODITY_QUERY_FAILED_NEW = ['code' => '100006', 'msg' => 'commodity_query_failed_new'];
    public const INVENTORY_LIST_ERROR = ['code' => '100008', 'msg' => 'inventory_list_error'];
    public const INVENTORY_CHANGE_LIST_ERROR = ['code' => '100009', 'msg' => 'inventory_change_list_error'];
    public const WAREHOUSE_ENTRY_FAILED = ['code' => '10010', 'msg' => 'warehouse_entry_failed'];
    public const DELIVERY_FEE_CALC_ERROR = ['code' => '10011', 'msg' => 'delivery_fee_calc_error'];
    public const ORDER_CREATE_ERROR = ['code' => '99', 'msg' => 'order_create_error'];
    public const BULK_ORDER_CREATE_ERROR = ['code' => '99', 'msg' => 'bulk_order_create_error'];
    public const OUTBOUND_ORDER_FEE_NOT_FOUND = ['code' => '10012', 'msg' => 'get_outbound_order_fee_failed: not found'];
    public const OUTBOUND_ORDER_FEE_ERROR = ['code' => '10013', 'msg' => 'get_outbound_order_fee_failed: error'];


    /**
     * @desc 拆单逻辑
     * 一个 orderList 就是一个 batchOrder
     * 一个 batchOrder 里面有多个 orderSn  orderSn 是最小的单位 不可拆分
     * @param array $orderList
     * @return array|array[]
     */
    public function splitLogic(array $orderList): array
    {
        $maxWeight = config('temu.max_weight');                    // 20kg
        $collectList = collect($orderList);
        $skus = $collectList->values()->flatten(1)->pluck('cwSkuCode')->unique()->all();
        // 查询商品信息
        $commodity = Commodity::whereIn('SKU', $skus)->where('user_id', auth()->id())->get()->keyBy('SKU');

        // 判断整个批单的重量是否超过20kg
        $totalWeight = $collectList->values()->flatten(1)->sum(function ($item) use ($commodity) {
            return $commodity[$item['cwSkuCode']]['weight'] * $item['qty'];
        });

        if ($totalWeight <= $maxWeight) {
            return [$orderList];
        }

        // 计算总共需要多少个订单
        $totalCount = intval(ceil($totalWeight / $maxWeight));
        // 每个订单的平均重量
        $averageWeight = intval(ceil($totalWeight / $totalCount));

        // 如果单个商品的重量超过20kg 直接对应的整个 orderSn 作为一个订单
        // 简化一下 获取每个orderSn的重量
        $splitOrder = [];
        $sumWeight = 0;
        $orderSnList = [];

        foreach ($orderList as $orderSn => $order) {
            $orderSnWeight = collect($order)->sum(fn ($item) => $commodity[$item['cwSkuCode']]['weight'] * $item['qty']);
            $sumWeight += $orderSnWeight;
            $orderSnList[$orderSn] = $order;

            if ($sumWeight >= $averageWeight) {
                $splitOrder[] = $orderSnList;
                $sumWeight = 0;
                $orderSnList = [];
            }
        }

        if (!empty($orderSnList)) {
            $splitOrder[] = $orderSnList;
        }

        return $splitOrder;
    }

    /**
     * 统一数据格式
     * @param $orderList
     * @return array
     */
    public function arrangeOrderList($orderList): array
    {
        return collect($orderList)->chunk(10000)->toArray();
    }
}
