<?php

namespace App\Http\Controllers\Api\Temu;

use App\Http\Controllers\Controller;

class TemuController extends Controller
{
    // 一些特定的异常需要捕获后进行特殊处理，此处标明一些特殊异常的状态吗
    public const TEMU_COMMODITY_EMPTY_EXCEPTION_CODE = 000101404;

    public const WAREHOUSE_LIST_ERROR = ['code' => '100001', 'msg' => 'The WAREHOUSE list is failed. Please double check and try again later.'];
    public const WAREHOUSE_SHIPPING_CHANNEL_LIST_ERROR = ['code' => '100002', 'msg' => 'The SHIPPING CHANNEL list is failed. Please double check and try again later.'];
    public const UN_SUPPORT_SHIPPING_CHANNEL = ['code' => '100051', 'msg' => 'The selected SHIPPING CHANNEL is not supported. Please double check.'];
    public const UN_SUPPORT_WAREHOUSES = ['code' => '100050', 'msg' => 'The selected WAREHOUSE is not supported. Please double check.'];
    public const COOPERATION_CREATE_ERROR = ['code' => '100005', 'msg' => 'cooperation_create_error'];
    public const COMMODITY_QUERY_FAILED = ['code' => '100007', 'msg' => 'Unable to locate the product info.'];
    public const COMMODITY_OUTBOUND_QUERY_FAILED = ['code' => '100027', 'msg' => 'Unable to locate the outbound order info.'];

    public const COMMODITY_QUERY_FAILED_NEW = ['code' => '100006', 'msg' => 'Unable to locate the product info.'];
    public const INVENTORY_LIST_ERROR = ['code' => '100008', 'msg' => 'Product inventory info is not available.'];
    public const INVENTORY_CHANGE_LIST_ERROR = ['code' => '100009', 'msg' => 'Inventory history is not available.'];
    public const WAREHOUSE_ENTRY_FAILED = ['code' => '100010', 'msg' => 'warehouse_entry_failed'];
    public const DELIVERY_FEE_CALC_ERROR = ['code' => '100011', 'msg' => 'Shipping cost calculation failed. Please double check and try again later.'];
    public const ORDER_CREATE_ERROR = ['code' => '99', 'msg' => 'Order create failed. Please double check and try again later.'];
    public const BULK_ORDER_CREATE_ERROR = ['code' => '99', 'msg' => 'Bulk Order create failed. Please double check and try again later.'];
    // 4.5接口 创建订单失败：商品不存在或者商品被禁用
    public const BULK_ORDER_CREATE_ERROR_FOR_COMMODITY_EMPTY = ['code' => '99', 'msg' => 'Bulk order creation failed: Product does not exist or is disabled. Please try again later.'];
    public const ORDER_INFO_GET_FAILED = ['code' => '99', 'msg' => 'Order not found. Please double check.'];
    public const ORDER_NOT_FOUND = ['code' => '99', 'msg' => 'Order not found. Please double check.'];
    public const OUTBOUND_ORDER_FEE_NOT_FOUND = ['code' => '100012', 'msg' => 'Order not found. Please double check.'];
    public const OUTBOUND_ORDER_FEE_ERROR = ['code' => '100013', 'msg' => 'Shipping cost obtain failed. Please double check and try again later.'];
    public const ORDER_TRACKING_ERROR = ['code' => '100014', 'msg' => 'Order tracking info failed.'];
    public const NOT_FOUND_TOKEN = ['code' => '100015', 'msg' => 'Authorization failed. Please check your credentials.'];
    public const UNAUTHORIZED_TEMU_USER = ['code' => '100016', 'msg' => 'Authorization failed. Please check your credentials.'];
    public const WRONG_CUSTOM_CODE = ['code' => '100017', 'msg' => 'Authorization failed. Please check your credentials.'];
    public const AUTH_FAILED = ['code' => '100018', 'msg' => 'Authorization failed. Please check your credentials.'];
    public const ORDER_ALREADY_CANCELED = ['code' => '100019', 'msg' => 'Order cancel failed. Order already canceled.'];
    public const UN_SUPPORT_COMMODITY = ['code' => '100019', 'msg' => 'The selected PRODUCT is not supported. Please double check.'];
    public const USER_DISABLED_OR_OVERDUE = ['code' => '100023', 'msg' => 'The user is not available in the system. Please contact your sales or customer service directly.'];
    public const UN_SUPPORT_LABEL_IMAGE_TYPE = ['code' => '100024', 'msg' => 'The LABEL IMAGE TYPE is not supported. Only PDF / PNG is supported.'];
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
