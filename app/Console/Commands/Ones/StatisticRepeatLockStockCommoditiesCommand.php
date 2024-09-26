<?php

namespace App\Console\Commands\Ones;

use App\BulkCommodityWarehouse;
use App\BulkOutboundOrder;
use App\BulkWarehouseStorage;
use App\CommodityWarehouse;
use App\Helper;
use App\Jobs\Inventory\OrderBacklogLockJob;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\Feishu;
use App\Services\Notify\NotifyServer;
use App\LockableOrder;
use App\Warehouse;
use App\WarehousesStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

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

        // 检查大宗商品 sorting_count  --- 开始
        $this->info('扫描大宗商品');
        Helper::WriteLog($logFile, '扫描大宗商品');
        foreach ($warehouses as $warehouse) {
            $bulkCommodityWarehouses = BulkCommodityWarehouse::query()
                ->with('commodity')
                ->where('warehouse_id', $warehouse->id)
                ->where('sorting_count', '>', 0)
                ->cursor();
            foreach ($bulkCommodityWarehouses as $bulkCommodityWarehouse) {
                $this->isNeedRelease($bulkCommodityWarehouse, $warehouse->id, BulkOutboundOrder::class);
            }
        }
        $this->info('大宗商品统计完成');
        Helper::writeLog($logFile, '大宗商品统计数据：');
        Helper::writeLog($logFile, $this->bulkNeedReleaseStock);

        // 检查大宗商品 sorting_count  --- 结束

        // 检查小包商品 sorting_count  --- 开始
        $this->info('扫描小包商品');
        Helper::WriteLog($logFile, '扫描小包商品');
        foreach ($warehouses as $warehouse) {
            $commodityWarehouses = CommodityWarehouse::query()
                ->with('commodity')
                ->where('warehouse_id', $warehouse->id)
                ->where('sorting_count', '>', 0)
                ->cursor();
            foreach ($commodityWarehouses as $commodityWarehouse) {
                $this->isNeedRelease($commodityWarehouse, $warehouse->id, OutboundOrder::class);
            }
        }
        $this->info('小包商品统计完成');
        Helper::writeLog($logFile, '小包商品统计数据：');
        Helper::writeLog($logFile, $this->needReleaseStock);
        // 检查小包商品 sorting_count  --- 结束

        $this->checkNotLockWhileSuffiency(BulkOutboundOrder::class);
        $this->checkNotLockWhileSuffiency(OutboundOrder::class);

        // 检测订单的下架锁定的情况
        $this->checkOrderBackLog();
    }

    /**
     * @param $commodityWarehouse
     * @param $warehouseId
     * 是否需要释放库存
     * return bool
     */
    public function isNeedRelease($commodityWarehouse, $warehouseId, $type)
    {
        $time = date('Y-m-d H:i:s');
        // 查询对应商品「拣货中」、「完成拣货」的订单所需的商品数量，如果锁库数 > 所需数量，则释放重复锁定对的库存
        Helper::WriteLog($this->logFile, '判断锁库数是否大于所需数量:');
        if (BulkOutboundOrder::class == $type) {
            $stockLink = 'https://portal.zipto.cn/admin/bulk-commodity-stocks?perPage=50&page=1&barCode=';
            $ordersLink = 'https://portal.zipto.cn/admin/bulk-outbound-orders?perPage=20&page=1&SKU=';
            $query = BulkOutboundOrder::query();
        } else {
            $stockLink = 'https://portal.zipto.cn/admin/warehouse-commodities?perPage=50&page=1&barCode=';
            $ordersLink = 'https://portal.zipto.cn/admin/outbound-orders?perPage=50&page=1&SKU=';
            $query = OutboundOrder::query();
        }
        $sufficiencyOrders = $query->with('items')
            ->where('stock_sufficiency', true)
            ->where('warehouse_id', $warehouseId)
            ->where('updated_at', "<=", $time)
            ->whereIn(
                'state',
                [
                    BulkOutboundOrder::STATE_SORTING,
                    BulkOutboundOrder::STATE_SORTED,
                    BulkOutboundOrder::STATE_UNCHARGED,
                    BulkOutboundOrder::STATE_CHARGING,
                    BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY,
                    BulkOutboundOrder::STATE_CONFIRMING,
                    BulkOutboundOrder::STATE_WAITING_FOR_SORT,
                    BulkOutboundOrder::STATE_WAITING_FOR_SHIP,
                    BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX,
                    BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                    BulkOutboundOrder::STATE_WAITING_FOR_TRACKING,
                    BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
                    BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
                ]
            )
            ->whereHas('items', function ($query) use ($commodityWarehouse) {
                $query->where('commodity_id', $commodityWarehouse->commodity_id);
            })
            ->get();

        $needCount = 0;
        foreach ($sufficiencyOrders as $order) {
            $orderItems = $order->items;
            foreach ($orderItems as $item) {
                if ($item->commodity_id == $commodityWarehouse->commodity_id) {
                    $needCount += $item->count;
                }
            }
        }
        Helper::WriteLog($this->logFile, '订单所需数量:' . $needCount);

        $sortingCount = $commodityWarehouse->sorting_count;
        if ($sortingCount != $needCount) {
            // 从获取 $commodityWarehouse 时，到此刻也许已经有其他进程释放了库存，获取最新的 sorting_count
            $sortingCount = $commodityWarehouse->refresh()->sorting_count;
        }
        Helper::WriteLog($this->logFile, 'sorting_count:' . $sortingCount . '-commodity_id:' . $commodityWarehouse->commodity_id . '-warehouse_id:' . $warehouseId);
        $releaseCount = $sortingCount - $needCount;
        if ($releaseCount != 0) {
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
                BusinessEventsInventory::availableIncreaseEvent($commodityWarehouse->commodity->user_id,
                    $warehouseId, $commodityWarehouse->commodity_id, 0);
            }

            if (BulkOutboundOrder::class == $type) {
                if (!isset($this->bulkNeedReleaseStock[$commodityWarehouse->commodity_id . '_' . $warehouseId])) {
                    $this->bulkNeedReleaseStock[$commodityWarehouse->commodity_id . '_' . $warehouseId] = $releaseStock;
                }
            } else {
                if (!isset($this->needReleaseStock[$commodityWarehouse->commodity_id . '_' . $warehouseId])) {
                    $this->needReleaseStock[$commodityWarehouse->commodity_id . '_' . $warehouseId] = $releaseStock;
                }
            }

            $message = "发现sorting count 和 订单需求不一致: " . 'sorting_count:' . $sortingCount . '-commodity_id:' .
                $commodityWarehouse->commodity_id . '-warehouse_id:' . $warehouseId . "-need_count: $needCount";
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, [
                Feishu::TAG_STORAGE
            ]);
            Helper::WriteLog($this->logFile, $message);
        }
    }


    /**
     * @param $type
     * 排查是否有订单在库存充足的情况下，但未有锁库存的情况
     */
    public function checkNotLockWhileSuffiency($type)
    {
        Helper::writeLog($this->logFile, '排查是否有库存充足，但未有锁库存的情况' . $type);
        $query = $type == BulkOutboundOrder::class ? BulkOutboundOrder::query() : OutboundOrder::query();
        $orders = $query->whereIn('state', [
            LockableOrder::STATE_WAITING_FOR_SORT,
            BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX,
            BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
            BulkOutboundOrder::STATE_UNCHARGED,
            BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
            BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
            BulkOutboundOrder::STATE_WAITING_FOR_SHIP,
            BulkOutboundOrder::STATE_WAITING_FOR_TRACKING,
        ])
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
                // 判断：现有库存 - sorting_count 占用后，还有没有足够库存
                if ($item->count > $itemTotalCount - $itemSortingCount) {
                    $isSufficiency = false;
                    break;
                }
                // 判断： 现有库存 - 下架方案 占用后，还有没有足够库存
                if (!$item->commodity->canDeduceCount($item->count, $order->warehouse_id, false)) {
                    $isSufficiency = false;
                    break;
                }
            }

            if ($isSufficiency) {
                // 因为当商品增加库存时，需要60s后才触发 AvaiInventoryIncreaseJob 任务
                // 很可能运行到这里，库存已经充足，但因为还未触发 AvaiInventoryIncreaseJob 任务，所以库存未锁定
                // 所以这里利用缓存判断，如果第一次发现库存充足但未锁定，先不处理，避免误报
                // 后续再次发现，先尝试锁库存，如锁定不成功，再进行报警
                $cacheKey = "NOT_LOCK_ORDER_{$order->id}";
                if (Cache::has($cacheKey)) {
                    $order->tryLockStockSufficiency(); //尝试锁订单
                    if ($order->stock_sufficiency) {
                        Helper::writeLog($this->logFile, '订单' . $type . $order->id . '库存充足，但未锁定库存，已由当前脚本进行锁定');
                        Cache::forget($cacheKey);
                    } else {
                        NotifyServer::sendError('订单' . $type . $order->id . '库存充足,但未有锁定库存,请检查', [
                            Feishu::TAG_STORAGE
                        ]);
                    }
                } else {
                    Helper::writeLog($this->logFile, '订单' . $type . $order->id . '库存充足，但未锁定库存，第一次发现');
                    Cache::put($cacheKey, now(), 60 * 60 * 24);
                }
            }
        }
    }

    public function checkOrderBackLog()
    {
        Helper::writeLog($this->logFile, "开始检测订单的锁定状态");

        // 找到未完成的，且标记未库存充足的 小包订单，检查库存锁定是否有异常
        $orders = OutboundOrder::whereIn('state', [
            OutboundOrder::STATE_SORTING,
            OutboundOrder::STATE_SORTED,
            OutboundOrder::STATE_UNCHARGED,
            OutboundOrder::STATE_CHARGING,
            OutboundOrder::STATE_WAITING_FOR_SORT
        ])->whereNull('deleted_at')
            ->where('stock_sufficiency', true)
            ->where('created_at', '>=', '2023-01-01')
            ->orderBy('confirm_at', 'asc')->cursor();

        $messages = $this->checkOrderBackLogDetail($orders);

        Helper::writeLog($this->logFile, "检查订单锁定状态完成");
        if (!empty($messages)) {
            NotifyServer::sendError("检查订单锁定状态异常\n" . implode("\n", $messages), [
                Feishu::TAG_STORAGE,
            ]);
        }

        // 找到未完成的，且标记未库存充足的 大宗订单，检查库存锁定是否有异常
        $orders = BulkOutboundOrder::whereIn('state', [
            BulkOutboundOrder::STATE_SORTING,
            BulkOutboundOrder::STATE_SORTED,
            BulkOutboundOrder::STATE_UNCHARGED,
            BulkOutboundOrder::STATE_CHARGING,
            BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY,
            BulkOutboundOrder::STATE_CONFIRMING,
            BulkOutboundOrder::STATE_WAITING_FOR_SORT,
            BulkOutboundOrder::STATE_WAITING_FOR_SHIP,
            BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
            BulkOutboundOrder::STATE_WAITING_FOR_TRACKING,
            BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
            BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
        ])->whereNull('deleted_at')
            ->where('is_transport', false)
            ->where('stock_sufficiency', true)
            ->where('created_at', '>=', '2023-01-01')
            ->orderBy('confirm_at', 'asc')->cursor();

        $messages = $this->checkOrderBackLogDetail($orders);

        Helper::writeLog($this->logFile, "检查订单锁定状态完成");
        if (!empty($messages)) {
            NotifyServer::sendError("检查订单锁定状态异常\n" . implode("\n", $messages), [
                Feishu::TAG_STORAGE,
            ]);
        }
    }

    public function isNeedCheck(OutboundOrder|BulkOutboundOrder $order)
    {
        $order->refresh();
        if (
            $order->deleted_at !== null || !in_array($order->state, [
                BulkOutboundOrder::STATE_SORTING,
                BulkOutboundOrder::STATE_SORTED,
                BulkOutboundOrder::STATE_UNCHARGED,
                BulkOutboundOrder::STATE_CHARGING,
                BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY,
                BulkOutboundOrder::STATE_CONFIRMING,
                BulkOutboundOrder::STATE_WAITING_FOR_SORT,
                BulkOutboundOrder::STATE_WAITING_FOR_SHIP,
                BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                BulkOutboundOrder::STATE_WAITING_FOR_TRACKING,
                BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
                BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
            ])
        ) {
            return false;
        }
        return true;
    }

    /**
     * @param $orders
     * @return array
     */
    public function checkOrderBackLogDetail($orders): array
    {
        $messages = [];

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                // 如果 sku 为缺货，或者未有标记锁定状态，那么是异常情况
                if (($item->lock_status == null || $item->lock_status == OrderItem::SKU_INSUFFINCIENCY) && $this->isNeedCheck($order)) {
                    $message = "订单：{$order->id},{$order->orderId}，订单库存充足，但商品：{$item->commodity->id}, {$item->commodity->barCode}，但未生成下架方案，由脚本重试";
                    Helper::writeLog($this->logFile, $message);
                    OrderBacklogLockJob::dispatch([$order->id], $order::class)
                        ->onQueue(BusinessEventsInventory::getQueue($order->user_id));
                    $messages[] = $message;
                } elseif ($item->lock_status == OrderItem::SKU_CONTAINER_INSUFFINCIENCY) {
                    // 如果sku为超过储位上限，一定是流通区发货，且发货数量一定要大于储位最大容量
                    $area = $item->commodity->getOutboundArea($order->warehouse_id);
                    if ($area !== Warehouse::AREA_RACK) {
                        $message = "订单：{$order->id},{$order->orderId}，中的商品：{$item->commodity->id}, {$item->commodity->barCode} 锁定状态为：超过储位上限，但发货区域不是流通区";
                        Helper::writeLog($this->logFile, $message);
                        $messages[] = $message;
                    }
                    $container = WarehousesStorage::where([
                        'warehouse_id' => $order->warehouse_id,
                        'commodity_id' => $item->commodity->id,
                        'storage_area' => Warehouse::AREA_RACK,
                    ])->withoutGlobalScope(DataTypeScope::class) // 这样不管是大宗还是小包储位，都可以查到
                    ->first();
                    if (empty($container)) {
                        $message = "订单：{$order->id},{$order->orderId}，中的商品：{$item->commodity->id}, {$item->commodity->barCode} 锁定状态为：超过储位上限，但流通区没有占据储位";
                        Helper::writeLog($this->logFile, $message);
                        $messages[] = $message;
                    } elseif ($container->maxcount >= $item->count) {
                        $message = "订单：{$order->id},{$order->orderId}，中的商品：{$item->commodity->id}, {$item->commodity->barCode} 锁定状态为：超过储位上限，但发货数量为：{$item->count}，储位最大容量为：{$container->maxcount}";
                        Helper::writeLog($this->logFile, $message);
                        $messages[] = $message;
                    }
                } elseif ($item->lock_status == OrderItem::SKU_WAIT_SUPPLY) {
                    $container = WarehousesStorage::where([
                        'warehouse_id' => $order->warehouse_id,
                        'commodity_id' => $item->commodity->id,
                        'storage_area' => Warehouse::AREA_RACK,
                    ])->withoutGlobalScope(DataTypeScope::class) // 这样不管是大宗还是小包储位，都可以查到
                    ->first();
                    if (empty($container) && $item->commodity->getOutboundArea($order->warehouse_id) == Warehouse::AREA_RACK) {
                        $message = "订单：{$order->id},{$order->orderId}，中的商品：{$item->commodity->id}, {$item->commodity->barCode} 锁定状态为：等待补货，但没有占据流通区储位";
                        Helper::writeLog($this->logFile, $message);
                        $messages[] = $message;
                    } else {
                        $countRackFree = $container->countFree(); // 流通区未锁定数量
                        $countStack = $order instanceof OutboundOrder ?
                            $item->commodity->totalCountByWarehouse($order->warehouse_id, Warehouse::AREA_STACK) :
                            $item->commodity->warehouseNotTransportMountedCountRealTime($order->warehouse_id, Warehouse::AREA_STACK);
                        if ($item->count < $countRackFree || $item->count > $countRackFree + $countStack) {
                            $message = "订单：{$order->id},{$order->orderId}，中的商品：{$item->commodity->id}, {$item->commodity->barCode} 锁定状态为：等待补货，但发货数量为：{$item->count}，流通区未锁定数量为：{$countRackFree}，密集区数量为：{$countStack}";
                            Helper::writeLog($this->logFile, $message);
                            $messages[] = $message;
                        }
                    }
                }

                // 校验一下 backlog 表锁定数量是否正确
                $backlogCount = $item->backlogs()->sum('count');
                if (
                    in_array($item->lock_status, [null, OrderItem::SKU_INSUFFINCIENCY, OrderItem::SKU_CONTAINER_INSUFFINCIENCY, OrderItem::SKU_WAIT_SUPPLY]) &&
                    $backlogCount > 0 && $this->isNeedCheck($order)
                ) {
                    $message = "订单：{$order->id},{$order->orderId}，中的商品：{$item->commodity->id}, {$item->commodity->barCode} 锁定状态为：
                        {$item->lock_status}，但 backlog 中已有下架方案，数量为：{$backlogCount}";
                    Helper::writeLog($this->logFile, $message);
                    $messages[] = $message;
                } elseif ($item->lock_status == OrderItem::SKU_SUFFINCIENCY && $backlogCount != $item->count && $this->isNeedCheck($order)) {
                    $message = "订单：{$order->id},{$order->orderId}，中的商品: {$item->commodity->id}, {$item->commodity->barCode} 数量为：{$item->count},但backlog 中下架方案，锁定数量为：{$backlogCount}";
                    Helper::writeLog($this->logFile, $message);
                    $messages[] = $message;
                }
            }
        }
        return $messages;
    }
}
