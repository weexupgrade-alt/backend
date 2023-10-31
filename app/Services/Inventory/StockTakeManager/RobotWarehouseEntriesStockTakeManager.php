<?php

namespace App\Services\Inventory\StockTakeManager;

use Carbon\Carbon;
use App\Commodity;
use App\WarehouseEntry;
use App\Models\RobotTotes;
use App\Models\RobotToteBins;
use App\Models\RobotPutawayJobs;
use App\Exceptions\LogicException;
use App\Models\RobotPutawayJobTasks;
use App\Services\Inventory\StorageManager\ShelvesManager;
use Illuminate\Support\Facades\DB;

class RobotWarehouseEntriesStockTakeManager extends WarehouseEntriesStockTakeManager
{
    public $adminUser;
    public $toteId;

    public function __construct($commodities, $sourceType, $sourceId, $toteId, $containerStandard = null, $hasLiveUnloadingCharge = false)
    {
        $isRobotJob = true;
        parent::__construct($commodities, $sourceType, $sourceId, $containerStandard, $hasLiveUnloadingCharge, $isRobotJob);

        $this->adminUser = auth('admin')->user();
        $this->toteId = $toteId;
    }
    /**
     * 后续明细保存数据
     */
    public function stockTakeSave()
    {
        parent::stockTakeSave();
        // 拿取头程数据
        $entry = $this->getEntry();
        // 检查料箱是否已被占用
        $tote = RobotTotes::occupy($this->toteId);
        $job = RobotPutawayJobs::create([
            'admin_id' => $this->adminUser->id,
            'tote_id' => $tote->id,
            'warehouse_id' => $entry->warehouse_id,
            'stocktake_id' => $this->stockTake->id,
            'job_date' => Carbon::now(),
        ]);
        // 料箱格数量和商品数量验证
        $bin_counts = count(array_column($this->commodities, 'bin_id'));
        if ($bin_counts != count($this->commodities)) {
            throw new LogicException('料箱格数量和商品数量不符');
        }
        foreach ($this->commodities as $item) {
            $shelveManager = new ShelvesManager($item['id'], $entry->warehouse_id, $entry->total_items_count, ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES, $entry->id);
            $warehouseStorage = $shelveManager->getAvailableWarehouseStorage();
            if (!$warehouseStorage || $warehouseStorage['can_count'] < 1) {
                throw new LogicException('选中的商品没有可用储位');
            }
            // 检查料箱格是否已被占用
            $bin = RobotToteBins::occupy($item['bin_id']);
            // 使用区域 - 储位编号作为任务位置
            $task_location = $warehouseStorage['storage_area'] . '-' . $warehouseStorage['container_id'];
            // ShelvesManager中会检查商品是否存在
            $commodity = Commodity::find($item['id']);
            RobotPutawayJobTasks::create([
                'job_id' => $job->id,
                'warehouse_id' => $entry->warehouse_id,
                'container_id' => $warehouseStorage['container_id'],
                'storage_area' => $warehouseStorage['storage_area'],
                'user_id' => $commodity->user_id,
                'bin_id' => $bin->id,
                'commodity_id' => $commodity->id,
                'inner_license_plate' => $bin->label_sn,
                'orderable_id' => $entry->id,
                'order_sn' => $entry->entryId,
                'orderable_type' => WarehouseEntry::class,
                'cust_owner' => $commodity->user_id,
                'site_id' => '',
                'task_qty' => $item['count'],
                'task_type' => RobotPutawayJobTasks::TASK_TYPE_PUT,
                'task_location' => $task_location,
                'item_no' => $commodity->barCode,
                'item_upc' => $commodity->SKU,
                'item_length' => $commodity->length,
                'item_width' => $commodity->width,
                'item_height' => $commodity->height,
                'item_weight' => $commodity->weight,
                'item_image_url' => $commodity->imageUrl,
            ]);
        }
    }
}
