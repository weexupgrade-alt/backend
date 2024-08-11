<?php

namespace App\Http\Controllers\Api\Temu;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Models\Temu\TemuQueryBulkOrderLists;
use App\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BulkOrdersController extends TemuController
{
    private TemuQueryBulkBatchOrder $temuQueryBulkBatchOrder;


    public function orderCreateWithLabel(Request $request)
    {
        $preData = $this->preRequest($request);

        // 重复下单检测是否已经创建过订单 如果创建过则返回订单号 保证幂等性
        $exists = TemuQueryBulkBatchOrder::where('batch_order_no', $preData['batchOrderNo'])->exists();
        if ($exists) {
            return [
                'errorCode' => 0,
                'result' => [
                    'batchOrderNo' => $preData['batchOrderNo'],
                    'orderStatus' => 10
                ],
                'serverTime' => time(),
                'success' => true
            ];
        }

        // 业务逻辑
        $orderList = collect($preData['orderList'])->groupBy('orderSn')->toArray();
        // 整理数据结构一致
        $splitOrder = $this->arrangeOrderList($orderList);

        try {
            $this->savaBulkData($splitOrder, $preData);
            return [
                'errorCode' => 0,
                'result' => [
                    'batchOrderNo' => $preData['batchOrderNo'],
                    'orderStatus' => 10
                ],
                'serverTime' => time(),
                'success' => true
            ];
        } catch (\Exception $e) {
            return [
                'errorCode' => 99,
                'errorMsg' => $e->getMessage(),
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
     * @desc   预处理请求数据
     * @param  Request  $request
     * @return array
     */
    private function preRequest(Request $request): array
    {
        $cwCustomCode = $request->json('cwCustomCode');                           // 仓储系统客户编码
        $cwProviderCode = $request->json('cwProviderCode');                       // 仓储系统提供商编码
        $cwProviderName = $request->json('cwProviderName');                       // 仓储系统提供商名称
        $batchOrderNo = $request->json('batchOrderNo');                           // 批次订单号
        $orderList = $request->json('orderList');                                 // 订单列表
        $createOrderTs = $request->json('createOrderTs');                         // 创建订单时间
        $cwAccessToken = $request->json('cwAccessToken');                         // 仓储系统访问令牌
        $cwWarehouseCode = $request->json('cwWarehouseCode');                     // 仓库编码
        $cwWarehouseRegionCode = $request->json('cwWarehouseRegionCode');         // 仓库区域编码
        $logisticsProduct = $request->json('logisticsProductList')[0] ?? null;    // 物流产品列表
        $platform = $request->json('platform');                                   // 平台
        $sign = $request->json('sign');                                           // 签名
        $carrierName = $request->json('carrier_name');                            // 物流商品牌      // TODO: 这些带下划线的字段，文档中示例和描述不一致，需要确认
        $carrierService = $request->json('carrier_service');                      // 物流服务
        $trackingNumber = $request->json('tracking_number');                      // 物流单号(追踪号)
        $shippingLabel = $request->json('shipping_label');                        // 物流label
        $imgType = $request->json('img_type');                                    // 图片类型
        $imgRotateDegree = $request->json('img_rotate_degree');                   // 图片旋转角度
        $userId = auth()->id() ?? 80000;

        return compact(
            'batchOrderNo',
            'orderList',
            'createOrderTs',
            'cwAccessToken',
            'cwCustomCode',
            'cwProviderCode',
            'cwProviderName',
            'cwWarehouseCode',
            'cwWarehouseRegionCode',
            'logisticsProduct',
            'platform',
            'sign',
            'carrierName',
            'carrierService',
            'trackingNumber',
            'shippingLabel',
            'imgType',
            'imgRotateDegree',
            'userId'
        );
    }


    /**
     * @desc   创建大宗批单数据
     * @param  array  $splitOrder
     * @param  array  $preData
     * @return void
     * @throws LogicException
     */
    private function savaBulkData(array $splitOrder, array $preData): void
    {
        DB::beginTransaction();
        try {
            $this->createTemuQueryBulkBatchOrder($preData);
            // 这里只会有一个单 为了兼容数据结构
            foreach ($splitOrder as $splitOrderList) {
                $this->createBulkOutboundOrder($splitOrderList, $preData);
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw new LogicException($e->getMessage());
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
        $temuBulkOrderList = new TemuQueryBulkOrderLists([
            'bulk_outbound_order_id' => $order->id,
            'split_order_list' => collect($splitOrderList)->collapse()->toJson()
        ]);
        // 保存关联表数据
        $this->temuQueryBulkBatchOrder->bulkOrderList()->save($temuBulkOrderList);
    }



    /**
     * @desc   记录Temu大宗批次订单信息
     *         temu_query_bulk_batch_orders
     * @param  array  $preData
     * @return void
     */
    private function createTemuQueryBulkBatchOrder(array $preData): void
    {
        // 转换数组为下划线命名
        $preData = $this->arrayKeyToSnake($preData);
        $save = TemuQueryBulkBatchOrder::create($preData);
        $this->temuQueryBulkBatchOrder = $save;
    }
}
