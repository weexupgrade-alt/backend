<?php

namespace App\Http\Controllers\Api\Temu;

use App\Http\Controllers\Controller;

class TemuController extends Controller
{
    public const WAREHOUSE_LIST_ERROR = ['code' => '100001', 'msg' => 'warehouse_list_error'];
    public const WAREHOUSE_SHIPPING_CHANNEL_LIST_ERROR = ['code' => '100002', 'msg' => 'warehouse_shipping_channel_list_error'];
    public const UN_SUPPORT_SHIPPING_CHANNEL = ['code' => '100051', 'msg' => 'UN SUPPORT SHIPPING CHANNEL'];
    public const UN_SUPPORT_WAREHOUSES = ['code' => '100050', 'msg' => 'UN SUPPORT WAREHOUSES'];
    public const COOPERATION_CREATE_ERROR = ['code' => '100005', 'msg' => 'cooperation_create_error'];
    public const COMMODITY_QUERY_FAILED = ['code' => '100007', 'msg' => 'commodity_query_failed'];
    public const COMMODITY_QUERY_FAILED_NEW = ['code' => '100006', 'msg' => 'commodity_query_failed_new'];
    public const INVENTORY_LIST_ERROR = ['code' => '100008', 'msg' => 'inventory_list_error'];
    public const INVENTORY_CHANGE_LIST_ERROR = ['code' => '100009', 'msg' => 'inventory_change_list_error'];
    public const WAREHOUSE_ENTRY_FAILED = ['code' => '100010', 'msg' => 'warehouse_entry_failed'];
    public const DELIVERY_FEE_CALC_ERROR = ['code' => '100011', 'msg' => 'delivery_fee_calc_error'];
    public const ORDER_CREATE_ERROR = ['code' => '99', 'msg' => 'order_create_error'];
    public const BULK_ORDER_CREATE_ERROR = ['code' => '99', 'msg' => 'bulk_order_create_error'];
    public const ORDER_INFO_GET_FAILED = ['code' => '99', 'msg' => 'order_info_get_failed'];
    public const ORDER_NOT_FOUND = ['code' => '99', 'msg' => 'order_not_found'];
    public const OUTBOUND_ORDER_FEE_NOT_FOUND = ['code' => '100012', 'msg' => 'get_outbound_order_fee_failed: not found'];
    public const OUTBOUND_ORDER_FEE_ERROR = ['code' => '100013', 'msg' => 'get_outbound_order_fee_failed: error'];
    public const ORDER_TRACKING_ERROR = ['code' => '100014', 'msg' => 'order_tracking_error: select error'];
    public const NOT_FOUND_TOKEN = ['code' => '100015', 'msg' => 'token_verify_error: not found token'];
    public const UNAUTHORIZED_TEMU_USER = ['code' => '100016', 'msg' => 'token_verify_error: unauthorized temu user'];
    public const WRONG_CUSTOM_CODE = ['code' => '100017', 'msg' => 'token_verify_error: wrong custom code'];
    public const AUTH_FAILED = ['code' => '100018', 'msg' => 'token_verify_error: auth failed'];
    public const ORDER_ALREADY_CANCELED = ['code' => '100019', 'msg' => 'order_already_canceled'];
    public const UN_SUPPORT_COMMODITY = ['code' => '100019', 'msg' => 'UN SUPPORT COMMODITY'];
    public const USER_DISABLED_OR_OVERDUE = ['code' => '100023', 'msg' => 'The user is either overdue or disabled. Please contact Zipto customer service promptly.'];
    public const UN_SUPPORT_LABEL_IMAGE_TYPE = ['code' => '100024', 'msg' => 'UN SUPPORT LABEL IMAGE TYPE ONLY SUPPORT PDF AND PNG'];
    public const SEND_TOKEN_TO_TEMU_ERROR = ['code' => '100025', 'msg' => 'SEND TOKEN TO TEMU ERROR'];
    public const SECOND_SEND_TOKEN_TO_TEMU_ERROR = ['code' => '100026', 'msg' => 'SECOND SEND TOKEN TO TEMU ERROR'];


    /**
     * @desc 拆单逻辑
     * 没有拆单了但是数据结构还是要保留
     * 一个 orderList 就是一个 batchOrder
     * 一个 batchOrder 里面有多个 orderSn  orderSn 是最小的单位 不可拆分
     * @param array $orderList
     * @return array|array[]
     */
    public function splitLogic(array $orderList): array
    {
        //        $maxWeight = config('temu.max_weight');                    // 20kg
        //        $collectList = collect($orderList);
        //        $skus = $collectList->values()->flatten(1)->pluck('cwSkuCode')->unique()->all();
        //        // 查询商品信息
        //        $commodity = Commodity::whereIn('SKU', $skus)->where('user_id', auth()->id())->get()->keyBy('SKU');
        //
        //        // 判断整个批单的重量是否超过20kg
        //        $totalWeight = $collectList->values()->flatten(1)->sum(function ($item) use ($commodity) {
        //            return $commodity[$item['cwSkuCode']]['weight'] * $item['qty'];
        //        });
        //
        //        if ($totalWeight <= $maxWeight) {
        //            return [$orderList];
        //        }
        //        throw new \LogicException('Order splitting for orders exceeding 20kg is not supported', 99);
        return [$orderList];
    }

    /**
     * 统一数据格式
     * @param $orderList
     * @return array
     */
    public function arrangeOrderList($orderList): array
    {
        return [$orderList];
    }
}
