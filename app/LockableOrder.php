<?php

namespace App;

use App\Exceptions\LogicException;
use App\Jobs\Inventory\CheckingOrderInventoryJob;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\Services\Business\BusinessEvents\BusinessEventsInventory;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Internal\Notify\Feishu;
use Cache;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Redis;
use App\Helper;

/**
 * LockableOrder: 可锁定订单，把订单锁定的相关逻辑抽象到这个类中
 * 大宗和小包订单继承自此类
 * @property int|string $warehouse_id
 * @property bool|null $stock_sufficiency
 * @property Collection|null $items
 * @property int $id
 * @property int $user_id
 * @property string|null $orderId
 * @property int|null $batch_id
 * @method Collection|mixed items()
 * @property string $state
 * @property string $sort_area
 * @property array|null $meta
 * @method trashed()
 * @method bool isThird()
 * @method void markBarcodesToPDFByKafka()
 * @method bool labelImageWatermarkByKafka()
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OrderItem[] $hasManyItems
 */
class LockableOrder extends AppModel
{
    //订单状态
    const STATE_CONFIRMING = 'confirming'; //确认中，用于打印水印。 打印成功，则进入下一状态，否则还原为上一状态
    const STATE_ACCOUNTING_INVENTORY = 'accounting_inventory';
    const STATE_WAITING_FOR_SORT = 'waiting_for_sort';
    const STATE_SORTING = 'sorting';
    const STATE_SORTED = 'sorted';

    // 锁定时间
    const LOCK_ORDER_TIME = 20;

    private $areaRack = 0; // 流通区发货 SKU 数
    private $areaStack = 0; // 密集区发货 SKU 数

    /**
     * 删除订单的锁
     * 要确保订单删除时，没有正在做其他操作
     */
    public function getDeleteLock()
    {
        return $this->orderId . '_delete_lock';
    }

    /**
     * 判断是否小包订单
     * @return bool
     */
    private function isOrder()
    {
        return get_class($this) == OutboundOrder::class;
    }

    /**
     * 获取订单model
     */
    public function getOrder($orderId)
    {
        if ($this->order_type == OutboundOrder::TYPE_OUTBOUND_ORDER) { /** @phpstan-ignore-line */
            return OutboundOrder::find($orderId);
        }
        return BulkOutboundOrder::find($orderId);
    }

    /**
     * @param $commodity_id
     * @param $warehouse_id
     * 判断某个商品库存是否充足
     * return bool
     * 这个函数已经没有必要判断了, canDeduceCount 会判断库存是否充足
     * 但因为会用到 这个函数的返回值，先保留，后续需要审视重构的可能
     */
    public function getAvaiableCount($commodity_id, $warehouse_id)
    {
        if ($this->isOrder()) {
            $commodity = Commodity::withTrashed()->where('id', $commodity_id)->first();
            $totalCount = $commodity->totalCountByWarehouse($warehouse_id);
            $availableCount = $totalCount - $commodity->sortingCountByWarehouse($warehouse_id);
            return $availableCount;
        } else {
            $bulkCommodity = Commodity::find($commodity_id);
            $availableCount = $bulkCommodity->availableCount($warehouse_id);
            return $availableCount;
        }
    }


