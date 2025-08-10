<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\Temu\TemuQueryReturnOrder;
use App\ReturnOrder;
use App\Services\Business\ThirdpartyLogicServices\Repository\Abstract\InternalService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\ReturnOrderService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Abstract\TemuService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;

class TemuQueryReturnOrderService extends TemuService
{
    public static array $rules = [
        'cw_provider_code' => 'required|string',
        'cw_provider_name' => 'required|string',
        'cw_custom_code' => 'required|string',
        'cw_app_key' => 'nullable|string',
        'cw_access_token' => 'required|string',
        'platform' => 'required|string',
        'return_order_no' => 'required|string', // 退货单号
        'cw_warehouse_code' => 'nullable|string', // 仓库编码证仓的实际仓库代码，多个 CW 不同仓，或商家设置的默认退货地址关联的仓有多个时，该值为空
        'logistics_provider_name' => 'required|string', // 物流商名称
        'waybill_sn' => 'required|string', // 运单号
        'auxiliary_waybill_sn_list' => 'nullable|array',
        'recipient_address' => 'required|array',
        'return_goods_list' => 'required|array',
        'package_info' => 'nullable|array',
        'user_id' => 'required|numeric',
    ];


    /**
     * 保存 Temu 退货入库单
     * @param array $preData
     * @return TemuQueryReturnOrder
     */
    public static function store(array $preData): TemuQueryReturnOrder
    {
        $preData = Helper::arrayKeyToSnake($preData);

        $rules = self::getValidateRules(self::$rules);
        $data = validator($preData, $rules)->validate();

        $returnOrder = new TemuQueryReturnOrder($data);
        $returnOrder->save();

        return $returnOrder;
    }

    /**
     * 更新 Temu 退货入库单
     * @param TemuQueryReturnOrder $old
     * @param array $preData
     * @return TemuQueryReturnOrder
     */
    public static function update(TemuQueryReturnOrder $old, array $preData): TemuQueryReturnOrder
    {
        $preData = Helper::arrayKeyToSnake($preData);

        $old->update($preData);
        $old->state = TemuQueryReturnOrder::STATE_DRAFT;
        $old->save();

        return $old;
    }


    /**
     * 保存系统内部退货入库单
     * @param TemuQueryReturnOrder $model
     * @throws LogicException
     */
    public function storeReturnOrder(TemuQueryReturnOrder $model): void
    {
        $orderData = [
            'ref_no' => $model->return_order_no,
            'shipping_channel_key' => $model->logistics_provider_name,      // TODO: 看后面是否需要做转换
            'remark' => 'temu' . $model->return_order_no,
            'tracking_no' => $model->waybill_sn,
        ];
        // 退单基础数据 TODO: 退货可能不指定仓库，如果指定仓库，就使用指定的仓库
        if ($model->cw_warehouse_code) {
            $orderData['warehouse_id'] = TemuTools::getWarehouse($model->cw_warehouse_code)->id;
        }
        $orderData['user_id'] = $model->user_id;
        // 退件地址
        $orderData['address'] = [
            'country' => $model->recipient_address['region1ShortName'],
            'state' => $model->recipient_address['region2Name'],
            'city' => $model->recipient_address['region3Name'],
            'postal_code' => $model->recipient_address['postCode'],
            'contact_name' => $model->recipient_address['name'],
            'phone' => $model->recipient_address['mobile'],
            'email' => $model->recipient_address['email'],
            'street1' => $model->recipient_address['addressLine1'],
            'street2' => $model->recipient_address['addressLine2'],
        ];
        // 退货商品
        $skus = collect($model->return_goods_list)->pluck('productCode');

        // TODO:只查询小包商品??
        $skuMap = Commodity::whereIn('SKU', $skus)->where('user_id', $model->user_id)->get()->keyBy('SKU')->toArray();

        $orderData['items'] = collect($model->return_goods_list)->map(function ($item) use ($skuMap) {
            return [
                'key' => $skuMap[$item['productCode']]['id'],
                'count' => $item['productNum'],
            ];
        })->toArray();

        /** @var ReturnOrderService $service */
        $service = InternalService::getService(InternalService::TYPE_RETURN_ORDER);
        $returnOrder = $service::store($orderData);
        $model->return_orderable_type = get_class($returnOrder);
        $model->return_orderable_id = $returnOrder->id;
        $model->save();
    }
}
