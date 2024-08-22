<?php

namespace App\Http\Controllers\Api\Temu;

use App\Helper;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class TemuController extends Controller
{
    public const SIGN_ERROR = ['code' => '100003', 'msg' => 'sign_error'];
    public const SIGN_MISSING = ['code' => '100004', 'msg' => 'sign_missing'];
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



    public function splitLogic($orderList, $consignee): array
    {
        //TODO: 拆单逻辑 & 校验逻辑
        return collect($orderList)->chunk(100)->toArray();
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
