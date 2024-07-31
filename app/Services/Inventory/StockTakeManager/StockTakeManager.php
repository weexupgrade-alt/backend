<?php

namespace App\Services\Inventory\StockTakeManager;

use App\AdminUser;
use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseEntry;
use Illuminate\Support\Facades\DB;

class StockTakeManager
{
    public $commodities;
    public $sourceType;
    public $sourceId;
    public $containerStandard;
    public $hasLiveUnloadingCharge;
    public $isRobotJob;

    public $stockTake;

    /**
     * 清点的箱子，大宗转运头程是按照箱子来清点的
     */
    public $boxes;

    /**
     * tracking：退仓计划清点是按照 tracking 来清点的
     */
    public $tracking;

    /**
     * 额外的参数，自由组合
     * @var array
     */
    public $params;

    public function __construct($commodities, $sourceType, $sourceId, $containerStandard = null, $hasLiveUnloadingCharge = false, $isRobotJob = false, $boxes = [], $tracking = null, $params = [])
    {
        $this->commodities = $commodities;
        $this->sourceType = $sourceType;
        $this->sourceId = $sourceId;
        $this->containerStandard = $containerStandard;
        $this->hasLiveUnloadingCharge = $hasLiveUnloadingCharge;
        $this->isRobotJob = $isRobotJob;
        $this->boxes = $boxes;
        $this->tracking = $tracking;
        $this->params = $params;
    }

    /**
     * 保存前的处理
     * @return void
     */
    public function stockTakeBefore()
    {
        // pass 子集里面自己实现
    }

    /**
     * 保存后的处理
     * @return void
     */
    public function stockTakeAfter()
    {
        // pass 子集里面自己实现
    }

    public function getEntry()
    {
        // pass 自己里面根据自己需要来进行实现
    }

    /**
     * 开始进行保存
     */
    public function stockTakeSave()
    {
        /** @var AdminUser $user */
        $user = auth('admin')->user();
        // 主要的存储逻辑
        $model = new WarehouseEntriesStocktake();
        $model->source_id = $this->sourceId;
        $model->source = $this->sourceType;
        $model->container_standard = $this->containerStandard;
        $model->has_live_unloading_charge = $this->hasLiveUnloadingCharge;
        $model->is_robot_job = $this->isRobotJob;
        $model->user_id = $user->id;
        $model->is_transport = $this->sourceType == WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT ? true : false;
        $model->save();

        // 记录保存的模型
        $this->stockTake = $model;
        return $this->stockTake;
    }

