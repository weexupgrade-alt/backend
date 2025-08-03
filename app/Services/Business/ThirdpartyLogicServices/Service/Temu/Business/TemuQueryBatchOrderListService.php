<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business;

use App\Commodity;
use App\Helper;
use App\Exceptions\LogicException;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Repository\Abstract\InternalService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\OutboundOrderService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Abstract\TemuService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;

// @codingStandardsIgnoreStart
class TemuQueryBatchOrderListService extends TemuService
{
    /**
     * @desc 构建系统内小包出库单数据
     * @param TemuQueryBatchOrderList $model
     * @return void
     * @throws LogicException
     */
    public function storeOutboundOrder(TemuQueryBatchOrderList $model): void
    {
        $batchOrder = $model->batchOrder;

        $shippingChannelKey = $batchOrder->logistics_product;
        $data = [
            'user_id' => $model->user_id,
            'warehouse_id' => TemuTools::getWarehouse($batchOrder->cw_warehouse_code)->id,
            'ref_no' => 'temu' . $batchOrder->batch_order_no,
            'shop_name' => '',
            'package_type' => '',
            'shipping_channel_key' => $shippingChannelKey,
            'is_sigcon' => false,
            'remark' => 'Temu小包出库单' . $model->batch_order_no,
            // 'tracking_no' => rand(0, 99999999), // TODO 测试需要，一般都是自动获取
            'items' => [],
        ];

        $consignee = $batchOrder->consignee;
        $data['address'] = [
            'country' => $consignee['regionCode'],
            'contact_name' => $consignee['receiptName'],
            'phone' => $consignee['mobile'] ?? '',
            'street1' => $consignee['addressLine1'],
            'street2' => $consignee['addressLine2'] ?? '',
            'street3' => $consignee['houseNo'] ?? '',
            'city' => $consignee['cityName'],
            'state' => $consignee['stateName'],
            'postal_code' => $consignee['postCode'],
            'email' => $consignee['email'] ?? '',
        ];

        $items = collect($model->split_order_list)->collapse()->groupBy('cwSkuCode')->map(function ($items) {
            return $items->reduce(function ($carry, $item) {
                if ($carry) {
                    $item['qty'] += $carry['qty'];
                }
                return $item;
            });
        });

        foreach ($items->toArray() as $sku => $item) {
            $commodity = Commodity::where(['SKU' => $sku, 'user_id' => $model->user_id])->first(); // 只找小包产品
            if (!$commodity) {
                throw new LogicException(Helper::trans('temu-query-batch-order-list.store-outbound-order.product-not-exist'), 99);
            }
            $data['items'][] = [
                'key' => $commodity->id,
                'count' => $item['qty']
            ];
        }

        /** @var OutboundOrderService $service */
        $service = InternalService::getService(InternalService::TYPE_OUTBOUNT_ORDER);
        $outboundOrder = $service::store($data);
        $model->outbound_order_id = $outboundOrder->id;
        $model->save();
    }
}
// @codingStandardsIgnoreEnd
