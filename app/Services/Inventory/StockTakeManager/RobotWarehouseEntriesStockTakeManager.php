<?php

namespace App\Services\Inventory\StockTakeManager;

use Carbon\Carbon;
use App\Commodity;
use App\WarehouseEntry;
use App\Models\RobotTote;
use App\WarehousesStorage;
use App\Models\RobotToteBin;
use App\Models\RobotPutawayJob;
use App\Exceptions\LogicException;
use App\Models\RobotPutawayJobTask;
use App\Services\Inventory\StorageManager\ShelvesManager;

class RobotWarehouseEntriesStockTakeManager extends WarehouseEntriesStockTakeManager
{
    public $adminUser;
    public $toteId;
    protected $warehouseStorages = [];

    public function __construct($commodities, $sourceType, $sourceId, $toteId, $containerStandard = null, $hasLiveUnloadingCharge = false)
    {
        $isRobotJob = true;
        parent::__construct($commodities, $sourceType, $sourceId, $containerStandard, $hasLiveUnloadingCharge, $isRobotJob);

        $this->adminUser = auth('admin')->user();
        $this->toteId = $toteId;
    }
    /**
     * 保存前的处理 检查是否有可用储位
     * @return void
     */
    public function stockTakeBefore()
    {
        $entry = $this->getEntry();
        $shelvesData = [];
        foreach ($this->commodities as $item) {
            $shelveManager = new ShelvesManager($item['id'], $entry->warehouse_id, $entry->total_items_count, ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES, $entry->id);
            $warehouseStorage = $shelveManager->getAvailableWarehouseStorage();
            if (!$warehouseStorage || $warehouseStorage['can_count'] < 1) {
                throw new LogicException('选中的商品没有可用储位');
            }
            // ShelvesManager中会检查商品是否存在
            $commodity = Commodity::find($item['id']);
            // 将商品信息填入到 warehouseStorage
            $warehouseStorage['barCode'] = $commodity->barCode;
            $warehouseStorage['SKU'] = $commodity->SKU;
            $warehouseStorage['length'] = $commodity->length;
            $warehouseStorage['width'] = $commodity->width;
            $warehouseStorage['height'] = $commodity->height;
            $warehouseStorage['weight'] = $commodity->weight;
            $warehouseStorage['imageUrl'] = $commodity->imageUrl;
            $warehouseStorage['user_id'] = $commodity->user_id;
            $this->warehouseStorages[$item['id']] = $warehouseStorage;
        }
        $shelvesData = array_values($this->warehouseStorages);
        // 检查储位是否被占用
        WarehousesStorage::tryHoldJudge($shelvesData, $entry->warehouse_id);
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
        $tote = RobotTote::occupy($this->toteId, $entry->warehouse_id);
        $job = RobotPutawayJob::create([
            'admin_id' => $this->adminUser->id,
            'tote_id' => $tote->id,
            'warehouse_id' => $entry->warehouse_id,
            'stocktake_id' => $this->stockTake->id,
            'source_type' => RobotPutawayJob::SOURCE_TYPE_WAREHOUSE_ENTRY,
            'job_date' => Carbon::now(),
            'order_sn' => $entry->entryId,
        ]);
        foreach ($this->commodities as $item) {
            // 检查料箱格是否已被占用、不同商品占用同一个料箱时，此处会报错
            $bin = RobotToteBin::occupy($item['bin_id']);
            $warehouseStorage = $this->warehouseStorages[$item['id']];
            // 使用区域 - 储位编号作为任务位置
            $task_location = $warehouseStorage['storage_area'] . '-' . $warehouseStorage['container_id'];
            RobotPutawayJobTask::create([
                'job_id' => $job->id,
                'warehouse_id' => $entry->warehouse_id,
                'container_id' => $warehouseStorage['container_id'],
                'storage_area' => $warehouseStorage['storage_area'],
                'user_id' => $warehouseStorage['user_id'],
                'bin_id' => $bin->id,
                'commodity_id' => $item['id'],
                'inner_license_plate' => '',
                'orderable_id' => $entry->id,
                'order_sn' => $entry->entryId,
                'orderable_type' => WarehouseEntry::class,
                'cust_owner' => 'ZIPTO',
                'site_id' => '',
                'task_qty' => $item['count'],
                'task_type' => RobotPutawayJobTask::TASK_TYPE_PUT,
                'task_location' => $task_location,
                'item_no' => $warehouseStorage['barCode'],
                'item_upc' => $warehouseStorage['SKU'],
                'item_length' => $warehouseStorage['length'],
                'item_width' => $warehouseStorage['width'],
                'item_height' => $warehouseStorage['height'],
                'item_weight' => $warehouseStorage['weight'],
                'item_image_url' => $warehouseStorage['imageUrl'],
                'custom_1' => $bin->label_sn, // 料箱编号约定使用 custom1 字段
            ]);
        }
    }
}
