<?php

namespace App\Console\Commands\Sys\Check;

use App\BulkCommodityDiscard;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\BulkWarehouseInventoryLog;
use App\Helper;
use App\InventoryLog;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\Services\Notify\Feishu;
use App\WarehouseEntry;
use App\WarehouseInventoryLog;
use Illuminate\Console\Command;

/**
 * https://github.com/zipto/backend-app/issues/1381#issuecomment-1631708809
 * 库存对账检查3，逻辑如下：
 * 对于每一条出入库日志，查到其来源，是否与出入库日志一致，比如：
 * 对于大转小/小传大，大宗和小包的出入库日志记录中，应该有成对的2条记录，且一方的减少数量，应该等于另一方的增加数量
 * 对于订单（不管是：小包订单/大宗订单/退件订单）和头程（不管是：小包头程/大宗头程/退仓入库），都找到对应的订单和头程记录，
 * 校验出库/上架 数量，是否与出入库日志一致
 */
class InventoryCheck3 extends Command
{
    protected $signature = 'inventory:check-3';

    protected $description = '库存对账检查3';

    public function handle(): void
    {
        list($bulkTotalCount,$bulkErrCount) = $this->check('bulk');
        list($commodityTotalCount,$commodityErrCount) = $this->check('commodity');
        $yesterday = now()->subDay()->toDateString();
        $message = "$yesterday 出入库来源校验：\n";
        $message .= "大宗商品，共产生：$bulkTotalCount 条出入库记录, 其中：$bulkErrCount 条来源不匹配\n";
        $message .= "小包商品，共产生：$commodityTotalCount 条出入库记录, 其中：$commodityErrCount 条来源不匹配\n";
        Feishu::sendNotifyText($message);
    }

    private function check(string $type)
    {
        if ($type == 'bulk') {
            $query = BulkWarehouseInventoryLog::query();
        } else {
            $query = WarehouseInventoryLog::query();
        }
        $totalCount = 0;
        $errorCount = 0;
        $query->where('created_at', '>', now()->subDay()->startOfDay())
            ->chunkById(100, function ($logs) use (&$totalCount, &$errorCount) {
                foreach ($logs as $log) {
                    $totalCount += 1;
                    if (!$this->checkChangeType($log)) {
                        Helper::writeLog('inventory-check-3', $log);
                        $errorCount += 1;
                    }
                }
            });
        return [$totalCount, $errorCount];
    }

    /**
     * @return bool
     * 校验大宗/小包互转的数据
     * 校验原理：成对的出现，所以2者变化的数量应当相等
     */
    private function checkBulkAndCommodityChange($requestId)
    {
        $bulkChangedCount = BulkWarehouseInventoryLog::where('request_id', $requestId)->get()->reduce(function ($changeCount, $item) {
            return $changeCount + $item->add_quantity - $item->deduce_quantity;
        }, 0);
        $commodityChangeCount = WarehouseInventoryLog::where('request_id', $requestId)->get()->reduce(function ($changeCount, $item) {
            return $changeCount + $item->add_quantity - $item->deduce_quantity;
        }, 0);
        return abs($bulkChangedCount) === abs($commodityChangeCount);
    }

    /**
     * @param BulkWarehouseInventoryLog|WarehouseInventoryLog $log
     * @return bool
     */
    private function checkChangeType($log)
    {
        switch ($log->change_method) {
            case InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY:
                return $this->checkBulkAndCommodityChange($log->request_id);
            case InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY:
                return $this->checkBulkAndCommodityChange($log->request_id);
            case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY:
                /** @var BulkWarehouseInventoryLog $log */
                return $this->checkBulkReturnPlan($log->entry_id, $log->commodity_id, $log->add_quantity);
            case InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER:
                /** @var BulkWarehouseInventoryLog $log */
                return $this->checkBulkOrder($log->order_id, $log->commodity_id, $log->deduce_quantity);
            case InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY:
                /** @var BulkWarehouseInventoryLog $log */
                return $this->checkBulkEntry($log->entry_id, $log->commodity_id, $log->add_quantity);
            case InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD:
                /** @var BulkWarehouseInventoryLog $log */
                return $this->checkDiscard($log->meta['discard_id'], $log->deduce_quantity);
            case InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER:
                /** @var WarehouseInventoryLog $log */
                return $this->checkOutbound($log->remark, $log->commodity_id, $log->deduce_quantity);
            case InventoryLog::CHANGE_METHOD_RETURN_ORDER:
                /** @var WarehouseInventoryLog $log */
                return $this->checkReturnOrder($log->remark, $log->commodity_id, $log->deduce_quantity);
            case InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY:
                /** @var WarehouseInventoryLog $log */
                return $this->checkEntry($log->remark, $log->commodity_id, $log->add_quantity);
            default:
                return true;
        }
    }

    /**
     * @param int $orderId
     * @param int $commodityId
     * @param int $count
     * @return bool
     */
    private function checkBulkOrder($orderId, $commodityId, $count)
    {
        $order = BulkOutboundOrder::find($orderId);
        if (!$order) {
            return false;
        }
        // 统计该订单的商品数量
        $orderCount = $order->items->filter(function ($item) use ($commodityId) {
            return $item->commodity_id == $commodityId;
        })->sum('count');
        return $orderCount == $count;
    }

    private function checkBulkEntry($entryId, $commodityId, $addQuantity)
    {
        /** @var BulkWarehouseEntry $entry */
        $entry = BulkWarehouseEntry::find($entryId);
        /** @phpstan-ignore-next-line */
        $orderCount = $entry->items->filter(function ($item) use ($commodityId) {
            return $item->commodity_id == $commodityId;
        })->sum('count');
        return $orderCount == $addQuantity;
    }

    private function checkDiscard($order_id, $discardCount)
    {
        /** @var BulkCommodityDiscard $discard */
        $discard = BulkCommodityDiscard::find($order_id);
        return $discard->count == $discardCount;
    }

    private function checkOutbound($remark, $commodityId, $deduceQuantity)
    {
        $orderId = str_replace("出库单单号：", '', $remark);
        $order = OutboundOrder::where('orderId', $orderId)->first();

        if (!$order) {
            return false;
        }
        $orderCount = $order->items->filter(function ($item) use ($commodityId) {
            return $item->commodity_id == $commodityId;
        })->sum('count');

        return $orderCount == $deduceQuantity;
    }

    private function checkReturnOrder($orderId, $commodityId, $deduceQuantity)
    {
        $order = ReturnOrder::where('orderId', $orderId)->first();
        if (!$order) {
            return false;
        }
        $orderCount = $order->items->filter(function ($item) use ($commodityId) {
            return $item->commodity_id == $commodityId;
        })->sum('count');

        return $orderCount == $deduceQuantity;
    }

    private function checkEntry($entryId, $commodityId, $addQuantity)
    {
        $entry = WarehouseEntry::where('entryId', $entryId)->first();
        if (!$entry) {
            return false;
        }
        /** @phpstan-ignore-next-line */
        $orderCount = $entry->items->filter(function ($item) use ($commodityId) {
            return $item->commodity_id == $commodityId;
        })->sum('count');
        return $orderCount == $addQuantity;
    }

    private function checkBulkReturnPlan($id, $commodityId, $addQuantity)
    {
        /** @var ReturnPlanEntry $entry */
        $entry = ReturnPlanEntry::find($id);
        /** @phpstan-ignore-next-line */
        $orderCount = $entry->items->filter(function ($item) use ($commodityId) {
            return $item->commodity_id == $commodityId;
        })->sum('count');
        return $orderCount == $addQuantity;
    }
}
