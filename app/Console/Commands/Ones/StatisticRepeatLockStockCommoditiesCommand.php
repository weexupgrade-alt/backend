<?php

namespace App\Console\Commands\Ones;

use App\BulkCommodityWarehouse;
use App\BulkOutboundOrder;
use App\CommodityWarehouse;
use App\Helper;
use App\OutboundOrder;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\Notify\NotifyServer;
use App\SortableOrder;
use App\Warehouse;
use Illuminate\Console\Command;

class StatisticRepeatLockStockCommoditiesCommand extends Command
{
    protected $signature = 'ones:statistic-repeat-lock-stock-commodities {--fix=0 : 是否修复数据1/是,0/否}';

    protected $description = '临时脚本，统计重复锁库存产生的商品脏数据，并修复库存';
    protected $logFile = 'statistic-repeat-lock-stock-commodities';
    protected $bulkNeedReleaseStock = [];
    protected $needReleaseStock = [];
    protected $fix = 0;

    public function handle()
    {
        $this->fix = $this->option('fix');
        $logFile = $this->logFile;

        $warehouses = Warehouse::query()->where('active', true)->get();

        if ($this->fix) {
            $this->info('修复数据');
            Helper::WriteLog($logFile, '修复数据');
        } else {
            $this->info('不修复数据');
            Helper::WriteLog($logFile, '不修复数据');
        }
        $this->info('扫描大宗商品');
        Helper::WriteLog($logFile, '扫描大宗商品');
        foreach ($warehouses as $warehouse) {
            BulkCommodityWarehouse::query()
                ->with('commodity')
                ->where('warehouse_id', $warehouse->id)
                ->where('sorting_count', '>', 0)
                ->chunkById(100, function ($bulkCommodityWarehouses) use ($warehouse) {
                    foreach ($bulkCommodityWarehouses as $bulkCommodityWarehouse) {
                        $this->isNeedRelease($bulkCommodityWarehouse, $warehouse->id, 'bulk');
                    }
                });
        }
        $this->info('大宗商品统计完成');
        Helper::writeLog($logFile, '大宗商品统计数据：');
        Helper::writeLog($logFile, $this->bulkNeedReleaseStock);

        $this->info('扫描小包商品');
        Helper::WriteLog($logFile, '扫描小包商品');
        foreach ($warehouses as $warehouse) {
            CommodityWarehouse::query()
                ->with('commodity')
                ->where('warehouse_id', $warehouse->id)
                ->where('sorting_count', '>', 0)
                ->chunkById(100, function ($commodityWarehouses) use ($warehouse) {
                    foreach ($commodityWarehouses as $commodityWarehouse) {
                        $this->isNeedRelease($commodityWarehouse, $warehouse->id);
                    }
                });
        }
        $this->info('小包商品统计完成');
        Helper::writeLog($logFile, '小包商品统计数据：');
        Helper::writeLog($logFile, $this->needReleaseStock);

        $this->checkNotLockWhileSuffiency(BulkOutboundOrder::class);
        $this->checkNotLockWhileSuffiency(OutboundOrder::class);
    }

