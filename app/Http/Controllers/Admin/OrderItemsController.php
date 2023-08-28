<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\InventoryLog;
use App\OrderItem;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Sales\AliExpressService;
use Illuminate\Http\Request;

class OrderItemsController extends Controller
{
    public function show($id)
    {
        $item = OrderItem::with('commodity')->find($id);

        $data = [
            'item' => $item,
            'containerId' => null,
        ];

        return $this->response($data);
    }

    /**
     * 退件订单上架
     *
     * @param \Illuminate\Http\Request $request
     * @param                          $id
     * @return \Illuminate\Http\JsonResponse
     * @throws \App\Exceptions\LogicException
     */
    public function putAway(Request $request, $id)
    {
        $mountCount   = $request->json('mount_count');
        $actualWeight = $request->json('actual_weight');
        $actualLength = $request->json('actual_length');
        $actualWidth  = $request->json('actual_width');
        $actualHeight = $request->json('actual_height');

        //实际长宽高和重量必须填写 见issue #1002
        if (!$actualWeight || !$actualLength || !$actualWidth || !$actualHeight) {
            throw new LogicException("实际长宽高与重量必须填写");
        }

        $item = OrderItem::find($id);
        if (!$item) {
            throw new LogicException("Invalid order item id");
        }

        $order = $item->orderable;

        if (!$order) {
            throw new LogicException("未找到订单，无法认领");
        }

        if ($order->state == OutboundOrder::STATE_FINISHED) {
            throw new LogicException("订单已完成，无法认领");
        }

        // 退件ali单
        if ($item->orderable_type == ReturnOrder::class) {
            [$actualLength, $actualWidth, $actualHeight] = \App\Helper::fixAllDimensions($actualLength, $actualWidth, $actualHeight, 'put-away', $order);
            // 对实际长宽高进行校正
            if (!\App\Helper::isDimensionsCorrect($actualLength, $actualWidth, $actualHeight)) {
                [$actualLength,$actualWidth,$actualHeight] = \App\Helper::dimensionsCorrect($actualLength, $actualWidth, $actualHeight);
            }

            $order->actualWeight = $actualWeight;
            $order->actualLength = $actualLength;
            $order->actualWidth  = $actualWidth;
            $order->actualHeight = $actualHeight;

            // 保存当次获取到的长宽高重量
            $extendInfo = $order->extend_info;
            $extendInfo['actualWeight'] = $actualWeight;
            $extendInfo['actualLength'] = $actualLength;
            $extendInfo['actualWidth'] = $actualWidth;
            $extendInfo['actualHeight'] = $actualHeight;
            $order->extend_info = $extendInfo;
            $order->save();
        }

        $res = null;
        \DB::transaction(function () use ($item, $order, $mountCount, &$res) {
            //记录上架数量
            $item->meta = ['mount_count' => $mountCount];
            $item->save();

            // 库存变更
            $item->commodity->transferCount = $mountCount;
            $manager = $item->commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_ORDER);
            $manager->setExternalData([
                'warehouse_id' => $order->warehouse_id,
                'order' => $order,
            ]);
            $manager->doInventory();
            $res = $manager->result;

            // 普通退件订单进行重复无效的扣费，ali退件订单进行真实扣费
            if ($item->orderable_type == ReturnOrder::class) {
                $chargeType = ChargeManager::CHARGE_TERM_MUTIPLE;
                if ($order->source == ReturnOrder::SOURCE_ALI) {
                    $chargeType = '';
                    $order->savePriceTable();
                }

                $chargeManager = $order->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $order->warehouse_id]);
                $chargeManager->doCharge($chargeType);

                // ali订单上架回调通知
                if ($order->source == ReturnOrder::SOURCE_ALI) {
                    $info  = $order->extend_info;
                    $asnNo = isset($info['order']['asnNo']) ? $info['order']['asnNo'] : '';
                    if ($asnNo) {
                        $aliService = new AliExpressService();

                        $params = [
                            'storeCode'  => 'WMWHSE15',
                            'locationID' => 'IL1',
                            'asnlist'    => [
                                [
                                    'asnNo' => $asnNo,
                                ],
                            ],
                        ];

                        $aliService->orderSuccessCallback($params);
                    }
                }
            }

            if ($order->allMounted()) {
                $order->runEvent('finish');
            }
        });

        return $this->response($res);
    }


    public function update($id, Request $request)
    {
        $meta = $request->json('meta');
        $item = OrderItem::find($id);

        $newMeta = array_merge($item->meta, $meta);
        $item->meta = $newMeta;
        $item->save();

        return $this->response();
    }
}
