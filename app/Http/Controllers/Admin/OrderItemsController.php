<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\InventoryLog;
use App\OrderItem;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\Charge\Manager\ChargeManager;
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
     */
    public function putAway(Request $request, $id)
    {
        $mountCount = $request->json('mount_count');

        $res = null;

        \DB::transaction(function () use ($mountCount, $id, &$res) {
            $item = OrderItem::find($id);

            $order = $item->orderable;
            if (!$order || ($item->orderable_type == OutboundOrder::class && $item->state == OutboundOrder::STATE_FINISHED)) {
                throw new LogicException("未找到订单或订单未完成，无法认领");
            }

            //记录上架数量
            $item->meta = [
                'mount_count' => $mountCount
            ];
            $item->save();

            // 库存变更
            $item->commodity->transferCount = $mountCount;
            $manager = $item->commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_ORDER);
            $manager->setExternalData(
                [
                    'warehouse_id' => $order->warehouse_id,
                    'order'        => $order,
                ]
            );
            $manager->doInventory();
            $res = $manager->result;

            // 计扣费变更
            if ($item->orderable_type == ReturnOrder::class) {
                $chargeManager = $order->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $order->warehouse_id]);
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_MUTIPLE);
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