    /**
     * 验证数据
     */
    public function validateData(): void
    {
        // 大宗转运头程，是按照箱子清点的，比较特殊
        // 放在 BulkWarehouseEntriesTransportStockTakeManager 校验数据
        if ($this->sourceType === WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT) {
            return;
        }

        if (empty($this->commodities)) {
            throw new LogicException('请传递清点商品数据');
        }
        if (!is_array($this->commodities)) {
            throw new LogicException('清点商品数据格式错误');
        }
        if (!(count($this->commodities) > 0)) {
            throw new LogicException('传递的清点商品数为0');
        }
    }
    /**
     * 首次上架参数
     */
    public function handleFirstEntryData(): void
    {
        if ($this->sourceType == WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES) {
            /** @var WarehouseEntry $entry */
            $entry = WarehouseEntry::findOrFail($this->sourceId);
            foreach ($this->commodities as $commodityData) {
                $commodity = Commodity::find($commodityData['id']);
                if ($commodity->isFirstEntry($entry->warehouse_id)) {
                    // 校验头程上架
                    self::validateFirstEntry($entry->warehouse_id, $commodity, $commodityData);
                    Helper::writeLog(
                        'update_size_and_weight',
                        "小包头程：{$entry->entryId},仓库ID：{$entry->warehouse_id},商品ID：{$commodityData['id']},录入尺寸：{$commodityData['length']}x{$commodityData['width']}x{$commodityData['height']},重量：{$commodityData['weight']}"
                    );
                    $commodity->updateSizeAndWeight($commodityData['length'], $commodityData['width'], $commodityData['height'], $commodityData['weight']);
                }
            }
        }

        /** 大宗头程的首次上架修正长宽高重量 */
        if ($this->sourceType == WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT) {
            /** @var WarehouseEntry $entry */
            $entry = BulkWarehouseEntry::findOrFail($this->sourceId);
            foreach ($this->commodities as $commodityData) {
                $commodity = BulkCommodity::find($commodityData['id']);
                if ($commodity->isFirstEntry($entry->warehouse_id)) {
                    // 校验头程上架
                    self::validateFirstEntry($entry->warehouse_id, $commodity, $commodityData);
                    Helper::writeLog(
                        'update_size_and_weight',
                        "大宗头程：{$entry->entryId},仓库ID：{$entry->warehouse_id},商品ID：{$commodityData['id']},录入尺寸：{$commodityData['length']}x{$commodityData['width']}x{$commodityData['height']},重量：{$commodityData['weight']}"
                    );
                    $commodity->updateSizeAndWeight($commodityData['length'], $commodityData['width'], $commodityData['height'], $commodityData['weight']);
                }
            }
        }

        if ($this->sourceType == WarehouseEntriesStocktake::SOURCE_TYPE_RETURN_PLAN) {
            // 退仓计划 存在客户没有填写退仓计划，直接邮寄的情况，所以此处先拿取下退仓单
            $this->getEntry();
            $box = ReturnPlanEntryBox::query()->where('trackingNumber', $this->tracking)->first();
            /** @var ReturnPlanEntry $entry */
            $entry = $box->entry;
            foreach ($this->commodities as $commodityData) {
                /** @var BulkCommodity $commodity */
                $commodity = BulkCommodity::query()->find($commodityData['id']);
                if ($commodity->isFirstEntry($entry->warehouse_id)) {
                    // 校验产品上架尺寸数据
                    self::validateFirstEntry($entry->warehouse_id, $commodity, $commodityData);
                    Helper::writeLog(
                        'update_size_and_weight',
                        "大宗退仓入库头程：{$entry->entryId},仓库ID：{$entry->warehouse_id},商品ID：{$commodityData['id']},录入尺寸：{$commodityData['length']}x{$commodityData['width']}x{$commodityData['height']},重量：{$commodityData['weight']}"
                    );
                    /** @psalm-suppress UndefinedMagicPropertyFetch  */
                    /*** @psalm-suppress UndefinedPropertyAssignment */
                    $commodity->return_scan = 1;
                    $commodity->updateSizeAndWeight($commodityData['length'], $commodityData['width'], $commodityData['height'], $commodityData['weight']);
                }
            }
        }
    }

    /**
     * 产品首次头程上架需重新填写尺寸重量，且尺寸重量信息必填
     * 校验产品的尺寸重量是否大于30%
     * @throws LogicException
     */
    public static function validateFirstEntry($warehouseId, $commodity, $commodityData)
    {
        // 首次上架或者产品需要重新测量时需要输入尺寸重量
        if ($commodity->isFirstEntry($warehouseId) || $commodity->need_measure) {
            if (
                !isset($commodityData['weight']) || intval($commodityData['weight']) <= 0
                || !isset($commodityData['length']) || intval($commodityData['length']) <= 0
                || !isset($commodityData['height']) || intval($commodityData['height']) <= 0
                || !isset($commodityData['width']) || intval($commodityData['width']) <= 0
            ) {
                if ($commodity->need_measure) {
                    throw new LogicException('产品尺寸重量发生变化，需要重新测量输入尺寸重量');
                } else {
                    throw new LogicException('产品首次上架需要输入尺寸重量');
                }
            }
            if (!isset($commodityData['confirmed_change']) || !$commodityData['confirmed_change']) {
                // 未传确认修改参数
                $weightChange = (intval($commodityData['weight']) - $commodity->weight) / max($commodity->weight, 1);
                $lengthChange = (intval($commodityData['length']) - $commodity->length) / max($commodity->length, 1);
                $heightChange = (intval($commodityData['height']) - $commodity->height) / max($commodity->height, 1);
                $widthChange = (intval($commodityData['width']) - $commodity->width) / max($commodity->width, 1);
                // 若变更尺寸重量小于原尺寸重量，则不会被更新，因此不取abs，也不做告警提示
                if ($weightChange > 0.3 || $lengthChange > 0.3 || $heightChange > 0.3 || $widthChange > 0.3) {
                    throw new LogicException('产品尺寸重量变化大于30%');
                }
            }
        }
    }

    /**
     * 开始保存清点数据
     */
    public function stockTake()
    {
        return DB::transaction(function () {
            $this->validateData();
            // 处理首次上架，需要录入尺寸重量
            $this->handleFirstEntryData();
            // 如果有必要 这里可以在增加一个 保存前的处理
            $this->stockTakeBefore(); // 退件订单上架， 需要在保存数据前 进行长宽高的处理
            $res = $this->stockTakeSave();  // 保存数据

            $this->stockTakeAfter();  // 保存后的处理

            return $res;
        });
    }
}
