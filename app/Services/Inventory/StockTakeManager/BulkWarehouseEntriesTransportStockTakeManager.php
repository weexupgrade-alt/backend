<?php

namespace App\Services\Inventory\StockTakeManager;

use App\AdminUser;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\Exceptions\LogicException;
use App\Models\WarehouseEntriesStockTakeBox;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntry;

/**
 * 大宗转运头程的清点逻辑
 */
class BulkWarehouseEntriesTransportStockTakeManager extends StockTakeManager
{
    /** @var BulkWarehouseEntry $entry  */
    public $entry = null;

    /** 是否卡车属性 */
    public $isTruck;

    public $arrivedTruckCount;

    public function validateData(): void
    {
        parent::validateData();

        // 只有第一次可以修改 是否卡车属性
        $this->isTruck = request('is_truck', null);
        $existStockTake = WarehouseEntriesStockTake::query()->where('source_id', $this->sourceId)->exists();
        if ($this->isTruck !== null && $existStockTake && $this->getEntry()->is_truck != $this->isTruck) {
            throw new LogicException('只有第一次清点，才能修改卡车属性');
        }

        $this->arrivedTruckCount = request('arrivedTruckCount', null);

        if (!$this->containerStandard && $this->getEntry()->entry_type == WarehouseEntry::TYPE_FULL) {
            throw new LogicException('货柜规格必填');
        }

        if ($this->getEntry()->state == WarehouseEntry::STATE_ON_SHELVES && $this->getEntry()->container_standard != $this->containerStandard) {
            throw new LogicException('该入库单已上架且设置货柜规格为' . $this->getEntry()->container_standard . '，不可修改为' . $this->containerStandard);
        }
        // 确保箱子不能重复清点
        $boxIds = array_column($this->boxes, 'id');
        $entryBoxes = BulkWarehouseEntryBox::query()->whereIn('id', $boxIds)
            ->where('state', '!=', BulkWarehouseEntryBox::STATE_WAIT)
            ->get();
        if ($entryBoxes->isNotEmpty()) {
            throw new LogicException("箱子{$entryBoxes->pluck("boxId")->implode(",")} 已经被清点过了，不能重复清点");
        }
    }

    public function getEntry()
    {
        if ($this->entry == null) {
            $this->entry = BulkWarehouseEntry::query()->find($this->sourceId);
            if ($this->entry == null) {
                throw new LogicException('根据来源id未查找到对应订单');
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
        $existStockTake = WarehouseEntriesStockTake::query()->where('source_id', $this->sourceId)->exists();
        if ($entry->is_truck && !$existStockTake && $this->arrivedTruckCount !== null) {
            $entry->arrived_truck_count = $this->arrivedTruckCount;
            $isSave = true;
        }


        // 存储箱规属性， 和 是否有当场卸柜费属性
        if (empty($entry->container_standard) && $this->containerStandard) {
            $entry->container_standard = $this->containerStandard;
            $isSave = true;
        }

        if ($this->getEntry()->entry_type == WarehouseEntry::TYPE_FULL) {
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

        // 对于大宗转运的清点，需要记录到 WarehouseEntriesStockTakeBox 中
        foreach ($this->boxes as $box) {
            $takeBox = new WarehouseEntriesStockTakeBox();
            $takeBox->box_id = $box['id'];
            $takeBox->stocktake_id = $this->stockTake->id;
            $takeBox->user_id = $user->id;
            $takeBox->save();

            // 同时记录一下箱子的长宽高 重量
            $takeBox->box->length = $box['length'];
            $takeBox->box->width = $box['width'];
            $takeBox->box->height = $box['height'];
            $takeBox->box->weight = $box['weight'];
            $takeBox->box->state = BulkWarehouseEntryBox::STATE_STOCKTAKE;
            $takeBox->box->save();
        }

        return $this->stockTake;
    }
}
