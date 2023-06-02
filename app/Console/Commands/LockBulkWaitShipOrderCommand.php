<?php

namespace App\Console\Commands;

use App\BulkOutboundOrder;
use App\Helper;
use Illuminate\Console\Command;

use function PHPUnit\Framework\containsIdentical;

class LockBulkWaitShipOrderCommand extends Command
{
    protected $signature = 'lock:bulk-wait-ship-order';

    protected $description = '大宗分拣历史数据处理：等待发货状态的大宗三方订单 把状态改为等待分拣 同时锁定库存';

    public function toDraft($order)
    {
        \App\Helper::writeLog('lock_bulk', $order->id . "-" . $order->orderId . "库存不足，置为草稿状态");
        $order->state = BulkOutboundOrder::STATE_DRAFT;
        $order->save();
    }

    public function handle(): void
    {
        // 拿到所有的 等待发货的 三方订单 ； 试着锁定库存 。 总数约 400个
        $orders = BulkOutboundOrder::whereIn('type', [
            BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            BulkOutboundOrder::TYPE_BILL_TO_THIRD
        ])->where('state', BulkOutboundOrder::STATE_WAITING_FOR_SHIP)
            ->where('user_id', 80000) // note: 运行前，先用 80000 账号试下，没问题再注释掉这一行
            ->whereNull('deleted_at')
            ->orderBy('id', 'asc') // 先锁定早创建的订单
            ->get();

        foreach ($orders as $order) {
            $orderItems = $order->items()->get();
            if (!$orderItems || $orderItems->count() < 1) {
                $this->toDraft($order);
                continue;
            }

            try {
                $commodityNeeds = [];
                foreach ($orderItems as $item) {
                    if (!isset($commodityNeeds[$item->commodity_id])) {
                        $commodityNeeds[$item->commodity_id] = 0;
                    }
                    $commodityNeeds[$item->commodity_id] += $item->count;
                }
                $canLockSufficiency = true;// 遍历订单里每一个商品，看是否库存充足
                foreach ($commodityNeeds as $_cId => $_needCount) {
                    $availableCount = $order->getAvaiableCount($_cId, $order->warehouse_id);
                    Helper::WriteLog(
                        'lock_bulk',
                        'availableCount:' . $availableCount . 'needCount:' . $_needCount . 'commodity_id:' . $_cId . 'warehouse_id:' . $order->warehouse_id
                    );
                    if ($availableCount < $_needCount) {
                        $canLockSufficiency = false;
                        break;
                    }
                }
                \DB::transaction(function () use ($order, $orderItems, $canLockSufficiency) {
                    // 库存充足，锁定库存，订单置为等待分拣
                    if ($canLockSufficiency) {
                        foreach ($orderItems as $item) {
                            $item->commodity->addSortingCount(
                                $item->count,
                                $order->warehouse_id
                            );
                        }
                        $order->stock_sufficiency = true;
                        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SORT;
                        $order->save();
                        Helper::WriteLog('lock_bulk', $order->orderId . '锁库存成功，并置为等待分拣状态');
                    } else {
                        // 库存不足，订单置为草稿状态
                        $this->toDraft($order);
                    }
                });
            } catch (\Exception $e) {
                Helper::WriteLog('lock_bulk_err', $order->orderId);
                Helper::WriteLog('lock_bulk_err', $e->getMessage());
                $this->error("lock bulk order error: " . $order->orderId);
            }
        }
    }
}
