<?php

namespace App\Services\Temu\Business;

use App\Helper;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Services\Temu\Abstract\TemuService;

class TemuQueryBulkBatchOrderService extends TemuService
{
    public static array $rules = [
        'cw_provider_code' => 'required|string',
        'cw_provider_name' => 'required|string',
        'cw_custom_code' => 'required|string',
        'user_id' => 'required|numeric',
        'platform' => 'required|string',
        'cw_warehouse_code' => 'nullable|string',
        'cw_warehouse_name' => 'nullable|string',
        'cw_app_key' => 'nullable|string',
        'cw_access_token' => 'nullable|string',
        'cw_warehouse_region_code' => 'nullable|string',
        'logistics_product_list' => 'nullable|array',
        'batch_order_no' => 'required|string',
        'estimated_delivery_time' => 'nullable|numeric',
        'estimated_shipping_time' => 'nullable|numeric',
        'carrier_name' => 'required|string',
        'tracking_number' => 'required|string',
        'shipping_label' => 'required|string',
        'img_type' => 'required|string',
        'img_rotate_degree' => 'nullable|numeric',
        'carrier_service' => 'nullable|string',
        'create_order_ts' => 'nullable|numeric',
        'order_list' => 'required|array',
        'split_order_list' => 'required|array',
        'split_order_list.*.*.*.orderSn' => 'required|string',
        'split_order_list.*.*.*.cwSkuCode' => 'required|alpha_dash',
        'split_order_list.*.*.*.qty' => 'required|numeric',
    ];


    /**
     * @desc 保存大宗抽象层订单数据
     * @param $preData
     * @return TemuQueryBulkBatchOrder
     */
    public static function store($preData): TemuQueryBulkBatchOrder
    {
        $preData = Helper::arrayKeyToSnake($preData);

        $rules = self::getValidateRules(self::$rules);
        $data = validator($preData, $rules)->validate();

        $batchOrder = new TemuQueryBulkBatchOrder($data);
        $batchOrder->save();

        foreach ($data['split_order_list'] as $order) {
            $orderData['split_order_list'] = $order;
            $orderData['batch_order_no'] = $batchOrder->batch_order_no;
            $orderData['bulk_batch_id'] = $batchOrder->id;
            $orderData['user_id'] = $batchOrder->user_id;
            $orderList = new TemuQueryBulkBatchOrderList($orderData);
            $orderList->save();
        }
        return $batchOrder;
    }
}
