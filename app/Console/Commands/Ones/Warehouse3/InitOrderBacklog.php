<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\OrderItem;
use App\OutboundOrder;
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
        // 生产环境，大约 2k 的订单，可以一次读取
        $orders = OutboundOrder::whereIn('state', [
            OutboundOrder::STATE_SORTING,
            OutboundOrder::STATE_SORTED,
            OutboundOrder::STATE_UNCHARGED,
            OutboundOrder::STATE_CHARGING,
        ])->orderBy('id', 'asc')->get();

        foreach ($orders as $order) {
            Helper::writeLog($log, '开始处理订单：' . $order->id . '-' . $order->orderId);
            try {
                \DB::transaction(function () use ($log, $order) {
                    $order->getSortDetail();
                    foreach ($order->items as $item) { // 判断每个 sku 在其发货区域，是否库存充足
                        if ($item['status'] == OrderItem::SKU_INSUFFINCIENCY) {
                            $message = "订单:{$order->orderId} 中，SKU：{$item->commodity->SKU} 库存不足，无法创建批次";
                            throw new LogicException($message);
                        }
                        if ($item['status'] == OrderItem::SKU_WAIT_SUPPLY) {
                            $message = "订单:{$order->orderId} 中，SKU：{$item->commodity->SKU} 需先补货";
                            throw new LogicException($message);
                        }

                        $exists = WarehousesStorageCommoditiesBacklog::where('source_id', $order->id)
                            ->where('commodity_id', $item->commodity->id)
                            ->where('source', WarehousesStorageCommoditiesBacklog::SOURCE_ORDER)
                            ->exists();
                        if ($exists) {
                            Helper::writeLog($log, '订单：' . $order->id . '-' . $order->orderId . '-' . $item->commodity->id . '已经存在下架方案，跳过');
                            continue;
                        }

                        WarehousesStorageCommoditiesBacklog::generate(
                            $item->commodity->id,
                            $order->warehouse_id,
                            $item->count,
                            $order->id,
                            WarehousesStorageCommoditiesBacklog::SOURCE_ORDER
                        );
                    }
                });
            } catch (\Exception $e) {
                Helper::writeLog($log, '订单：' . $order->id . '-' . $order->orderId . '；处理失败：' . $e->getMessage());
                Helper::writeLog('warehouse-3-init-order-backlog-fail', "{$order->id},{$order->orderId}");
            }
        }
    }
}