    /**
     * @param $commodityWarehouse
     * @param $warehouseId
     * 是否需要释放库存
     * return bool
     */
    public function isNeedRelease($commodityWarehouse, $warehouseId, $type = null)
    {
        $sortingCount = $commodityWarehouse->sorting_count;
        Helper::WriteLog($this->logFile, 'sorting_count:' . $sortingCount . '-commodity_id:' . $commodityWarehouse->commodity_id . '-warehouse_id:' . $warehouseId);

        // 查询对应商品「拣货中」、「完成拣货」的订单所需的商品数量，如果锁库数 > 所需数量，则释放重复锁定对的库存
        Helper::WriteLog($this->logFile, '判断锁库数是否大于所需数量:');
        if ('bulk' == $type) {
            $stockLink = 'https://portal.zipto.cn/admin/bulk-commodity-stocks?perPage=50&page=1&barCode=';
            $ordersLink = 'https://portal.zipto.cn/admin/bulk-outbound-orders?perPage=20&page=1&SKU=';
            $lackStockOrders = BulkOutboundOrder::query() /** @phpstan-ignore-line */
                ->where('stock_sufficiency', true)
                ->where('warehouse_id', $warehouseId)
                ->whereIn(
                    'state',
                    [
                        SortableOrder::STATE_WAITING_FOR_SORT,
                        SortableOrder::STATE_SORTING,
                        SortableOrder::STATE_SORTED,
                        'charging',
                        'uncharged',
                        'waiting_for_ship'
                    ]
                )
                ->whereHas('items', function ($query) use ($commodityWarehouse) {
                    $query->where('commodity_id', $commodityWarehouse->commodity_id);
                })
                ->get();
        } else {
            $stockLink = 'https://portal.zipto.cn/admin/warehouse-commodities?perPage=50&page=1&barCode=';
            $ordersLink = 'https://portal.zipto.cn/admin/outbound-orders?perPage=50&page=1&SKU=';
            $lackStockOrders = OutboundOrder::query() /** @phpstan-ignore-line */
                ->where('stock_sufficiency', true)
                ->where('warehouse_id', $warehouseId)
                ->whereIn(
                    'state',
                    [
                        SortableOrder::STATE_WAITING_FOR_SORT,
                        SortableOrder::STATE_SORTING,
                        SortableOrder::STATE_SORTED,
                        'charging',
                        'uncharged'
                    ]
                )
                ->whereHas('items', function ($query) use ($commodityWarehouse) {
                    $query->where('commodity_id', $commodityWarehouse->commodity_id);
                })
                ->get();
        }

        $needCount = 0;
        foreach ($lackStockOrders as $lackStockOrder) {
            $orderItems = $lackStockOrder->items()->get();

            foreach ($orderItems as $item) {
                if ($item->commodity_id == $commodityWarehouse->commodity_id) {
                    $needCount += $item->count;
                }
            }
        }
        Helper::WriteLog($this->logFile, '订单所需数量:' . $needCount);

        $releaseCount = $sortingCount - $needCount;
        if ($releaseCount > 0) {
            $releaseStock = [
                'warehouse_id' => $warehouseId,
                'commodity_id' => $commodityWarehouse->commodity_id,
                'commodity_barCode' => $commodityWarehouse->commodity->barCode,
                'sorting_count' => $sortingCount,
                'need_count' => $needCount,
                'release_count' => $releaseCount,
                'stock_link' => $stockLink . $commodityWarehouse->commodity->barCode . '&warehouseId=' . $warehouseId,
                'orders_link' => $ordersLink . $commodityWarehouse->commodity->barCode . '&warehouseId=' . $warehouseId,
            ];

            // 释放锁定库存
            if ($this->fix) {
                $commodityWarehouse->decrement('sorting_count', $releaseCount);
                $releaseStock['is_released'] = 1;

                // 对缺货订单进行重新锁库
                if ('bulk' == $type) {
                    BusinessEventsInventory::availableIncreaseEvent($commodityWarehouse->commodity->user_id, $warehouseId, $commodityWarehouse->commodity_id, BulkOutboundOrder::class);
                } else {
                    BusinessEventsInventory::availableIncreaseEvent($commodityWarehouse->commodity->user_id, $warehouseId, $commodityWarehouse->commodity_id);
                }
            }

            if ('bulk' == $type) {
                if (!isset($this->bulkNeedReleaseStock[$commodityWarehouse->commodity_id . '_' . $warehouseId])) {
                    $this->bulkNeedReleaseStock[$commodityWarehouse->commodity_id . '_' . $warehouseId] = $releaseStock;
                }
            } else {
                if (!isset($this->needReleaseStock[$commodityWarehouse->commodity_id . '_' . $warehouseId])) {
                    $this->needReleaseStock[$commodityWarehouse->commodity_id . '_' . $warehouseId] = $releaseStock;
                }
            }

            Helper::WriteLog($this->logFile, '需要释放重复锁定的库存:' . $releaseCount);
        }
    }


    public function checkNotLockWhileSuffiency($type)
    {

        Helper::writeLog($this->logFile, '排查是否有库存充足，但未有锁库存的情况' . $type);
        $query = $type == BulkOutboundOrder::class ? BulkOutboundOrder::query() : OutboundOrder::query();
        $orders = $query->where('state', SortableOrder::STATE_WAITING_FOR_SORT)
                ->where('stock_sufficiency', false)
                ->orderBy('confirm_at', 'asc')->get();

        foreach ($orders as $order) {
            $orderItems = $order->items()->get();
            $isSufficiency = true;
            foreach ($orderItems as $item) {    // 获取总数
                $itemTotalCount = $type == BulkOutboundOrder::class ?
                    $item->commodity->warehouseNotTransportMountedCountRealTime($order->warehouse_id) :
                    $item->commodity->totalCountByWarehouse($order->warehouse_id);
                $itemSortingCount = $item->commodity->sortingCountByWarehouse($order->warehouse_id); // 获取锁定数
                if ($item->count > $itemTotalCount - $itemSortingCount) {
                    $isSufficiency = false;
                    break;
                }
            }
            if ($isSufficiency) {
                NotifyServer::sendError('订单' . $type . $order->id .  '库存充足,但未有锁定库存,请检查');
                $order->tryLockStockSufficiency(); //尝试锁订单
            }
        }
    }
}
