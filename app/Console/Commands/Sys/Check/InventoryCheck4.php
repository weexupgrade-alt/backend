<?php

namespace App\Console\Commands\Sys\Check;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkWarehouseInventoryLog;
use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\OutboundOrder;
use App\Services\Notify\Feishu;
use App\WarehouseInventoryLog;
use Illuminate\Console\Command;

/**
 * https://github.com/zipto/backend-app/issues/2503
 * 检查当天扣费的订单所包含的货物数和出入库日志是否总数一致
 * 思路：读出当天所有扣费的订单，找到其 items , 再找到其 backlogs , 确定每条 backlogs 都有对应的出入库日志
 */
class InventoryCheck4 extends Command
{
    protected $signature = 'inventory:check-4';

    protected $description = '库存对账检查4';

    private $commodityForUnique;

    public function handle(): void
    {
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);

        $commodity = Commodity::query()
            ->withoutGlobalScopes()
            ->withTrashed()
            ->setEagerLoads([]) // 什么都不加载，节约性能
            ->get();
        $this->commodityForUnique = $commodity->groupBy('unique_commodity_id');

        list($totalCount, $errCount) = $this->checkOrders();

        $yesterday = now()->subDay()->toDateString();
        $message = "$yesterday 订单与出入库日志一致性校验：\n";
        $message .= "出库单，共有：$totalCount 个订单出库, 其中：$errCount 条出入库日志异常\n";
        $level = $errCount == 0 ? Feishu::LEVEL_INFO : Feishu::LEVEL_ERROR;
        Feishu::sendNotifyText($message, $level, [
            Feishu::TAG_STORAGE,
        ]);
    }

    /**
     * 小包订单校验
     * @return array
     */
    public function checkOrders(): array
    {
        $totalCount = 0;
        $errCount = 0;

        // note: 因为当前并没有记录准确的扣费时间。 所以以 更新时间在前一天 + 状态为完成 来筛选订单；
        // 这样可以筛选到所有 当天扣费的订单。
        // 这样可能会多查出一些不在当天扣费，但有某些更新的订单，但一定会查出当天扣费的订单。
        OutboundOrder::with(['items', 'deliveryItems'])->where('created_at', '>=', now()->subDay()->startOfDay())
            ->where('state', OutboundOrder::STATE_FINISHED)
//            ->where('updated_at', '>=', now()->subDay()->startOfDay())
            ->whereNull('delivered_time')
            ->orderBy('id')
            ->chunkById(300, function ($orders) use (&$totalCount, &$errCount) {
                $totalCount += count($orders);
                $this->info($totalCount);

                // 一次性查出所有订单的下架方案，减少查询次数
                $backlogs = WarehousesStorageCommoditiesBacklog::whereIn('source_id', $orders->pluck('id'))
                    ->where('status', WarehousesStorageCommoditiesBacklog::STATUS_CONFIRM)
                    ->get()->groupBy('source_id');

                foreach ($orders as $order) {
                    gc_collect_cycles();
                    $result = $this->checkOneOrder($order, $backlogs);
                    if (!$result) {
                        $errCount++;
                    }
                }
            });
        return array($totalCount, $errCount);
    }

    /**
     * @param OutboundOrder $order
     * @return bool
     */
    private function checkOneOrder(OutboundOrder $order, $backlogsByOrderId)
    {

        // 订单不包含商品，属于异常情况
        if ($order->items->isEmpty() && $order->deliveryItems->isEmpty()) {
            Helper::writeLog('inventory-check-4', "订单{$order->orderId}不包含商品");
            return false;
        }
        $items = $order->items->isNotEmpty() ? $order->items : $order->deliveryItems;
        foreach ($items as $item) {
            $backlogs = $backlogsByOrderId->get($order->id) ?? collect([]);

            if ($backlogs->isEmpty()) {
                Helper::writeLog('inventory-check-4', "订单{$order->orderId} 商品{$item->commodity_id} 没有下架方案");
                return false;
            }

            $backlogs = $backlogs->where('commodity_id', $item->commodity_id);

            // 没有下架方案，属于异常情况
            if ($backlogs->isEmpty()) {
                Helper::writeLog('inventory-check-4', "订单{$order->orderId} 商品{$item->commodity_id} 没有下架方案");
                return false;
            }
            foreach ($backlogs as $backlog) {
                $warehouseInventoryLog = WarehouseInventoryLog::where('created_at', '>=', now()->subDay()->startOfDay())
                    ->where([
                        'commodity_id' => $backlog->commodity_id,
                        'warehouse_id' => $order->warehouse_id,
                        'deduce_quantity' => $backlog->count,
                    ])->where(function ($q) use ($order) {
                        $q->where('remark', "出库单单号：{$order->orderId}")
                            ->orWhere('remark', "订单号：{$order->orderId}");
                    });
                $exists = $warehouseInventoryLog
                    ->exists();
                if (!$exists) {

                    Helper::writeLog('inventory-check-4', "订单{$order->orderId} 商品{$item->commodity_id} 的下架方案{$backlog->id} 没有对应的出库日志");
                    Helper::writeLog('inventory-check-4', $warehouseInventoryLog->getBindings());
                    Helper::writeLog('inventory-check-4', $warehouseInventoryLog->toSql());
                }
                return $exists;
            }
        }
        return false;
    }


    public function checkBulkOrders()
    {
        $totalCount = 0;
        $errCount = 0;

        BulkOutboundOrder::with('items')
            ->where('created_at', '>=', now()->subMonth()->startOfDay())
            ->where('updated_at', '>=', now()->subDay()->startOfDay())
            ->where('state', BulkOutboundOrder::STATE_FINISHED)
            ->orderBy('id')
            ->chunkById(100, function ($orders) use (&$totalCount, &$errCount) {
                $totalCount += count($orders);
                $this->info($totalCount);
                foreach ($orders as $order) {
                    gc_collect_cycles();
                    $result = $this->checkOneBulkOrder($order);
                    if (!$result) {
                        $errCount++;
                    }
                }
            });
        return array($totalCount, $errCount);
    }

    /**
     * @param BulkOutboundOrder $order
     * @return bool
     * 对于大宗订单，因为没有下架方案，应当检测订单里面的商品及其数据 是否有对应的出库日志
     */
    private function checkOneBulkOrder(BulkOutboundOrder $order)
    {
        $orderByCommodity = $order->items->groupBy('commodity_id');
        if ($orderByCommodity->isEmpty()) {
            Helper::writeLog('inventory-check-4', "大宗订单{$order->orderId}不包含商品");
            return false;
        }
        foreach ($orderByCommodity as $commodityId => $items) {
            $count = $items->sum('count');

            $commodityIds = [$commodityId];
            /** @var BulkCommodity $commodity */
//            $commodity = BulkCommodity::withTrashed()->find($commodityId);
//            if ($commodity->unique_commodity_id) {
//                $commodityIds = $this->commodityForUnique->get($commodity->unique_commodity_id)->pluck('id');
//            }
            $logs = BulkWarehouseInventoryLog::where([
                'change_method' => InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER,
                'order_id' => $order->id,
            ])->whereIn('commodity_id', $commodityIds)
                ->get();
            if ($logs->isEmpty() || $logs->sum('deduce_quantity') != $count) {
                Helper::writeLog('inventory-check-4', "大宗订单 {$order->orderId} 中商品{$commodityId} 没有对应的出库日志");
                return false;
            }
            return true;
        }
        return false;
    }
}
