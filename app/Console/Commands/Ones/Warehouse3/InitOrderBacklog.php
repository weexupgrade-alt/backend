<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\OrderItem;
use App\OutboundOrder;
use App\Warehouse;
use Illuminate\Console\Command;

/**
 * note: 此脚本一定要放在最后跑，需要初始化好 储位/批次/发货区域 数据后
 */
class InitOrderBacklog extends Command
{
    protected $signature = 'ones:warehouse3:init-order-backlog';

    protected $description = '储位3.0上线后，初始化订单的下架方案';

    public $chunkCount = 1000;

    public function handle()
    {
        $log = 'warehouse-3-init-order-backlog';
        Helper::writeLog($log, '开始初始化订单的下架方案');

        // 已经创建了分拣批次，但还未出库的订单，需要为其创建出库方案
        // 生产环境，大约 5k 的订单，可以一次读取
        $orders = OutboundOrder::whereIn('state', [
            OutboundOrder::STATE_SORTING,
            OutboundOrder::STATE_SORTED,
            OutboundOrder::STATE_UNCHARGED,
            OutboundOrder::STATE_CHARGING,
            OutboundOrder::STATE_WAITING_FOR_SORT
        ])->orderBy('id', 'asc')->get();

        foreach ($orders as $order) {
            Helper::writeLog($log, '开始处理订单：' . $order->id . '-' . $order->orderId);
            try {
                \DB::transaction(function () use ($log, $order) {
                    foreach ($order->items as $item) {
                        // 如果已有方案，跳过
                        $exists = WarehousesStorageCommoditiesBacklog::where('source_id', $order->id)
                            ->where('commodity_id', $item->commodity->id)
                            ->where('source', WarehousesStorageCommoditiesBacklog::SOURCE_ORDER)
                            ->exists();
                        if ($exists) {
                            Helper::writeLog($log, '订单：' . $order->id . '-' . $order->orderId . '-' . $item->commodity->id . '已经存在下架方案，跳过');
                            continue;
                        }

                        // 如果当前为等待分拣(已确认)状态，且发货区域为流通区，走 tryLockItems 逻辑
                        if ($order->state == OutboundOrder::STATE_WAITING_FOR_SORT) {
                            if ($item->commodity->getOutboundArea($order->warehouse_id) == Warehouse::AREA_RACK){
                                $order->tryLockItems();
                            }
                        }else {
                            WarehousesStorageCommoditiesBacklog::generate(
                                $item->commodity->id,
                                $order->warehouse_id,
                                $item->count,
                                $order->id,
                                WarehousesStorageCommoditiesBacklog::SOURCE_ORDER
                            );
                        }
                    }
                });
            } catch (\Exception $e) {
                Helper::writeLog($log, '订单：' . $order->id . '-' . $order->orderId . '；处理失败：' . $e->getMessage());
                Helper::writeLog('warehouse-3-init-order-backlog-fail', "{$order->id},{$order->orderId}");
            }
        }
    }
}