    /**
     * @param $forceRecount
     * 判断库存是否充足
     * @return array|false
     */
    public function tryLockStockSufficiency($forceRecount = false)
    {
        //进入等待分拣状态的订单，如果成功锁到库存（确认时当前实际库存-sorting_count>=当前订单需要的库存数）则标记有货，否则标记缺货；
        //如果一个订单包含多个SKU，如SKU1有10个，SKU2有5个；
        //假设SKU1剩余可用库存数为10个，而SKU2剩余可用库存数不足5个，则该订单一个库存都锁不了；

        // 订单有可能已经被其他进程锁库了，这里应当读取最新状态
        // 如果已经被锁定，则此时不应该再锁定
        $this->refresh();
        if (true === $this->stock_sufficiency && !$forceRecount) {
            Helper::writeLog('inventory', "订单 {$this->orderId} 已经锁定库存，无需重复锁定");
            return false;
        }

        if ($this->is_transport === true) { // 防御编程：转运订单 无需锁库存
            return false;
        }

        $orderItems = $this->items()->get();
        if (!$orderItems || $orderItems->count() < 1) {
            Helper::writeLog('inventory', "订单 {$this->orderId} 不含商品，无需锁定库存");
            return false;
        }

        Helper::WriteLog('inventory', "order_items:" . json_encode($orderItems));

        $commodityNeeds = [];
        foreach ($orderItems as $item) {
            if (!isset($commodityNeeds[$item->commodity_id])) {
                $commodityNeeds[$item->commodity_id] = 0;
            }
            $commodityNeeds[$item->commodity_id] += $item->count;
        }
        $canLockSufficiency = true;
        $lockedResult = []; // 如果锁库存成功，则返回所有商品的剩余可用库存
        foreach ($commodityNeeds as $_cId => $_needCount) {
            $commodity = Commodity::find($_cId);
            if (!$commodity->canDeduceCount($_needCount, $this->warehouse_id, false)) {
                Helper::WriteLog('inventory', "订单 {$this->orderId} 商品 {$_cId} 可用库存不足，锁库失败");
                $canLockSufficiency = false;
                break;
            }

            $availableCount = $this->getAvaiableCount($_cId, $this->warehouse_id);
            Helper::WriteLog('inventory', "orderId:{$this->orderId}  availableCount:" . $availableCount . 'needCount:' . $_needCount . 'commodity_id:' . $_cId . 'warehouse_id:' . $this->warehouse_id);
            if ($availableCount < $_needCount) {
                Helper::WriteLog('inventory', "订单 {$this->orderId} 商品 {$_cId} 可用库存不足, 锁库失败");
                $canLockSufficiency = false;
                break;
            }
            $lockedResult[$_cId] = [
                'leftAvailableCount' => $availableCount - $_needCount,
            ];
            Helper::writeLog('inventory', "订单 {$this->orderId} 商品 {$_cId} 库存充足，锁库后剩余可用库存 {$lockedResult[$_cId]['leftAvailableCount']}");
        }
        \DB::transaction(function () use ($orderItems, $canLockSufficiency) {
            if ($canLockSufficiency) {
                foreach ($orderItems as $item) {
                    $item->commodity->addSortingCount(
                        $item->count,
                        $this->warehouse_id
                    );
                }
                $this->stock_sufficiency = true;
            } else {
                $this->stock_sufficiency = false; //缺货也必须要记录
            }
            $this->save();
        });

        if (true === $this->stock_sufficiency) {
            Helper::WriteLog('inventory', "{$this->orderId}, 锁库存成功");
            Helper::WriteLog('inventory', $lockedResult);
            return $lockedResult;
        }
        Helper::WriteLog('inventory', "{$this->orderId} 锁库存失败");
        return [];
    }


    /**
     * @return void
     * 解除锁定
     */
    public function freeStockSufficiency()
    {
        \DB::transaction(function () {
            if (true === $this->stock_sufficiency) {
                $this->items->each(function ($item) {
                    $item->commodity->deduceSortingCount(
                        $item->count,
                        $this->warehouse_id
                    );
                    BusinessEventsInventory::availableIncreaseEvent($this->user_id, $this->warehouse_id, $item->commodity_id, 5);
                });
            }
            $this->stock_sufficiency = null;
            $this->save();
        });
    }


    /**
     * 订单是否库存充足。
     * @return bool|null
     */
    public function isStockSufficiency(): ?bool
    {
        // ***注意! 当订单处于未确认等情况下，只能返回null，无法返回true or false
        // ***所以，判断是否库存充足，必须用 是否 === bool
        $r = $this->stock_sufficiency;
        if (is_null($r)) {
            return null;
        }
        return $r;
    }

    /**
     * 订单 item 是否库存充足
     * @return void
     */
    public function isAllItemsHasBackLog()
    {
        // 验证 item 是否库存充足
        foreach ($this->items as $item) {
            // 有不充足的就停止
            if ($item->refresh()->lock_status != OrderItem::SKU_SUFFINCIENCY) {
                // 查询商品被哪些业务锁定
                $lockedBackLogs = WarehouseStorageCommodityBacklog::query()
                    ->where('commodity_id', $item->commodity_id)
                    ->where('warehouse_id', $this->warehouse_id)
                    ->where('source_id', '<>', $this->id)
                    ->where('status', WarehouseStorageCommodityBacklog::STATUS_DRAFT)
                    ->get();

                $lockedBackLogsStr = '';
                if ($lockedBackLogs->count() > 0) {
                    // 拼接锁定的业务类型、业务单号、锁定数量
                    $lockedBackLogsStr = '';
                    /** @var WarehouseStorageCommodityBacklog $lockedBackLog */
                    foreach ($lockedBackLogs as $lockedBackLog) {
                        $lockedBackLogsStr .= Helper::trans('lockable-order.locked-backlog.info', [
                            'source' => $lockedBackLog->source,
                            'source_id' => $lockedBackLog->source_id,
                            'count' => $lockedBackLog->count
                        ]);
                    }
                }

                throw new LogicException(Helper::trans("lockable-order.is-all-items-has-back-log.lock-failed", [
                    'barcode' => $item->commodity->barCode,
                    'count' => $item->count,
                    'lockedInfo' => $lockedBackLogsStr
                ]));
            }
        }
    }

