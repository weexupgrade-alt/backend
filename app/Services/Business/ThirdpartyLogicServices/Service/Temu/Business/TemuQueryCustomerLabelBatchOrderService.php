<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business;

use App\Helper;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Abstract\TemuService;

class TemuQueryCustomerLabelBatchOrderService extends TemuService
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
     * @return TemuQueryCustomerLabelBatchOrder
     */
    public static function store($preData): TemuQueryCustomerLabelBatchOrder
    {
        $preData = Helper::arrayKeyToSnake($preData);

        $rules = self::getValidateRules(self::$rules);
        $validatedData = validator($preData, $rules)->validate();
        $data = self::fixTrackingNumber($validatedData);
        $batchOrder = new TemuQueryCustomerLabelBatchOrder($data);
        $batchOrder->save();

        foreach ($data['split_order_list'] as $order) {
            $orderData['split_order_list'] = $order;
            $orderData['batch_order_no'] = $batchOrder->batch_order_no;
            $orderData['bulk_batch_id'] = $batchOrder->id;
            $orderData['user_id'] = $batchOrder->user_id;
            $orderList = new TemuQueryCustomerLabelBatchOrderList($orderData);
            $orderList->save();
        }
        return $batchOrder;
    }

    /**
     * @desc 修复tracking number && 多记录一份origin_tracking_number
     * @param $validatedData
     * @return array
     */
    public static function fixTrackingNumber($validatedData): array
    {
        $validatedData['origin_tracking_number'] = $validatedData['tracking_number'];
        // temu传过来的FedEx Ground Economy全部是以62开头 tracking number 需要加上92
        // temu传过来的FedEx Ground Economy发生变更不需要加92
        // if (strtolower($validatedData['carrier_service']) == strtolower('FedEx Ground Economy') && !starts_with($validatedData['tracking_number'], '92')) {
        //     $validatedData['tracking_number'] = '92' . $validatedData['tracking_number'];
        // }
        return $validatedData;
    }
}
