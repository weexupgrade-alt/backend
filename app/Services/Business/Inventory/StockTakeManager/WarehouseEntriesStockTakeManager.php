<?php

namespace App\Services\Business\Inventory\StockTakeManager;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;

class WarehouseEntriesStockTakeManager extends StockTakeManager
{
    /** @var InboundOrder $entry  */
    public $entry = null;

    /** 是否卡车属性 */
    public $isTruck;
    public $arrivedTruckCount;
    public function validateData(): void
    {
        parent::validateData();
        // 头程要验证一些数据输入传入进来，

        // 只有第一次可以修改 是否卡车属性
        $this->isTruck = request('is_truck', null);
        $existStockTake = InboundOrderStocktake::query()->where('source_id', $this->sourceId)->exists();
        if ($this->isTruck !== null && $existStockTake && $this->getEntry()->is_truck != $this->isTruck) {
            throw new LogicException(Helper::trans('warehouse-entries-stock-take.validate-data.modify-truck-only-first-time'));
        }

        // 如果是卡车，那么第一次清点则必须填写实到卡板数，因为会在第一次上架时扣费
        $this->arrivedTruckCount = request('arrivedTruckCount', null);
        if ($this->isTruck && !$existStockTake && $this->arrivedTruckCount === null) {
            throw new LogicException(Helper::trans('warehouse-entries-stock-take.validate-data.truck-first-count-required'));
        }
        if (!$this->containerStandard && $this->getEntry()->entry_type == InboundOrder::TYPE_FULL) {
            throw new LogicException(Helper::trans('warehouse-entries-stock-take.validate-data.container-standard-required'));
        }

        if ($this->getEntry()->state == InboundOrder::STATE_ON_SHELVES && $this->getEntry()->container_standard != $this->containerStandard) {
            throw new LogicException(Helper::trans(
                'warehouse-entries-stock-take.validate-data.container-standard-mismatch',
                [
                    'original' => $this->getEntry()->container_standard,
                    'new' => $this->containerStandard
                ]
            ));
        }

        if (!$this->loadType && $this->getEntry()->entry_type == InboundOrder::TYPE_FULL) {
            throw new LogicException(Helper::trans('warehouse-entries-stock-take.validate-data.load-type-required'));
        }

        if (
            $this->getEntry()->entry_type == InboundOrder::TYPE_FULL
            && $this->getEntry()->state == InboundOrder::STATE_ON_SHELVES
            && $this->getEntry()->load_type != $this->loadType
        ) {
            throw new LogicException(Helper::trans(
                'warehouse-entries-stock-take.validate-data.load-type-mismatch',
                [
                    'original' => $this->getEntry()->load_type,
                    'new' => $this->loadType
                ]
            ));
        }
    }

    public function getEntry()
    {
        if ($this->entry == null) {
            $this->entry = InboundOrder::query()->find($this->sourceId);
            if ($this->entry == null) {
                throw new LogicException(Helper::trans('warehouse-entries-stock-take.get-entry.order-not-found'));
            }
        }
        return $this->entry;
    }
    /**
     * 头程保存清点之后，要修改头程订单里面规格，和是否有当场卸柜费，如果有的话
     * @return void
     */
    public function stockTakeAfter()
    {
        $entry = $this->entry;
        $isSave = false;

        // 如果有提交卡车属性
        if ($this->isTruck != null) {
            $entry->is_truck = $this->isTruck;
            $isSave = true;
        }

        // 如果第一次清点，且是卡车属性，那么需要存储实到卡板数
        $count = InboundOrderStocktake::query()->where('source_id', $this->sourceId)->count();
        if ($entry->is_truck && $count === 1 && $this->arrivedTruckCount !== null) {
            $entry->arrived_truck_count = $this->arrivedTruckCount;
            $isSave = true;
        }

        // 存储箱规属性， 和 是否有当场卸柜费属性
        if ($this->containerStandard) {
            $entry->container_standard = $this->containerStandard;
            $isSave = true;
        }

        if ($this->getEntry()->entry_type == InboundOrder::TYPE_FULL) {
            $entry->has_live_unloading_charge = $this->hasLiveUnloadingCharge;
            $isSave = true;
        }

        if ($this->loadType) {
            $entry->load_type = $this->loadType;
            $isSave = true;
        }

        if ($isSave) {
            $entry->save();
        }
    }

    /**
     * 后续明细保存数据
     */
    public function stockTakeSave()
    {
        parent::stockTakeSave();
        // 拿取头程数据
        $entry = $this->getEntry();
        /** @var AdminUser $user */
        $user = auth('admin')->user();
        // 在这里继续存放明细数据，头程能获取到更多的数据，所有在这里进行额外的存储
        foreach ($this->commodities as $commodity) {
            $modelItem = new InboundOrderStocktakeItem();
            $modelItem->stocktake_id = $this->stockTake->id;
            $modelItem->commodity_id = $commodity['id'];
            $modelItem->warehouse_id = $entry->warehouse_id;
            $modelItem->count = $commodity['count'];
            $modelItem->unqualified_count = $commodity['unqualified_count'];
            $modelItem->put_item_count = 0;
            $modelItem->entry_max_count = $entry->total_items_count;
            $modelItem->user_id = $user->id;
            $modelItem->box_id = !empty($commodity['box_id']) ? $commodity['box_id'] : 1;
            if (mb_strlen(strval($modelItem->box_id)) > 2000) {
                $modelItem->box_id = mb_substr(strval($modelItem->box_id), 0, 2000);
            }
            $modelItem->save();
            // 保存不合格数量，
            foreach ($entry->items as $item) {
                if ($item->commodity_id == $commodity['id']) {
                    $item->unqualified_count += $commodity['unqualified_count'];
                    $item->save();
                    break;
                }
            }
        }

        return $this->stockTake;
    }
}
