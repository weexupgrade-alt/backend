<?php

namespace App\Http\Controllers\Api\Temu;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryOrderLists;
use App\Models\WarehouseBindChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\ShippingChannel;
use App\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrdersController extends TemuController
{
    private TemuQueryBatchOrder $temuQueryBatchOrder;


    // TODO: 和系统内的进行对应
    // 接单状态枚举
    public const ORDER_STATUS = [
        10 => '接单成功',
        20 => '组波成功',
        30 => '拣货完成',
        40 => '打包完成',
        50 => '发货完成',
        55 => '订单取消接单成功（异步）',
        60 => '订单取消成功',
        70 => '订单取消失败',
        99 => '订单异常（带原因）'
    ];

    /**
     * @desc   4.1 下单接口 不带面单
     * bg.certified.warehouse.order.create
     * @param  Request  $request
     * @return array
     */
    public function orderCreate(Request $request)
    {
        $preData = $this->preRequest($request);

        // 重复下单检测是否已经创建过订单 如果创建过则返回订单号 保证幂等性
        $exists = TemuQueryBatchOrder::where('batch_order_no', $preData['batchOrderNo'])->exists();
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
        // 拆单
        $splitOrder = $this->splitLogic($orderList, $preData['consignee']);

        try {
            $this->savaData($splitOrder, $preData);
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
     * @desc 预处理请求
     * @param  Request  $request
     * @return array
     */
    private function preRequest(Request $request): array
    {
        $cwProviderCode = $request->json('cwProviderCode');
        $cwProviderName = $request->json('cwProviderName');
        $cwCustomCode = $request->json('cwCustomCode');
        $cwAppKey = $request->json('cwAppKey');
        $cwAccessToken = $request->json('cwAccessToken');
        $platform = $request->json('platform');
        $cwWarehouseCode = $request->json('cwWarehouseCode');
        $cwWarehouseName = $request->json('cwWarehouseName');
        $cwWarehouseRegionCode = $request->json('cwWarehouseRegionCode');
        $logisticsProduct = ($request->json('logisticsProductList'))[0];
        $batchOrderNo = $request->json('batchOrderNo');
        $estimatedDeliveryTime = $request->json('estimatedDeliveryTime');
        $estimatedShippingTime = $request->json('estimatedShippingTime');
        $orderList = $request->json('orderList');
        $consignee = $request->json('consignee');
        $userId = auth()->id() ?? 80000;

        return compact(
            'cwProviderCode',
            'cwProviderName',
            'cwCustomCode',
            'cwAppKey',
            'cwAccessToken',
            'platform',
            'cwWarehouseCode',
            'cwWarehouseName',
            'cwWarehouseRegionCode',
            'logisticsProduct',
            'batchOrderNo',
            'estimatedDeliveryTime',
            'estimatedShippingTime',
            'orderList',
            'consignee',
            'userId'
        );
    }



    /**
     * @desc   写库操作
     * @param  array  $splitOrder
     * @param  array  $preData
     * @return void
     * @throws LogicException
     */
    private function savaData(array $splitOrder, array $preData)
    {
        DB::beginTransaction();
        try {
            $this->createTemuQueryBatchOrder($preData);
            foreach ($splitOrder as $splitOrderList) {
                $this->createOutboundOrder($splitOrderList, $preData);
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw new LogicException($e->getMessage());
        }
    }


    /**
     * @desc   记录Temu批次订单信息
     *         temu_query_batch_orders
     * @param  array  $preData
     * @return void
     */
    private function createTemuQueryBatchOrder(array $preData)
    {
        // 转换数组为下划线命名
        $preData = $this->arrayKeyToSnake($preData);
        $save = TemuQueryBatchOrder::create($preData);
        $this->temuQueryBatchOrder = $save;
    }

    /**
     * @desc   创建出库订单
     * @param  array  $splitOrderList
     * @param  array  $preData
     * @return void
     * @throws LogicException
     */
    private function createOutboundOrder(array $splitOrderList, array $preData)
    {
        $shippingChannelKey = $preData['logisticsProduct'];
        $userId = $preData['userId'];
        $warehouseId = Warehouse::where('code', $preData['cwWarehouseCode'])->value('id');
        $batchNo = $preData['batchOrderNo'];
        $orderType = OutboundOrder::TYPE_OUTBOUND_ORDER;
        $orderData = [
            'ref_no' => $preData['cwCustomCode'],
            'shop_name' => '',
            'package_type' => '',
            'shipping_channel_key' => $shippingChannelKey,
            'is_sigcon' => false,
            'remark' => 'Temu小包出库单' . $batchNo,
            'sku_info' => '',
            'tracking_no' => rand(0, 99999999), // TODO 测试需要，一般都是自动获取
        ];

        $consignee = $preData['consignee'];
        $addressData = [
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
        $shippingChannel = ShippingChannel::get(
            $shippingChannelKey,
            $userId,
            $warehouseId,
            true
        );

        if (!$shippingChannel) {
            throw new LogicException('渠道不存在', 99);
        }

        // 校验仓库是否可用该渠道
        WarehouseBindChannel::checkWarehouseBindChannelValid($warehouseId, $shippingChannel->getAttribute('key'));

        $shippingChannelMeta = $shippingChannel->getSigconPrice()
            ? ['service' => $orderData['is_sigcon'] ? ShippingChannel::SERVICE_SIGCON : ShippingChannel::SERVICE_DELCON]
            : null;

        $shippingChannel->validateMeta($shippingChannelMeta);

        $orderData = array_merge($orderData, [
            'warehouse_id' => $warehouseId,
            'shipping_channel_meta' => $shippingChannelMeta,
            'order_type' => $orderType,
            'is_package' => !empty($orderData['package_type'])
        ]);

        $order = new OutboundOrder($orderData);
        $order->user_id = $userId;
        $order->save();

        // 保存拆包后的订单列表
        $this->createTemuOrderList($order, $splitOrderList);

        $address = new OrderAddress($addressData);
        $order->shipTo()->save($address);

        $items = collect($splitOrderList)->collapse()->groupBy('cwSkuCode')->map(function ($items) {
            return $items->reduce(function ($carry, $item) {
                if ($carry) {
                    $item['qty'] += $carry['qty'];
                }
                return $item;
            });
        });


        foreach ($items->toArray() as $sku => $item) {
            $commodity = Commodity::where(['SKU' => $sku, 'user_id' => $userId, 'data_type' => 'commodity'])->first(); // 只找小包产品
            if (!$commodity) {
                throw new LogicException('产品ID不存在', 99);
            }
            $orderItem = new OrderItem();
            $orderItem->commodity_id = $commodity->id;
            $orderItem->count = $item['qty'];
            $order->items()->save($orderItem);
        }
    }

    /**
     * @desc   保存拆包后的订单列表
     *         保存关联表数据 temu_batch_orders outbound_orders
     * @param  OutboundOrder  $order
     * @param  array  $splitOrderList
     * @return void
     */
    private function createTemuOrderList(OutboundOrder $order, array $splitOrderList): void
    {
        $temuOrderList = new TemuQueryOrderLists([
            'outbound_order_id' => $order->id,
            'split_order_list' => collect($splitOrderList)->collapse()->toJson()
        ]);
        // 保存关联表数据
        $this->temuQueryBatchOrder->orderList()->save($temuOrderList);
    }
}
