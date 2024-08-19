<?php

namespace App\Services\Temu\Business;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\OutboundOrder;
use App\Services\Internal\Abstract\InternalService;
use App\Services\Internal\Business\OutboundOrderService;
use App\Services\Temu\Abstract\TemuService;
use App\Services\Temu\Tools\TemuTools;
use EasyWeChat\Kernel\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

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
            'ref_no' => $batchOrder->cw_custom_code,
            'shop_name' => '',
            'package_type' => '',
            'shipping_channel_key' => $shippingChannelKey,
            'is_sigcon' => false,
            'remark' => 'Temu小包出库单' . $model->batch_order_no,
            'sku_info' => '',
            // 'tracking_no' => rand(0, 99999999), // TODO 测试需要，一般都是自动获取
            'items' => [],
        ];

        $consignee = $batchOrder->consignee;
        $data['address'] = [
            'country' => $consignee['regionCode'],
            'contact_name' => $consignee['receiptName'],
            'phone' => $consignee['mobile'],
            'street1' => $consignee['addressLine1'],
            'street2' => $consignee['addressLine2'],
            'street3' => $consignee['houseNo'],
            'city' => $consignee['cityName'],
            'state' => $consignee['stateName'],
            'postal_code' => $consignee['postCode'],
            'email' => $consignee['email']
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
            $commodity = Commodity::where(['SKU' => $sku, 'user_id' => $model->user_id, 'data_type' => 'commodity'])->first(); // 只找小包产品
            if (!$commodity) {
                throw new LogicException('产品ID不存在', 99);
            }
            $data['items'][] = [
                'key' => $commodity->id,
                'count' => $item['qty']
            ];
        }

        /** @var OutboundOrderService $service */
        $service = InternalService::getService(OutboundOrder::class);
        $outboundOrder = $service::store($data);
        $model->outbound_order_id = $outboundOrder->id;
        $model->save();
    }
}
