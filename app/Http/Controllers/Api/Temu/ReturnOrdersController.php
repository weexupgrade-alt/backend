<?php

namespace App\Http\Controllers\Api\Temu;

use App\Commodity;
use App\Models\Temu\TemuQueryReturnOrder;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use App\Warehouse;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReturnOrdersController extends TemuController
{
    //20 退货单接单成功 收到创建请求，处理成功后的返回状态
    //30 退货处理中 仓库收到包裹后的开始处理状态，通过状态推送接口回推给 temu
    //40 退货处理完成 退货入库单处理完成，通过状态推送接口回推给 temu
    //60 退货单更新成功 收到更新请求，更新成功的返回状态
    //65 退货单更新失败 收到更新请求，更新失败的返回状态
    //70 退货单取消接单成功 收到取消请求，处理成功后的返回状态（该步骤为异步，如果内部能直接处理，也可以直接返回”取消成功“或”取消失败“状态）
    //75 退货单取消失败 入库单取消失败，可以直接返回，也可以通过状态推送接口回推给 temu
    //80 退货单取消成功 入库单取消成功，可以直接返回，也可以通过状态推送接口回推给 temu
    //99 退货单异常（带原因） 异常状态，根据 errorCode，errorMsg 区分具体异常场景和异常原因

    public const RETURN_ORDER_STATUS = [
        20 => '退货单接单成功',
        30 => '退货处理中',
        40 => '退货处理完成',
        60 => '退货单更新成功',
        65 => '退货单更新失败',
        70 => '退货单取消接单成功',
        75 => '退货单取消失败',
        80 => '退货单取消成功',
        99 => '退货单异常（带原因）',
    ];

    /**
     * @desc   退货单创建接口
     * @param  Request  $request
     * @return array
     */
    public function returnOrdersCreate(Request $request): array
    {
        $prepareCreateData = $this->prepareCreateData($request);

        // TODO:目前做的是小包的退件 大宗的退仓是否要处理
        // 保证幂等性 重复下单检测是否已经创建过订单 如果创建过则返回订单号
        $temuQueryReturnOrder = TemuQueryReturnOrder::where('return_order_no', $prepareCreateData['returnOrderNo'])->exists();
        if ($temuQueryReturnOrder) {
            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'serverTime' => time(),
                'result' => [
                    'returnOrderNo' => $prepareCreateData['returnOrderNo'],
                    'orderStatus' => 20
                ]
            ];
        }

        try {
            DB::beginTransaction();
            $this->createReturnOrder($prepareCreateData);
            DB::commit();
            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'serverTime' => time(),
                'result' => [
                    'returnOrderNo' => 'CPR-211-131-11111',
                    'orderStatus' => 20
                ]
            ];
        } catch (Exception $e) {
            DB::rollBack();
            return [
                'success' => false,
                'errorCode' => 99,
                'errorMsg' => $e->getMessage(),
                'serverTime' => time(),
                'result' => [
                    'returnOrderNo' => $prepareCreateData['returnOrderNo'],
                    'orderStatus' => 99
                ]
            ];
        }
    }

    /**
     * @desc   退货单更新接口
     * @param  Request  $request
     * @return array
     */
    public function returnOrdersUpdate(Request $request)
    {
        //TODO: 定义可以更新的状态
        $canUpdatelStatus = [ReturnOrder::STATE_DRAFT, ReturnOrder::STATE_CONFIRMED];

        $cwProviderCode = $request->json('cwProviderCode');
        $cwProviderName = $request->json('cwProviderName');
        $cwCustomCode = $request->json('cwCustomCode');
        $cwAppKey = $request->json('cwAppKey');
        $cwAccessToken = $request->json('cwAccessToken');
        $platform = $request->json('platform');
        $returnOrderNo = $request->json('returnOrderNo');
        $returnGoodsList = $request->json('returnGoodsList');
        $packageInfo = $request->json('packageInfo');

        // 退货单更新接口 TODO: 增量 减量 还是全量更新 目前是按照全量更新做的
       $old = TemuQueryReturnOrder::where('return_order_no', $returnOrderNo)->first();

        if (!in_array($old->returnOrderable->state, $canUpdatelStatus)) {
            return [
                'success' => false,
                'errorCode' => 65,
                'errorMsg' => '订单状态不允许更新',
                'serverTime' => time(),
                'result' => [
                    'returnOrderNo' => $returnOrderNo,
                    'orderStatus' => 65
                ]
            ];
        }

        $cwWarehouseCode = $old->cw_warehouse_code;
        $logistics_provider_name = $old->logistics_provider_name;
        $waybill_sn = $old->waybill_sn;
        $recipient_address = $old->recipient_address;
        $userId = $old->user_id;
        $auxiliary_waybill_sn_list = $old->auxiliary_waybill_sn_list;

        try {
            DB::beginTransaction();
            // 删除之前的退单数据
            $old->returnOrderable->items()->delete();
            $old->returnOrderable->shipFrom()->delete();
            $old->returnOrderable->delete();
            $old->delete();
            // 重新创建退单数据
            $this->createReturnOrder(compact(
                'cwProviderCode',
                'cwProviderName',
                'cwCustomCode',
                'cwAppKey',
                'cwAccessToken',
                'platform',
                'returnOrderNo',
                'cwWarehouseCode',
                'logistics_provider_name',
                'waybill_sn',
                'auxiliary_waybill_sn_list',
                'recipient_address',
                'returnGoodsList',
                'packageInfo',
                'userId'
            ));
            DB::commit();
            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'serverTime' => time(),
                'result' => [
                    'returnOrderNo' => $returnOrderNo,
                    'orderStatus' => 60
                ]
            ];
        } catch (Exception $e) {
            DB::rollBack();
            return [
                'success' => false,
                'errorCode' => 65,
                'errorMsg' => $e->getMessage(),
                'serverTime' => time(),
                'result' => [
                    'returnOrderNo' => $returnOrderNo,
                    'orderStatus' => 65
                ]
            ];
        }
    }



    /**
     * @desc   退货单取消接口
     * @param  Request  $request
     * @return array
     */
    public function returnOrdersCancel(Request $request)
    {
        //TODO: 定义可以取消的状态 && 原始数据是否需要保留??
        $canCancelStatus = [ReturnOrder::STATE_DRAFT, ReturnOrder::STATE_CONFIRMED];

        $cwProviderCode = $request->json('cwProviderCode');
        $cwProviderName = $request->json('cwProviderName');
        $cwCustomCode = $request->json('cwCustomCode');
        $cwAppKey = $request->json('cwAppKey');
        $cwAccessToken = $request->json('cwAccessToken');
        $platform = $request->json('platform');
        $returnOrderNo = $request->json('returnOrderNo');

        // 先做幂等性处理
        $delTemuQueryReturnOrder = TemuQueryReturnOrder::onlyTrashed()->where('return_order_no', $returnOrderNo)->exists();
        if ($delTemuQueryReturnOrder) {
            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'serverTime' => time(),
                'result' => [
                    'returnOrderNo' => $returnOrderNo,
                    'orderStatus' => 80
                ]
            ];
        }

        // 实际代码逻辑
        $temuQueryReturnOrder = TemuQueryReturnOrder::where('return_order_no', $returnOrderNo)->first();
        $returnOrder = $temuQueryReturnOrder->returnOrderable;

        if (!in_array($returnOrder->state, $canCancelStatus)) {
            return [
                'success' => false,
                'errorCode' => 99,
                'errorMsg' => '订单状态不允许取消',
                'serverTime' => time(),
                'result' => [
                    'returnOrderNo' => $returnOrderNo,
                    'orderStatus' => 99
                ]
            ];
        }

        try {
            DB::beginTransaction();
            $temuQueryReturnOrder->delete();
            $returnOrder->items()->delete();
            $returnOrder->shipFrom()->delete();
            $returnOrder->delete();
            DB::commit();
            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'serverTime' => time(),
                'result' => [
                    'returnOrderNo' => $returnOrderNo,
                    'orderStatus' => 80
                ]
            ];
        } catch (Exception $e) {
            DB::rollBack();
            return [
                'success' => false,
                'errorCode' => 99,
                'errorMsg' => $e->getMessage(),
                'serverTime' => time(),
                'result' => [
                    'returnOrderNo' => $returnOrderNo,
                    'orderStatus' => 99
                ]
            ];
        }
    }


    /**
     * @desc   预处理 创建 请求数据
     * @param  Request  $request
     * @return array
     */
    private function prepareCreateData(Request $request): array
    {
        $cwProviderCode = $request->json('cwProviderCode');
        $cwProviderName = $request->json('cwProviderName');
        $cwCustomCode = $request->json('cwCustomCode');
        $cwAppKey = $request->json('cwAppKey');
        $cwAccessToken = $request->json('cwAccessToken');
        $platform = $request->json('platform');
        $returnOrderNo = $request->json('returnOrderNo');
        $cwWarehouseCode = $request->json('cwWarehouseCode');                 // 证仓的实际仓库代码，多个 CW 不同仓，或商家设置的默认退货地址关联的仓有多个时，该值为空
        $logisticsProviderName = $request->json('logisticsProviderName');
        $waybillSn = $request->json('waybillSn');
        $auxiliaryWaybillSnList = $request->json('auxiliaryWaybillSnList');   // 辅助运单号，辅助仓库收包的单号 非必传
        $recipientAddress = $request->json('recipientAddress');
        $returnGoodsList = $request->json('returnGoodsList');
        $packageInfo = $request->json('packageInfo');
        $userId = auth()->id() ?? 80000;

        return compact(
            'cwProviderCode',
            'cwProviderName',
            'cwCustomCode',
            'cwAppKey',
            'cwAccessToken',
            'platform',
            'returnOrderNo',
            'cwWarehouseCode',
            'logisticsProviderName',
            'waybillSn',
            'auxiliaryWaybillSnList',
            'recipientAddress',
            'returnGoodsList',
            'packageInfo',
            'userId'
        );
    }

    /**
     * @desc   创建退货单
     * @param  array  $prepareCreateData
     * @return void
     */
    private function createReturnOrder(array $prepareCreateData): void
    {

        // 退单基础数据 TODO: 退货可能不指定仓库，如果指定仓库，就使用指定的仓库
        $orderData = [
            'ref_no' => $prepareCreateData['returnOrderNo'],
//            'package_type' => '',
            'shipping_channel_key' => $prepareCreateData['logisticsProviderName'],      // TODO: 看后面是否需要做转换
            'remark' => 'temu' . $prepareCreateData['returnOrderNo'],
            'tracking_no' => $prepareCreateData['waybillSn'],
        ];
        if ($prepareCreateData['cwWarehouseCode'] ?? false) {
            $orderData['warehouse_code'] = Warehouse::where('code', $prepareCreateData['cwWarehouseCode'])->value('id');
        }

        // 退件地址
        $addressData = [
            'country' => $prepareCreateData['recipientAddress']['region1ShortName'],
            'state' => $prepareCreateData['recipientAddress']['region2Name'],
            'city' => $prepareCreateData['recipientAddress']['region3Name'],
            'postal_code' => $prepareCreateData['recipientAddress']['postCode'],
            'contact_name' => $prepareCreateData['recipientAddress']['name'],
            'phone' => $prepareCreateData['recipientAddress']['mobile'],
            'email' => $prepareCreateData['recipientAddress']['email'],
            'street1' => $prepareCreateData['recipientAddress']['addressLine1'],
            'street2' => $prepareCreateData['recipientAddress']['addressLine2'],
        ];

        // 退货商品
        $skus = collect($prepareCreateData['returnGoodsList'])->pluck('productCode');

        // TODO:只查询小包商品??
        $skuMap = Commodity::whereIn('SKU', $skus)->where('user_id', $prepareCreateData['userId'])->get()->keyBy('SKU')->toArray();

        $items = collect($prepareCreateData['returnGoodsList'])->map(function ($item) use ($skuMap) {
            return [
                'commodity_id' => $skuMap[$item['productCode']]['id'],
                'count' => $item['productNum'],
            ];
        });

        $order = new ReturnOrder($orderData);
        $order->user_id = $prepareCreateData['userId'];
        $order->save();

        $address = new OrderAddress($addressData);
        $order->shipFrom()->save($address);

        foreach ($items as $item) {
            $id = $item['commodity_id'];
            $count = $item['count'];

            $orderItem = new OrderItem();
            $orderItem->commodity_id = $id;
            $orderItem->count = $count;

            $order->items()->save($orderItem);
        }

        // 创建 TemuQueryReturnOrder
        $this->createTemuQueryReturnOrder($prepareCreateData, $order);
    }

    /**
     * @desc   创建 TemuQueryReturnOrder
     * @param  array  $prepareCreateData
     * @param  ReturnOrder  $returnOrder
     * @return void
     */
    private function createTemuQueryReturnOrder(array $prepareCreateData, ReturnOrder $returnOrder): void
    {
        $saveData = $this->arrayKeyToSnake($prepareCreateData);
        $saveData['return_orderable_type'] = get_class($returnOrder);
        $saveData['return_orderable_id'] = $returnOrder->id;
        TemuQueryReturnOrder::create($saveData);
    }


}
