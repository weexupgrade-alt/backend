<?php

namespace App\Console\Commands\Sys\Check;

use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\BulkWarehouseInventoryLog;
use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\Services\Notify\Feishu;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseEntry;
use App\WarehouseInventoryLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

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

    private $commodityForUnique;


    // @whj-notice: 需要根据各个业务的合并情况来处理，放到后面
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

        list($bulkTotalCount, $bulkErrCount) = $this->check('bulk');
        list($commodityTotalCount, $commodityErrCount) = $this->check('commodity');
        $yesterday = now()->subDay()->toDateString();
        $message = "$yesterday 出入库来源校验：\n";
        $message .= "大宗商品，共产生：$bulkTotalCount 条出入库记录, 其中：$bulkErrCount 条来源不匹配\n";
        $message .= "小包商品，共产生：$commodityTotalCount 条出入库记录, 其中：$commodityErrCount 条来源不匹配\n";
        $level = $bulkErrCount == 0 && $commodityErrCount == 0 ? Feishu::LEVEL_INFO : Feishu::LEVEL_ERROR;
        Feishu::sendNotifyText($message, $level, [
            Feishu::TAG_STORAGE,
        ]);
    }

    private function check(string $type)
    {
        if ($type == 'bulk') {
            $query = BulkWarehouseInventoryLog::query()
                ->whereIn('event', [
                    InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                    InventoryLog::EVENT_BULK_SCATTERED_CHANGE
                ]);
        } else {
            $query = WarehouseInventoryLog::query();
        }
        $totalCount = 0;
        $errorCount = 0;

        $data = []; // 变动的商品 及 库存； 因为一个订单中，同一个商品，可能有多条出入库记录，需要按商品聚合到一起，去校验
        $query->where('created_at', '>', now()->subDay()->startOfDay())
            ->get()->each(function ($log) use (&$data) {

                $key = $log->commodity_id . '-' . $log->warehouse_id . '-' . $log->change_method . '-'
                    . $log->entry_id . $log->order_id . $log->remark;

                // 大宗批量弃置，还需要按照 discard_id 来区分 key

                /** @var BulkWarehouseInventoryLog|WarehouseInventoryLog $log */
                /** @psalm-suppress InvalidArrayOffset */
                if (isset($log->meta['discard_id'])) {
                    $key .= $log->meta['discard_id'];
                }

                // 退仓如果多个箱子分批上，那么则不需要按照 request_id 聚合
                if (!in_array($log->change_method, [InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY])) {
                    $key .= $log->request_id;
                }

                if (!isset($data[$key])) {
                    $data[$key] = [
                        'count' => $log->add_quantity - $log->deduce_quantity,
                        'commodity_id' => $log->commodity_id,
                        'warehouse_id' => $log->warehouse_id,
                        'change_method' => $log->change_method,
                        'request_id' => $log->request_id,
                        'example' => $log
                    ];
                } else {
                    $data[$key]['count'] += $log->add_quantity - $log->deduce_quantity;
                }
            });

        foreach ($data as $item) {
            $totalCount += 1;
            if (!$this->checkChangeType($item)) {
                Helper::writeLog('inventory-check-3', $item);
                $errorCount += 1;
            }
        }

        return [$totalCount, $errorCount];
    }

    /**
     * @return bool
     * 校验大宗/小包互转的数据
     * 校验原理：成对的出现，所以2者变化的数量应当相等
     */
    private function checkBulkAndCommodityChange($requestId)
    {
        $bulkChangedCount = BulkWarehouseInventoryLog::where('request_id', $requestId)
            ->whereIn('change_method', [InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY, InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY])
            ->get()->reduce(function ($changeCount, $item) {
                return $changeCount + $item->add_quantity - $item->deduce_quantity;
            }, 0);

        $commodityChangeCount = WarehouseInventoryLog::where('request_id', $requestId)
            ->whereIn('change_method', [InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY, InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY])
            ->get()->reduce(function ($changeCount, $item) {
                return $changeCount + $item->add_quantity - $item->deduce_quantity;
            }, 0);
        return abs($bulkChangedCount) === abs($commodityChangeCount);
    }

    /**
     * @param array $item
     * @return bool
     */
    private function checkChangeType($item)
    {
        switch ($item['change_method']) {
            case InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY:
                return $this->checkBulkAndCommodityChange($item['request_id']);
            case InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY:
                return $this->checkBulkAndCommodityChange($item['request_id']);
            case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY:
                /** @var BulkWarehouseInventoryLog $item */
                return $this->checkBulkReturnPlan($item['example']->remark, $item['commodity_id'], abs($item['count']));
            case InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER:
                /** @var BulkWarehouseInventoryLog $item */
                return $this->checkBulkOrder($item['example']->order_id, $item['commodity_id'], abs($item['count']));
            case InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY:
                /** @var BulkWarehouseInventoryLog $item */
                return $this->checkBulkEntry($item['example']->remark, $item['commodity_id']);
            case InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD:
                /** @var BulkWarehouseInventoryLog $item */
                return $this->checkDiscard($item['example']->meta['discard_id'], abs($item['count']));
            case InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER:
                /** @var WarehouseInventoryLog $item */
                return $this->checkOutbound($item['example']->remark, $item['commodity_id'], abs($item['count']));
            case InventoryLog::CHANGE_METHOD_RETURN_ORDER:
                /** @var WarehouseInventoryLog $item */
                return $this->checkReturnOrder($item['example']->remark, $item['commodity_id'], abs($item['count']));
            case InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY:
                /** @var WarehouseInventoryLog $item */
                return $this->checkEntry($item['example']->remark, $item['commodity_id']);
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
            if ($commodityId == $item->commodity_id) {
                return true;
            }
            /** @var BulkCommodity $commodity*/
            $commodity = BulkCommodity::withTrashed()->find($commodityId);
            if (
                $this->commodityForUnique[$commodity->unique_commodity_id] &&
                $this->commodityForUnique[$commodity->unique_commodity_id]->where('data_type', 'bulk_commodity')
            ) {
                return $item->commodity_id == $this->commodityForUnique[$commodity->unique_commodity_id]->where('data_type', 'bulk_commodity')
                        ->whereNull('deleted_at')->first()->id;
            }
            return false;
        })->sum('count');
        return $orderCount == $count;
    }

    private function checkBulkEntry($remark, $commodityId)
    {
        $entryId = str_replace("头程号：", '', $remark);
        /** @var BulkWarehouseEntry $entry */
        $entry = BulkWarehouseEntry::where('entryId', $entryId)->first();

        $orderCount = $entry->items->filter(function ($item) use ($commodityId) {
            return $item->commodity_id == $commodityId;
        })->sum('mounted_count');

        $inventoryCount = BulkWarehouseInventoryLog::where('commodity_id', $commodityId)
            ->where('remark', "头程号：$entryId")
            ->whereIn('event', [
                InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_BULK_SCATTERED_CHANGE
            ])
            ->get()->reduce(function ($count, $item) {
                return $count + $item->add_quantity - $item->deduce_quantity;
            }, 0);

        return $orderCount == $inventoryCount;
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

    private function checkReturnOrder($remark, $commodityId, $deduceQuantity)
    {
        $orderId = str_replace("订单号：", '', $remark);
        $order = ReturnOrder::where('orderId', $orderId)->first();
        if (!$order) {
            return false;
        }
        $orderCount = $order->items->filter(function ($item) use ($commodityId) {
            return $item->commodity_id == $commodityId;
        })->sum('meta.mount_count');

        return $orderCount == $deduceQuantity;
    }

    private function checkEntry($remark, $commodityId)
    {
        $entryId = str_replace("头程号：", '', $remark);
        $entry = WarehouseEntry::where('entryId', $entryId)->first();
        if (!$entry) {
            return false;
        }
        $orderCount = $entry->items->filter(function ($item) use ($commodityId) {
            return $item->commodity_id == $commodityId;
        })->sum("real_count");
        $inventoryCount = WarehouseInventoryLog::where('commodity_id', $commodityId)
            ->where('warehouse_id', $entry->warehouse_id)
            ->where(function ($query) use ($remark, $entryId) {
                $query->where('remark', $remark)
                    ->orWhere('remark', $entryId);
            })
            ->get()->reduce(function ($count, $item) {
                return $count + $item->add_quantity - $item->deduce_quantity;
            }, 0);
        return $orderCount == $inventoryCount;
    }

    private function checkBulkReturnPlan($remark, $commodityId, $addQuantity)
    {
        $entryId = str_replace("头程号：", '', $remark);
        /** @var BulkWarehouseEntry $entry */
        $entry = ReturnPlanEntry::where('entryId', $entryId)->first();
        $orderCount = $entry->items->filter(function ($item) use ($commodityId) {
            if ($commodityId == $item->commodity_id) {
                return true;
            }
            /** @var BulkCommodity $commodity*/
            $commodity = BulkCommodity::withTrashed()->find($commodityId);
            if (
                $this->commodityForUnique[$commodity->unique_commodity_id] &&
                $this->commodityForUnique[$commodity->unique_commodity_id]->where('data_type', 'bulk_commodity')
            ) {
                return $item->commodity_id == $this->commodityForUnique[$commodity->unique_commodity_id]->where('data_type', 'bulk_commodity')
                        ->whereNull('deleted_at')->first()->id;
            }
            return false;
        })->sum('count');
        return $orderCount == $addQuantity;
    }
}
