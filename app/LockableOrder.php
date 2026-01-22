<?php

namespace App;

use App\Exceptions\LogicException;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Services\Business\BusinessEvents\BusinessEventsInventory;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Internal\Notify\Feishu;
use Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Collection;

/**
 * LockableOrder: 可锁定订单，把订单锁定的相关逻辑抽象到这个类中
 * 订单继承自此类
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
 * @method bool labelImageWatermarkByKafka(string $scene = '')
 * @method bool checkRobotPickable()
 * @property string $order_type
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
        return OutboundOrder::find($orderId);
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

        // 必须在事务中进行检查和锁定，并使用悲观锁防止并发超卖
        DB::transaction(function () use ($commodityNeeds, $orderItems, &$canLockSufficiency, &$lockedResult) {
            // 1. 对涉及的 CommodityWarehouse 库存记录加锁、按 ID 排序
            $commodityIds = array_keys($commodityNeeds);
            sort($commodityIds);

            if (!empty($commodityIds)) {
                CommodityWarehouse::query()
                    ->whereIn('commodity_id', $commodityIds)
                    ->where('warehouse_id', $this->warehouse_id)
                    ->lockForUpdate()
                    ->get();
            }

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
        $errors = [];
        // 验证 item 是否库存充足
        foreach ($this->items as $item) {
            // 有不充足的就停止
            if ($item->refresh()->lock_status != OrderItem::SKU_SUFFINCIENCY) {
                // 库存详情
                list($availableCount, $total, $lockCount) = $item->commodity->getAvailableCount($this->warehouse_id);

                if ($item->count > $availableCount) {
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

                    $errors[] = Helper::trans("lockable-order.is-all-items-has-back-log.lock-failed", [
                        'availableCount' => $availableCount,
                        'total' => $total,
                        'lockCount' => $lockCount,
                        'lockStatus' => $item->lock_status ? Helper::trans("lockable-order.lock-status.{$item->lock_status}") : '',
                        'barcode' => $item->commodity->barCode,
                        'count' => $item->count,
                        'lockedInfo' => $lockedBackLogsStr
                    ]);
                }
            }
        }

        if (!empty($errors)) {
            $errorMsg = implode(PHP_EOL, $errors);
            throw new LogicException($errorMsg);
        }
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
            $lock->release();
            return;
        }

        try {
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
                    $outboundArea = $item->commodity->getOutboundArea($this->warehouse_id);
                    Helper::writeLog('item_lock', $outboundArea);
                    $this->backlogByArea($item, $outboundArea);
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
        } finally {
            // 无论事务是否成功，都要释放锁
            $lock->release();
        }

        // 如果 所有 sku 都有货，则打水印
        try {
            $allSufficiency = $this->items->every(function ($item) {
                return $item->refresh()->lock_status == OrderItem::SKU_SUFFINCIENCY;
            });
            Helper::writeLog('item_lock', 'before call label image watermark');
            Helper::writeLog('item_lock', $allSufficiency);
            Helper::writeLog('item_lock', $this->state);

            if (
                $this->order_type != OutboundOrder::TYPE_TRANSFER && $allSufficiency && in_array($this->state, [ //已分拣之前的状态，需要打水印
                    static::STATE_WAITING_FOR_SORT,
                    static::STATE_SORTING,
                    static::STATE_CONFIRMING,
                    static::STATE_ACCOUNTING_INVENTORY
                ])
            ) {
                $this->checkRobotPickable();
                $this->labelImageWatermarkByKafka();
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
            foreach ($this->items as $item) {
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


    /*
     * 1. 如果发货区域的库存够发，就按照发货区域来生成下架方案
     * 2. 如果发货区域不够发，但另一个区域够发，就转由另一个区域来生成下架方案
     * 3. 如果两个区域加起来才够发，则按照 批次先后顺序来生成下架方案
     */
    public function backlogByArea($item, $area)
    {
        // @codingStandardsIgnoreLine
        Helper::writeLog('item_lock', '发货区域为：' . $area);

        // 先找这个区域的储位
        $containerByArea = $this->getContainerByArea($item->commodity_id, $area);
        // 另一个区域的储位
        $containerByOtherArea = $this->getContainerByArea(
            $item->commodity_id,
            $area == Warehouse::AREA_RACK ? Warehouse::AREA_STACK : Warehouse::AREA_RACK
        );
        Helper::writeLog('item_lock', $containerByArea);

        // 发货区域的可用数量
        $countFreeByArea = $containerByArea->reduce(function ($count, $item) {
            return $count + $item->countFree();
        }, 0);
        Helper::writeLog('item_lock', "{$area}: count free by area:" . $countFreeByArea);

        $countFreeByOtherArea = $containerByOtherArea->reduce(function ($count, $item) {
            return $count + $item->countFree();
        }, 0);
        Helper::writeLog('item_lock', "{$area}: count free by another area:" . $countFreeByArea);

        $item->lock_status = OrderItem::SKU_SUFFINCIENCY;
        Helper::writeLog('item_lock', $item->lock_status);
        $item->save();
        $lock = Commodity::banByConcurrency($item->commodity->id, $this->warehouse_id, 'backlogByOrder');
        if ($countFreeByArea >= $item['count']) {
            WarehouseStorageCommodityBacklog::generate(
                $item->commodity->id,
                $this->warehouse_id,
                $item->count,
                $this->id,
                WarehouseStorageCommodityBacklog::SOURCE_ORDER,
                $containerByArea->pluck('id')->toArray(),
            );
            if ($area == Warehouse::AREA_RACK) {
                $this->areaRack++; // 统计发货区域
            } else {
                $this->areaStack++; // 统计发货区域
            }
        } elseif ($countFreeByOtherArea >= $item['count']) {
            WarehouseStorageCommodityBacklog::generate(
                $item->commodity->id,
                $this->warehouse_id,
                $item->count,
                $this->id,
                WarehouseStorageCommodityBacklog::SOURCE_ORDER,
                $containerByOtherArea->pluck('id')->toArray(),
            );
            if ($area == Warehouse::AREA_RACK) {
                $this->areaStack++; // 统计发货区域
            } else {
                $this->areaRack++; // 统计发货区域
            }
        } elseif ($countFreeByArea + $countFreeByOtherArea >= $item['count']) {
            WarehouseStorageCommodityBacklog::generate(
                $item->commodity->id,
                $this->warehouse_id,
                $item->count,
                $this->id,
                WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            );
            $this->areaStack++; // 统计发货区域
            $this->areaRack++; // 统计发货区域
        } else {
            // 正常来说不会进入这里，如果进入了，发出告警：
            Helper::writeLog('item_lock', "订单{$item->orderable_id} 中的商品:{$item->commodity_id} 总库存充足，但流通区+密集区库存不足以发货，需要排查");
            Feishu::sendNotifyText(
                "订单{$item->orderable_id} 中的商品:{$item->commodity_id} 总库存充足，但流通区+密集区库存不足以发货，需要排查",
                Feishu::LEVEL_ERROR
            );
        }
        Commodity::releaseLock($lock, $item->commodity->id, 'backlogByOrder');
    }

    /**
     * 获得某一个区域的储位
     */
    public function getContainerByArea($commodityId, $area)
    {
        return WarehouseStorage::query()->where([
            'warehouse_id' => $this->warehouse_id,
            'commodity_id' => $commodityId,
            'storage_area' => $area,
        ])->where(function ($query) {
            $query->whereNull('type')
                ->orWhereNotIn('type', [
                    WarehouseStorage::TYPE_TRANSPORT_BOX,
                    WarehouseStorage::TYPE_TRANSPORT_TRUCK,
                ]);
        })->get();
    }
}
