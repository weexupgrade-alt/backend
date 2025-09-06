<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business;

use App\Commodity;
use App\Helper;
use App\Exceptions\LogicException;
use App\Http\Controllers\Api\Temu\TemuController;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Repository\Abstract\InternalService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\CustomerLabelOrderService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Abstract\TemuService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;

class TemuQueryCustomerLabelBatchOrderListService extends TemuService
{
    /**
     * 保存大宗出库单的订单
     * @param TemuQueryCustomerLabelBatchOrderList $model
     * @throws LogicException|\ImagickException
     */
    public static function storeBulkOutboundOrder(TemuQueryCustomerLabelBatchOrderList $model): void
    {
        $batchOrder = $model->bulkBatchOrder;

        $warehouseId = TemuTools::getWarehouse($batchOrder->cw_warehouse_code)->id;
        $type = OutboundOrder::TYPE_CUSTOMER_LABEL;
        $isTransport = false;
        $userId = $model->user_id;
        $refNo = $model->batch_order_no;        // 参考号非必填，这里写temu的批单号
        $deliveries = [
            'reference_1' => 'temu_bulk' . $model->batch_order_no,
        ];
        $splitOrderList = $model->split_order_list;
        // 查询所有大宗商品
        $bulkCommoditiesSkuMap = Commodity::whereIn('SKU', collect($splitOrderList)->collapse()->pluck('cwSkuCode'))->where(['user_id' => $userId])->get()->keyBy('SKU');

        $items = collect($splitOrderList)->collapse()->groupBy('cwSkuCode')->map(function ($items) {
            return $items->reduce(function ($carry, $item) {
                if ($carry) {
                    $item['qty'] += $carry['qty'];
                }
                return $item;
            });
        })->map(function ($item, $sku) use ($bulkCommoditiesSkuMap) {
            $bulkCommodity = $bulkCommoditiesSkuMap->get($sku);
            return [
                'id' => $bulkCommodity->id,
                'count' => $item['qty'],
            ];
        });

        // 这里处理一下图片旋转角度的问题
        $imgRotateDegree = $batchOrder->img_rotate_degree ?? 0;
        // 图片类型只支持pdf和png
        $imgType = strtolower($batchOrder->img_type);
        if (!in_array($imgType, ['pdf', 'png'])) {
            throw new LogicException(Helper::trans("exceptions.common.message", ['message' => TemuController::UN_SUPPORT_LABEL_IMAGE_TYPE['msg']]), TemuController::UN_SUPPORT_LABEL_IMAGE_TYPE['code']);
        }
        $labelImageBase64 = TemuTools::getRotateLabel(
            $batchOrder->img_type,
            $imgRotateDegree,
            $batchOrder->shipping_label
        );

        $boxes = [
            [
                "_id" => $model->batch_order_no,
                'items' => $items->values()->toArray(),
                'label_image_base64' => $labelImageBase64,
                'tracking_no' => $batchOrder->tracking_number,
            ]
        ];

        // 构造存储数据
        $data = [
            'warehouse_id' => $warehouseId,
            'order_type' => $type,
            'is_transport' => $isTransport,
            'user_id' => $userId,
            'ref_no' => $refNo,
            'deliveries' => $deliveries,
            'boxes' => $boxes
        ];

        /** @var CustomerLabelOrderService $service */
        $service = InternalService::getService(InternalService::TYPE_CUSTOMER_LABEL);
        $bulkOrder = $service::store($data);
        $model->bulk_outbound_order_id = $bulkOrder->id;
        $model->save();
    }
}