    /**
     * 库存核算中的订单，变更为确认状态
     */
    public function fireConfirmedEvent()
    {
        $queue = 'inventory_';
        $i = (int)substr($this->user_id, -1);
        if ($i == 0 || ($i % 2) === 0) {
            $queue .= '2';
        } else {
            $queue .= '1';
        }
        Helper::writeLog('inventory', 'CheckingOrderInventoryJob queue:' . $queue);

        $order = $this->getOrder($this->id);
        Helper::writeLog('inventory', 'CheckingOrderInventoryJob queue:' . json_encode($order->getAttributes()));


        CheckingOrderInventoryJob::dispatch($order, Helper::getCurrentRequestUUidAndUserAndRoleName())
            ->onQueue($queue)
            ->afterCommit();
    }

    //开始分拣
    public function startSort()
    {
        if (true !== $this->isStockSufficiency()) {
            throw new LogicException(
                Helper::trans("exceptions.not-enough-inventory-for", ['key' => $this->orderId])
            );
        }
    }

    //取消分拣
    public function cancelSort()
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);
        $this->batch_id = null;
    }


    // 完成分拣
    public function finishSort()
    {
    }


    // 取消确认
    public function cancelConfirm()
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);
    }


    public function validTryLockItem()
    {
        // 1, 如果订单有某个 sku 总库存不足，也就是订单为缺货，则不生成下架方案
        if ($this->refresh()->stock_sufficiency !== true) {
            Helper::writeLog('item_lock', "订单：{$this->orderId}, {$this->id} 为缺货，不生成下架方案");
            return false;
        }
        if ($this->is_transport === true) {
            Helper::writeLog('item_lock', "订单：{$this->orderId}, {$this->id} 为转运订单，不生成下架方案");
            return false;
        }
        return true;
    }

    /**
     * 1. 对于流通区发货的SKU，在确认时，就为其锁定库存(生成下架方案)
     * 2. 根据每个订单商品的发货区域标记订单的发货区域为：stack/密集区,rack/流通区,mix/混合区
     */
    public function tryLockItems()
    {
        Helper::writeLog('item_lock', 'into try lock item');

        if (!$this->validTryLockItem()) {
            return;
        }

        $lock = Cache::lock($this->getDeleteLock(), self::LOCK_ORDER_TIME);
        try {
            $lock->block(10);  // 如果这里拿不到锁，则说明订单可能正被删除，等待10秒
        } catch (LockTimeoutException $e) {
            Helper::writeLog('item_lock', "订单：{$this->orderId}, {$this->id} 无法拿到删除锁");
            // @codingStandardsIgnoreLine
            Feishu::sendNotifyText('订单：' . $this->orderId . ' 无法拿到删除锁');
            return;
        }

        // 运行到这里，拿到锁了，再次确认下，如果订单删除了，则无需继续
        if ($this->refresh()->trashed()) {
            Helper::writeLog('item_lock', "订单：{$this->orderId}, {$this->id} 已经被删除了");
            return;
        }

        \DB::transaction(function () {
            foreach ($this->items as $item) {
                if ($item->refresh()->lock_status == OrderItem::SKU_SUFFINCIENCY) {
                    Helper::writeLog('item_lock', "订单：{$this->orderId}, {$this->id} sku: {$item->commodity->barCode} 库存已经标记充足，跳过");
                    continue;
                }
                if ($item->backlogs()->isNotEmpty()) {
                    Helper::writeLog('item_lock', "订单：{$this->orderId}, {$this->id} sku: {$item->commodity->barCode} 已经存在下架方案，跳过");
                    continue;
                }
                Helper::writeLog('item_lock', $item);
                // sku 为流通区发货的情况
                if ($item->commodity->getOutboundArea($this->warehouse_id) == Warehouse::AREA_RACK) {
                    $this->backlogByRack($item);
                } else {
                    // 走到这里是密集区发货，且订单整体来说是有货( stock_suffiency = true )的情况，那么密集区是够发的，可以直接生成下架方案
                    $this->backlogByStack($item);
                }
            }

            // 流通区拣货
            if (0 != $this->areaRack && 0 == $this->areaStack) {
                $this->sort_area = OutboundOrder::SORT_AREA_RACK;
                // 密集区拣货
            } elseif (0 != $this->areaStack && 0 == $this->areaRack) {
                $this->sort_area = OutboundOrder::SORT_AREA_STACK;
                // 混合拣货
            } elseif (0 != $this->areaRack && 0 != $this->areaStack) {
                $this->sort_area = OutboundOrder::SORT_AREA_MIX;
            }
            $this->save();
        });

        $lock->release();

        // 如果 所有 sku 都有货，则打水印
        try {
            $allSufficiency = $this->items->every(function ($item) {
                return $item->refresh()->lock_status == OrderItem::SKU_SUFFINCIENCY;
            });
            Helper::writeLog('item_lock', 'before call label image watermark');
            Helper::writeLog('item_lock', $allSufficiency);
            Helper::writeLog('item_lock', $this->state);

            if ($allSufficiency) {  // 如果订单充足了，取消掉补货任务 https://github.com/zipto/backend-app/issues/3015
                $this->cancelSupply();
            }

            if (
                $allSufficiency && in_array($this->state, [ //已分拣之前的状态，需要打水印
                    static::STATE_WAITING_FOR_SORT,
                    static::STATE_SORTING,
                    static::STATE_CONFIRMING,
                    static::STATE_ACCOUNTING_INVENTORY
                ])
            ) {
                if ($this->order_type == OutboundOrder::TYPE_OUTBOUND_ORDER) { /** @phpstan-ignore-line */
                    $this->checkRobotPickable(); /** @phpstan-ignore-line */
                    $this->labelImageWatermarkByKafka();
                } else {
                    $this->checkRobotPickable(); /** @phpstan-ignore-line */
                    if ($this->isThird()) {
                        $this->markBarcodesToPDFByKafka();
                    }
                }
            }
        } catch (LogicException $e) {
            Helper::writeLog('item_lock', $e->getMessage());
        }
    }

    /**
     * 当订单撤回草稿/删除时，需要释放占用库存
     */
    public function cancelBackLog()
    {
        \DB::transaction(function () {
            foreach ($this->hasManyItems as $item) {
                WarehouseStorageCommodityBacklog::cancelByCondition([
                    'commodity_id' => $item->commodity->id,
                    'warehouse_id' => $this->warehouse_id,
                    'source_id' => $this->id,
                ]);
                $item->lock_status = null;
                $item->save();
            }
        });
    }

    public static function boot()
    {
        parent::boot();

        // 对于需要锁库存的订单，恢复订单需要重新确定有货|无货状态，并尝试锁库存
        self::restored(function ($order) {
            \DB::transaction(function () use ($order) {
                if ($order instanceof OutboundOrder || $order->is_transport === false) {
                    $order->tryLockStockSufficiency();
                    $order->tryLockItems();
                }
            });
        });
    }

    /**
     * 流通区生成下架方案
     * @param mixed $item
     * @throws Exceptions\InventoryException
     * @throws LogicException
     */
    public function backlogByRack(mixed $item)
    {
        // @codingStandardsIgnoreLine
        Helper::writeLog('item_lock', 'sku 为流通区发货的情况');
        $containerRack = $this->getContainerRack($item->commodity_id);
        Helper::writeLog('item_lock', $containerRack);
        if (empty($containerRack)) {
            // @codingStandardsIgnoreLine
            $message = "订单：{$this->orderId}, {$this->id} sku: {$item->commodity->barCode} 为流通区发货，未找到流通区储位";
            Helper::writeLog('item_lock', $message);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $message
            ]));
        }
        $countRackFree = $containerRack->countFree(); // 流通区未锁定数量
        Helper::writeLog('item_lock', $countRackFree);

        $containerStacks = $this->getContainerStacks($item->commodity_id);
        $containerStacksFree = 0; // 统计密集区可用数量
        foreach ($containerStacks as $containerStack) {
            $containerStacksFree += $containerStack->countFree();
        }

        // 如果流通区不够，密集区够，转由密集区发货：https://github.com/zipto/backend-app/issues/2826
        if ($countRackFree < $item['count'] && $containerStacksFree >= $item['count']) {
            // @codingStandardsIgnoreLine
            Helper::writeLog('item_lock', "订单{$this->orderId} 的商品：{$item->commodity_id}，订单需要库存:{$item['count']} 流通区可用库存为：{$countRackFree}，密集区可用库存为：{$containerStacksFree}，转由密集区发货");

            $field = "{$item->commodity_id}-{$this->warehouse_id}";
            if (!Redis::hexists("container_supply", $field)) {
                Redis::hset("container_supply", $field, now()->timestamp); // 记录第一次转密集区补货的时间
            }
            $this->backlogByStack($item);
        } elseif ($containerRack->maxcount < $item['count']) { // 超过储位上线
            $item->lock_status = OrderItem::SKU_CONTAINER_INSUFFINCIENCY;
            $item->save();
            Helper::writeLog('item_lock', $item->lock_status);
        } elseif ($countRackFree < $item['count'] && $containerStacksFree + $countRackFree >= $item['count']) { // 流通区 和 密集区各自都不够，但是加起来是够的，那么为 等待补货
            // 4. 流通区未锁定库存不足，但是流通区+密集区满足需求，状态置为：等待补货
            $item->lock_status = OrderItem::SKU_WAIT_SUPPLY;
            $item->save();
            Helper::writeLog('item_lock', $item->lock_status);
        } else {
            // 5. 逻辑走到这里，应当是库存充足，生成下架方案
            $item->lock_status = OrderItem::SKU_SUFFINCIENCY;
            Helper::writeLog('item_lock', $item->lock_status);
            $item->save();
            $lock = Commodity::banByConcurrency($item->commodity->id, $this->warehouse_id, 'tryLockRack');
            WarehouseStorageCommodityBacklog::generate(
                $item->commodity->id,
                $this->warehouse_id,
                $item->count,
                $this->id,
                $this->order_type == OutboundOrder::TYPE_OUTBOUND_ORDER ? WarehouseStorageCommodityBacklog::SOURCE_ORDER : /** @phpstan-ignore-line */
                    WarehouseStorageCommodityBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER
            );
            Commodity::releaseLock($lock, $item->commodity->id, 'tryLockRack');
            $this->areaRack++; // 统计发货区域
        }
    }

    /**
     * 密集区生成下架方案
     * @param mixed $item
     * @throws Exceptions\InventoryException
     * @throws LogicException
     */
    public function backlogByStack(mixed $item)
    {
        $item->lock_status = OrderItem::SKU_SUFFINCIENCY;
        Helper::writeLog('item_lock', $item->lock_status);
        $item->save();
        $lock = Commodity::banByConcurrency($item->commodity->id, $this->warehouse_id, 'tryLockStack');
        WarehouseStorageCommodityBacklog::generate(
            $item->commodity->id,
            $this->warehouse_id,
            $item->count,
            $this->id,
            $this->order_type == OutboundOrder::TYPE_OUTBOUND_ORDER ? WarehouseStorageCommodityBacklog::SOURCE_ORDER : /** @phpstan-ignore-line */
                WarehouseStorageCommodityBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER,
            [],
            Warehouse::AREA_STACK
        );
        Commodity::releaseLock($lock, $item->commodity->id, 'tryLockStack');
        $this->areaStack++; // 统计发货区域
    }

    /**
     * 获得某个商品的流通区储位
     * 返回单个储位
     */
    public function getContainerRack($commodityId)
    {
        return WarehouseStorage::query()->where([
            'warehouse_id' => $this->warehouse_id,
            'commodity_id' => $commodityId,
            'storage_area' => Warehouse::AREA_RACK,
        ])->where(function ($query) {
            $query->whereNull('type')
                ->orWhereNotIn('type', [
                    WarehouseStorage::TYPE_TRANSPORT_BOX,
                    WarehouseStorage::TYPE_TRANSPORT_TRUCK,
                ]);
        })->first();
    }

    /**
     * 获得某个商品的 密集区储位，返回集合
     */
    public function getContainerStacks($commodityId)
    {
        return WarehouseStorage::query()->where([
            'warehouse_id' => $this->warehouse_id,
            'commodity_id' => $commodityId,
            'storage_area' => Warehouse::AREA_STACK,
        ])->where(function ($query) {
            $query->whereNull('type')
                ->orWhereNotIn('type', [
                    WarehouseStorage::TYPE_TRANSPORT_BOX,
                    WarehouseStorage::TYPE_TRANSPORT_TRUCK,
                ]);
        })->get();
    }

    /**
     * 取消该订单的补货
     * @return void
     */
    public function cancelSupply(): void
    {
        WarehouseStorageTask::where([
            'source_id' => $this->id,
            'status' => WarehouseStorageTask::STATUS_DRAFT
        ])->each(function ($task) {
            Helper::writeLog('inventory', 'cancel supply task: ' . $task->id);
            $task->runEvent('cancel');
        });
    }
}
