<?php

namespace App\Console\Commands\Ones;

use App\BulkOutboundOrder;
use App\CommodityWarehouse;
use App\Helper;
use App\Jobs\Inventory\OrderBacklogLockJob;
use App\LockableOrder;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\BusinessEvents\BusinessEventsInventory;
use App\Services\Business\Notify\NotifyServer;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use App\WarehouseStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

// @codingStandardsIgnoreStart
class StatisticRepeatLockStockCommoditiesCommand extends Command
{
    protected $signature = 'ones:statistic-repeat-lock-stock-commodities {--fix=0 : 是否修复数据1/是,0/否}';

    protected $description = '临时脚本，统计重复锁库存产生的商品脏数据，并修复库存';
    protected $logFile = 'statistic-repeat-lock-stock-commodities';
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

        // 检查小包商品 sorting_count  --- 开始
        $this->info('开始扫描 commodity_warehouses 表');
        Helper::WriteLog($logFile, '开始扫描 commodity_warehouses 表');

        $fiveMinutesAgo = now()->subMinutes(5);

        foreach ($warehouses as $warehouse) {
            $commodityWarehouses = CommodityWarehouse::query()
                ->with('commodity')
                ->where('warehouse_id', $warehouse->id)
                ->where('sorting_count', '!=', 0)
                ->where('updated_at', '<=', $fiveMinutesAgo)
                ->cursor();
            foreach ($commodityWarehouses as $commodityWarehouse) {
                $this->isNeedRelease($commodityWarehouse, $warehouse->id, $fiveMinutesAgo);
            }
        }
        $this->info('扫描 commodity_warehouses 表完成');
        Helper::writeLog($logFile, '扫描 commodity_warehouses 表完成');
        // 检查小包商品 sorting_count  --- 结束

        $this->checkNotLockWhileSuffiency();

