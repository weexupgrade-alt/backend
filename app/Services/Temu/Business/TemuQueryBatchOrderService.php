<?php

namespace App\Services\Temu\Business;

use App\Helper;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Services\Temu\Abstract\TemuService;
use App\Services\Temu\Tools\TemuTools;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TemuQueryBatchOrderService extends TemuService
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
        'logistics_product_list' => 'required|array',
        'batch_order_no' => 'required|string',
        'estimated_delivery_time' => 'nullable|numeric',
        'estimated_shipping_time' => 'nullable|numeric',
        'create_order_ts' => 'nullable|numeric',
        'order_list' => 'required|array',
        'split_order_list' => 'required|array',
        'split_order_list.*.*.*.orderSn' => 'required|string',
        'split_order_list.*.*.*.cwSkuCode' => 'required|alpha_dash',
        'split_order_list.*.*.*.qty' => 'required|numeric',
        'consignee' => 'required|array',
        'consignee.receiptName' => 'required|string',
        'consignee.regionCode' => 'required|string',
        'consignee.stateName' => 'required|string',
        'consignee.cityName' => 'required|string',
        'consignee.district' => 'nullable|string',
        'consignee.addressLine1' => 'required|string',
        'consignee.addressLine2' => 'nullable|string',
        'consignee.postCode' => 'required|alpha_num',
        'consignee.houseNo' => 'nullable|alpha_num',
        'consignee.mobile' => 'nullable',
        'consignee.email' => 'nullable|email',
    ];

    /**
     * 创建抽象层批单和拆单数据
     * @param array $preData
     * @return TemuQueryBatchOrder
     */
    public static function store(array $preData): TemuQueryBatchOrder
    {
        $preData = Helper::arrayKeyToSnake($preData);

        $rules = self::getValidateRules(self::$rules);
        $data = validator($preData, $rules)->validate();

        $batchOrder = new TemuQueryBatchOrder($data);
        $batchOrder->save();

        foreach ($data['split_order_list'] as $order) {
            $orderData['split_order_list'] = Helper::arrayKeyToSnake($order);
            $orderData['batch_order_no'] = $batchOrder->batch_order_no;
            $orderData['batch_id'] = $batchOrder->id;
            $orderData['user_id'] = $batchOrder->user_id;
            $orderList = new TemuQueryBatchOrderList($orderData);
            $orderList->save();
        }
        return $batchOrder;
    }
}
