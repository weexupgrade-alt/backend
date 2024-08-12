<?php

namespace App\Http\Controllers\Api\Temu;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Services\Temu\Abstract\TemuService;
use App\Services\Temu\Business\TemuQueryBulkBatchOrderService;
use App\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BulkOrdersController extends TemuController
{
    private TemuQueryBulkBatchOrder $temuQueryBulkBatchOrder;


    public function orderCreateWithLabel(Request $request)
    {
        $preData = $request->all();
        $preData['user_id'] = auth()->id();

        // 重复下单检测是否已经创建过订单 如果创建过则返回订单号 保证幂等性
        $bulkBatchOrder = TemuQueryBulkBatchOrder::where('batch_order_no', $preData['batchOrderNo'])->first();
        if ($bulkBatchOrder) {
            return [
                'errorCode' => 0,
                'result' => [
                    'batchOrderNo' => $bulkBatchOrder->batch_order_no,
                    'orderStatus' => $bulkBatchOrder->status
                ],
                'serverTime' => time(),
                'success' => true
            ];
        }

        // 业务逻辑
        $orderList = collect($preData['orderList'])->groupBy('orderSn')->toArray();
        // 整理数据结构一致
        $splitOrder = $this->arrangeOrderList($orderList);
        // chunk 后的数据又包了一层
        $preData['splitOrder'] = $splitOrder[0];

        try {
            DB::beginTransaction();
            /** @var TemuQueryBulkBatchOrderService $service */
            $service = TemuService::getService(TemuQueryBulkBatchOrder::class);
            $bulkBatchOrder = $service->store($preData);
            $bulkBatchOrder->runEvent('accept');
            DB::commit();
            return [
                'errorCode' => 0,
                'result' => [
                    'batchOrderNo' => $bulkBatchOrder->batch_order_no,
                    'orderStatus' => $bulkBatchOrder->status
                ],
                'serverTime' => time(),
                'success' => true
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            $message = $e->getMessage();
            if ($e instanceof ValidationException) {
                $message = $e->validator->errors()->first();
            }
            return [
                'errorCode' => 99,
                'errorMsg' => $message,
                'serverTime' => time(),
                'success' => false,
                'result' => [
                    'batchOrderNo' => $preData['batchOrderNo'],
                    'orderStatus' => 99
                ]
            ];
        }
    }

    /**
     * @desc   创建大宗出库订单
     * @param  array  $splitOrderList
     * @param  array  $preData
     * @return void
     * @throws LogicException
     */
    private function createBulkOutboundOrder(array $splitOrderList, array $preData)
    {
        $warehouseId = Warehouse::where('code', $preData['cwWarehouseCode'])->value('id');
        $type = BulkOutboundOrder::TYPE_CUSTOMER_LABEL;
        $isTransport = false;
        $billThirdParty = [];// TODO 确认字段含义
        $refNo = '';        // TODO 确认字段含义
        $deliveries = [
            'reference_1' => 'temu_bulk' . $preData['batchOrderNo'],
        ];

        // 查询所有大宗商品
        $bulkCommoditiesSkuMap = BulkCommodity::whereIn('SKU', collect($splitOrderList)->collapse()->pluck('cwSkuCode'))->where(['user_id' => $preData['userId']])->get()->keyBy('SKU');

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

        $boxes = [
            [
                "_id" => $preData['batchOrderNo'],
                'items' => $items->values()->toArray(),
                'label_image_base64' => $preData['shippingLabel'],
                'tracking_no' => $preData['trackingNumber'],
            ]
        ];


        if (!in_array($type, BulkOutboundOrder::supportOrderTypes())) {
            throw new LogicException("Unknown order type.");
        }

        $order = new BulkOutboundOrder();
        $order->setBillThirdPartyInOrder($billThirdParty);

        $order->is_transport = $isTransport;
        if ($isTransport) {
            $order->transport_meta = $deliveries;
        }
        $order->warehouse_id = $warehouseId;
        $order->user_id = $preData['userId'];
        $order->type = $type;
        $order->ref_no = $refNo;
        $order->save();
        // 保存拆包后的订单列表
        $this->createTemuBulkOrderList($order, $splitOrderList);
        $order->createCustomerLabelOrderFromData($boxes, null, $deliveries);
    }


    /**
     * @desc   保存大宗出库单的订单
     *         保存关联表数据
     *         temu_query_bulk_order_lists
     *         batch_outbound_orders
     * @param  BulkOutboundOrder  $order
     * @param  array  $splitOrderList
     * @return void
     */
    private function createTemuBulkOrderList(BulkOutboundOrder $order, array $splitOrderList): void
    {
        $temuBulkOrderList = new TemuQueryBulkBatchOrderList([
            'bulk_outbound_order_id' => $order->id,
            'split_order_list' => collect($splitOrderList)->collapse()->toJson()
        ]);
        // 保存关联表数据
        $this->temuQueryBulkBatchOrder->bulkOrderList()->save($temuBulkOrderList);
    }
}
