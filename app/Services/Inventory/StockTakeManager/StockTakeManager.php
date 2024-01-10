<?php

namespace App\Services\Inventory\StockTakeManager;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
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

    public function __construct($commodities, $sourceType, $sourceId, $containerStandard = null, $hasLiveUnloadingCharge = false, $isRobotJob = false)
    {
        $this->commodities = $commodities;
        $this->sourceType = $sourceType;
        $this->sourceId = $sourceId;
        $this->containerStandard = $containerStandard;
        $this->hasLiveUnloadingCharge = $hasLiveUnloadingCharge;
        $this->isRobotJob = $isRobotJob;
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
     * 开始保存清点数据
     */
    public function stockTake()
    {
        return DB::transaction(function () {
            $this->validateData();
            // 如果有必要 这里可以在增加一个 保存前的处理
            $this->stockTakeBefore(); // 退件订单上架， 需要在保存数据前 进行长宽高的处理
            $res = $this->stockTakeSave();  // 保存数据
            $this->stockTakeAfter();  // 保存后的处理

            return $res;
        });
    }
}
