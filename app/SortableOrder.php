<?php

namespace App;

use App\Exceptions\LogicException;
use App\Jobs\Inventory\CheckingOrderInventoryJob;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\Lock\SimpleRoughLock;
use Illuminate\Database\Eloquent\Collection;

/**
 * 分拣类，在此类中处理分拣逻辑，尽可能屏蔽大宗和小包的差异
 * 大宗和小包订单继承自此类
 * @property int|string $warehouse_id
 * @property bool|null $stock_sufficiency
 * @property Collection|null $items
 * @property int $user_id
 * @property string|null $orderId
 * @property int|null $batch_id
 * @method Collection|mixed items()
 * @property string $state
 */
class SortableOrder extends AppModel
{
    //订单状态
    const STATE_CONFIRMING = 'confirming'; //确认中，用于打印水印。 打印成功，则进入下一状态，否则还原为上一状态
    const STATE_ACCOUNTING_INVENTORY = 'accounting_inventory';
    const STATE_WAITING_FOR_SORT = 'waiting_for_sort';
    const STATE_SORTING = 'sorting';
    const STATE_SORTED = 'sorted';


    /**
     * 判断是否大宗订单
     * @return bool
     */
    private function isBulkOrder()
    {
        return get_class($this) == BulkOutboundOrder::class;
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
        if ($this->isBulkOrder()) {
            return BulkOutboundOrder::find($orderId);
        }
        return OutboundOrder::find($orderId);
    }

    /**
     * @param $commodity_id
     * @param $warehouse_id
     * 判断某个商品库存是否充足
     * return bool
     */
    public function getAvaiableCount($commodity_id, $warehouse_id)
    {

        if ($this->isOrder()) {
            $commodity = Commodity::withTrashed()->where('id', $commodity_id)->first();
            $totalCount = $commodity->totalCountByWarehouse($warehouse_id);
            $availableCount = $totalCount - $commodity->sortingCountByWarehouse($warehouse_id);
            return $availableCount;
        } else {
            $bulkCommodity = BulkCommodity::find($commodity_id);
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
            if ($this->isOrder()) {
                // 判断是否库存足够
                $commodity = Commodity::find($_cId);
                if (!$commodity->canDeduceCount($_needCount, $this->warehouse_id, false)) {
                    Helper::WriteLog('inventory', "小包订单 {$this->orderId} 商品 {$_cId} 可用库存不足，锁库失败");
                    $canLockSufficiency = false;
                    break;
                }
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
                    $type = $this->isBulkOrder() ? BulkOutboundOrder::class : OutboundOrder::class;
                    BusinessEventsInventory::availableIncreaseEvent($this->user_id, $this->warehouse_id, $item->commodity_id, $type, 5);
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
        Helper::writeLog('inventory', 'CheckingOrderInventoryJob queue:' . json_encode($order->toArray()));


        CheckingOrderInventoryJob::dispatch($order)
            ->onQueue($queue)
            ->afterCommit();
    }

    //开始分拣
    public function startSort()
    {
        if (true !== $this->isStockSufficiency()) {
            throw new LogicException(__("exceptions.not-enough-inventory-for", ['key' => $this->orderId]));
        }
    }

    //取消分拣
    public function cancelSort()
    {
        if ($this->isBulkOrder()) {
            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_BULK_ORDER_CHANGE_STATE);
        } else {
            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);
        }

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
}
