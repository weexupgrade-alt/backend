<?php

namespace App\Services\Business\Inventory\StockTakeManager;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderStocktake;
use App\Models\InboundOrderStocktakeBox;

/**
 * 大宗转运头程的清点逻辑
 */
class BulkWarehouseEntriesTransportStockTakeManager extends StockTakeManager
{
    /** @var InboundOrder $entry  */
    public $entry = null;

    /** 是否卡车属性 */
    public $isTruck;

    public $arrivedTruckCount;

    public function validateData(): void
    {
        parent::validateData();

        // 只有第一次可以修改 是否卡车属性
        $this->isTruck = request('is_truck', null);
        $existStockTake = InboundOrderStocktake::query()->where('source_id', $this->sourceId)->exists();
        if ($this->isTruck !== null && $existStockTake && $this->getEntry()->is_truck != $this->isTruck) {
            throw new LogicException(Helper::trans('bulk-warehouse-entries-transport.validate-data.cannot-modify-truck-attribute'));
        }

        $this->arrivedTruckCount = request('arrivedTruckCount', null);

        if (!$this->containerStandard && $this->getEntry()->entry_type == InboundOrder::TYPE_FULL) {
            throw new LogicException(Helper::trans('bulk-warehouse-entries-transport.validate-data.container-standard-required'));
        }

        if ($this->getEntry()->state == InboundOrder::STATE_ON_SHELVES && $this->getEntry()->container_standard != $this->containerStandard) {
            throw new LogicException(Helper::trans('bulk-warehouse-entries-transport.validate-data.cannot-modify-container-standard', [
                'old_standard' => $this->getEntry()->container_standard,
                'new_standard' => $this->containerStandard
            ]));
        }
        // 确保箱子不能重复清点
        $boxIds = array_column($this->boxes, 'id');
        $entryBoxes = InboundOrderBox::query()->whereIn('id', $boxIds)
            ->whereNotIn('state', [InboundOrderBox::STATE_WAIT, InboundOrderBox::STATE_RECEIVED])
            ->get();
        if ($entryBoxes->isNotEmpty()) {
            throw new LogicException(Helper::trans('bulk-warehouse-entries-transport.validate-data.box-already-stocktaken', [
                'box_ids' => $entryBoxes->pluck("boxId")->implode(",")
            ]));
        }
    }

    public function getEntry()
    {
        if ($this->entry == null) {
            $this->entry = InboundOrder::query()->find($this->sourceId);
            if ($this->entry == null) {
                throw new LogicException(Helper::trans('bulk-warehouse-entries-transport.get-entry.order-not-found'));
            }
        }
        return $this->entry;
    }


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

        // 对于大宗转运的清点，需要记录到 InboundOrderStocktakeBox 中
        foreach ($this->boxes as $box) {
            $takeBox = new InboundOrderStocktakeBox();
            $takeBox->box_id = $box['id'];
            $takeBox->stocktake_id = $this->stockTake->id;
            $takeBox->user_id = $user->id;
            $takeBox->save();

            // 同时记录一下箱子的长宽高 重量
            $takeBox->box->length = $box['length'];
            $takeBox->box->width = $box['width'];
            $takeBox->box->height = $box['height'];
            $takeBox->box->weight = $box['weight'];
            $takeBox->box->state = InboundOrderBox::STATE_STOCKTAKE;
            $takeBox->box->save();
        }

        return $this->stockTake;
    }
}