        // 检测订单的下架锁定的情况
        $this->checkOrderBackLog();
    }

    /**
     * 是否需要释放库存
     * @param CommodityWarehouse $commodityWarehouse
     * @param int $warehouseId
     * @param \Carbon\Carbon $fiveMinutesAgo
     */
    public function isNeedRelease($commodityWarehouse, $warehouseId, $fiveMinutesAgo)
    {
        // 创建数据快照，记录当前状态
        $snapshot = [
            'commodity_id' => $commodityWarehouse->commodity_id,
            'warehouse_id' => $warehouseId,
            'original_sorting_count' => $commodityWarehouse->sorting_count,
            'original_updated_at' => $commodityWarehouse->updated_at->format('Y-m-d H:i:s'),
            'snapshot_time' => now()->format('Y-m-d H:i:s')
        ];

        // 查询对应商品「拣货中」、「完成拣货」的订单所需的商品数量，如果锁库数 > 所需数量，则释放重复锁定对的库存
        Helper::WriteLog($this->logFile, "处理商品快照: " . json_encode($snapshot));

        // 使用快照时间作为订单查询的截止时间，确保数据一致性
        $sufficiencyOrders = OutboundOrder::query()
            ->with(['items'])
            ->where('stock_sufficiency', true)
            ->where('warehouse_id', $warehouseId)
            ->where('updated_at', "<=", $snapshot['snapshot_time'])
            ->where(function ($query) use ($fiveMinutesAgo) {
                $query->whereNull('confirm_at')
                    ->orWhere('confirm_at', '<=', $fiveMinutesAgo);
            })
            ->where('user_id', $commodityWarehouse->commodity->user_id)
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
                    BulkOutboundOrder::STATE_WAITING_FOR_MEASUREMENT,
                ]
            )
            ->where(function ($query) use ($commodityWarehouse) {
                $query->whereHas('items', function ($query) use ($commodityWarehouse) {
                    $query->where('commodity_id', $commodityWarehouse->commodity_id);
                });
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
            $order->removeCreateEventListen();
        }
        Helper::WriteLog($this->logFile, '订单所需数量:' . $needCount);

        $sortingCount = $snapshot['original_sorting_count'];
        Helper::WriteLog($this->logFile, 'sorting_count:' . $sortingCount . '-commodity_id:' . $commodityWarehouse->commodity_id . '-warehouse_id:' . $warehouseId);
        $releaseCount = $sortingCount - $needCount;
        if ($releaseCount != 0) {
            // 释放锁定库存
            if ($this->fix) {
                $rowsCount = DB::table('commodity_warehouses')
                    ->where('id', $commodityWarehouse->id)
                    // 使用乐观锁更新，确保数据在处理期间未被修改
                    ->where('sorting_count', $snapshot['original_sorting_count'])
                    ->where('updated_at', $snapshot['original_updated_at'])
                    ->update([
                        'sorting_count' => DB::raw("GREATEST(0, sorting_count - {$releaseCount})"),
                        'updated_at' => now()
                    ]);

                if ($rowsCount > 0) {
                    // 对缺货订单进行重新锁库
                    BusinessEventsInventory::availableIncreaseEvent(
                        $commodityWarehouse->commodity->user_id,
                        $warehouseId,
                        $commodityWarehouse->commodity_id,
                        0
                    );
                }
                $message = "发现sorting count 和 订单需求不一致: " . 'sorting_count:' . $sortingCount . '-commodity_id:' .
                $commodityWarehouse->commodity_id . '-warehouse_id:' . $warehouseId . "-need_count: $needCount";
                Feishu::sendNotifyText($message, Feishu::LEVEL_WARN);
                Helper::WriteLog($this->logFile, $message);
            }
        }
    }

    /**
     * 排查是否有订单在库存充足的情况下，但未有锁库存的情况
     */
    public function checkNotLockWhileSuffiency()
    {
        Helper::writeLog($this->logFile, '排查是否有库存充足，但未有锁库存的情况');
        $orders = OutboundOrder::with(['items.commodity'])->whereIn('state', [
            LockableOrder::STATE_WAITING_FOR_SORT,
            BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX,
            BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
            BulkOutboundOrder::STATE_UNCHARGED,
            BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
            BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
            BulkOutboundOrder::STATE_WAITING_FOR_SHIP,
            BulkOutboundOrder::STATE_WAITING_FOR_TRACKING,
        ])->where('is_transport', false)
            ->where('stock_sufficiency', false)
            ->orderBy('confirm_at', 'asc')->get();

        foreach ($orders as $order) {
            if ($order->isBulkOrder()) {
                $order = BulkOutboundOrder::find($order->id);
            }
            $order->removeCreateEventListen();
            $orderItems = $order->items;
            $isSufficiency = true;
            foreach ($orderItems as $item) {    // 获取总数
                /** @var OrderItem $item */
                $itemTotalCount = $item->commodity->warehouseNotTransportMountedCountRealTime($order->warehouse_id);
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
                        Helper::writeLog($this->logFile, "订单 {$order->id} {$order->orderId} {$order->order_type} 库存充足，但未锁定库存，已由当前脚本进行锁定");
                        Cache::forget($cacheKey);
                    } else {
                        NotifyServer::sendError("订单 {$order->id} {$order->orderId} {$order->order_type} 库存充足,但未有锁定库存,请检查", [
                            Feishu::TAG_STORAGE
                        ]);
                    }
                } else {
                    Helper::writeLog($this->logFile, "订单 {$order->id} {$order->orderId} {$order->order_type} 库存充足，但未锁定库存，第一次发现");
                    Cache::put($cacheKey, now(), 60 * 60 * 24);
                }
            }
        }
    }

    public function checkOrderBackLog()
    {
        Helper::writeLog($this->logFile, "开始检测订单的锁定状态");

        // 找到未完成的，且标记未库存充足的 订单，检查库存锁定是否有异常
        $orders = OutboundOrder::with(['items.commodity'])->whereIn('state', [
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
            BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX,
            BulkOutboundOrder::STATE_WAITING_FOR_MEASUREMENT,
        ])->whereNull('deleted_at')
            ->where('is_transport', false)
            ->where('stock_sufficiency', true)
            ->where('created_at', '>=', '2025-01-01')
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
        $order->removeCreateEventListen();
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
                BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX,
                BulkOutboundOrder::STATE_WAITING_FOR_MEASUREMENT,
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

        /** @var OutboundOrder $order */
        foreach ($orders as $order) {
            Helper::writeLog($this->logFile, "订单：{$order->id},{$order->orderId}，{$order->state}，{$order->created_at}");
            foreach ($order->items as $item) {
                // 如果 sku 为缺货，或者未有标记锁定状态，那么是异常情况
                if (($item->lock_status == null || $item->lock_status == OrderItem::SKU_INSUFFINCIENCY) && $this->isNeedCheck($order)) {
                    $message = "订单：{$order->id},{$order->orderId}，订单库存充足，但商品：{$item->commodity->id}, {$item->commodity->barCode}，但未生成下架方案，由脚本重试";
                    Helper::writeLog($this->logFile, $message);
                    OrderBacklogLockJob::dispatch([$order->id])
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
                    $container = WarehouseStorage::where([
                        'warehouse_id' => $order->warehouse_id,
                        'commodity_id' => $item->commodity->id,
                        'storage_area' => Warehouse::AREA_RACK,
                    ])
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
                    $container = WarehouseStorage::where([
                        'warehouse_id' => $order->warehouse_id,
                        'commodity_id' => $item->commodity->id,
                        'storage_area' => Warehouse::AREA_RACK,
                    ])
                    ->first();
                    if (empty($container) && $item->commodity->getOutboundArea($order->warehouse_id) == Warehouse::AREA_RACK) {
                        $message = "订单：{$order->id},{$order->orderId}，中的商品：{$item->commodity->id}, {$item->commodity->barCode} 锁定状态为：等待补货，但没有占据流通区储位";
                        Helper::writeLog($this->logFile, $message);
                        $messages[] = $message;
                    } else {
                        $countRackFree = $container->countFree(); // 流通区未锁定数量
                        $countStack = $item->commodity->warehouseNotTransportMountedCountRealTime($order->warehouse_id, Warehouse::AREA_STACK);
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
                    // $item->lock_status = OrderItem::SKU_SUFFINCIENCY;
                    // $item->save();
                    Helper::writeLog($this->logFile, $message);
                    $messages[] = $message;
                } elseif ($item->lock_status == OrderItem::SKU_SUFFINCIENCY && $backlogCount != $item->count && $this->isNeedCheck($order)) {
                    $message = "订单：{$order->id},{$order->orderId}，中的商品: {$item->commodity->id}, {$item->commodity->barCode} 数量为：{$item->count},但backlog 中下架方案，锁定数量为：{$backlogCount}";
                    Helper::writeLog($this->logFile, $message);
                    $messages[] = $message;
                }
            }
            $order->removeCreateEventListen();
        }
        return $messages;
    }
}
// @codingStandardsIgnoreEnd
