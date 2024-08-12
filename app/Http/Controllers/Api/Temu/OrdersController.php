<?php

namespace App\Http\Controllers\Api\Temu;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\WarehouseBindChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Temu\Abstract\TemuService;
use App\Services\Temu\Business\TemuQueryBatchOrderService;
use App\ShippingChannel;
use App\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
        $preData = $request->all();
        $preData['user_id'] = auth()->id();

        // 重复下单检测是否已经创建过订单 如果创建过则返回订单号 保证幂等性
        $batchOrder = TemuQueryBatchOrder::where('batch_order_no', $preData['batchOrderNo'])->first();
        if ($batchOrder) {
            return [
                'errorCode' => 0,
                'result' => [
                    'batchOrderNo' => $batchOrder->batch_order_no,
                    'orderStatus' => $batchOrder->status
                ],
                'serverTime' => time(),
                'success' => true
            ];
        }
        // 业务逻辑
        $orderList = collect($preData['orderList'])->groupBy('orderSn')->toArray();
        // 拆单
        $splitOrder = $this->splitLogic($orderList, $preData['consignee']);
        // chunk 后的数据又包了一层
        $preData['splitOrder'] = $splitOrder[0];

        DB::beginTransaction();
        try {
            /** @var TemuQueryBatchOrderService $service */
            $service = TemuService::getService(TemuQueryBatchOrder::class);
            $batchOrder = $service::store($preData);
            $batchOrder->runEvent('accept');
            return [
                'errorCode' => 0,
                'result' => [
                    'batchOrderNo' => $batchOrder->batch_order_no,
                    'orderStatus' => $batchOrder->status
                ],
                'serverTime' => time(),
                'success' => true
            ];
            DB::commit();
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
        $temuOrderList = new TemuQueryBatchOrderList([
        'outbound_order_id' => $order->id,
        'split_order_list' => collect($splitOrderList)->collapse()->toJson()
        ]);
        // 保存关联表数据
        $this->temuQueryBatchOrder->orderList()->save($temuOrderList);
    }
}
