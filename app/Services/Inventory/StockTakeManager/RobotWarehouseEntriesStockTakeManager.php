<?php

namespace App\Services\Inventory\StockTakeManager;

use App\AdminUser;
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
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;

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
     * 机器人清点需要保存清点数据和putawayJob作业数据
     * 清点数据需要按照产品id做合并后保存清点数据
     */
    public function stockTakeSave()
    {
        // 拿取头程数据
        $entry = $this->getEntry();
        // 检查料箱是否已被占用
        $tote = RobotTote::occupy($this->toteId, $entry->warehouse_id);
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

        $job = RobotPutawayJob::create([
            'admin_id' => $this->adminUser->id,
            'tote_id' => $tote->id,
            'warehouse_id' => $entry->warehouse_id,
            'stocktake_id' => $this->stockTake->id,
            'source_type' => RobotPutawayJob::SOURCE_TYPE_WAREHOUSE_ENTRY,
            'job_date' => Carbon::now(),
            'order_sn' => $entry->entryId,
        ]);
        // 创建清点时，需要合并相同产品的item，否则最终上架时会重复更新清点的put_item_count
        $mergedCommodities = [];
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
            // 合并相同产品
            if (isset($mergedCommodities[$item['id']])) {
                $mergedCommodities[$item['id']]['count'] += $item['count'];
                $mergedCommodities[$item['id']]['unqualified_count'] += $item['unqualified_count'];
                if (isset($item['box_id'])) {
                    // 合并box_id, 用逗号分隔
                    $tmp = isset($mergedCommodities[$item['id']]['box_id']) ? $mergedCommodities[$item['id']]['box_id'] : '';
                    $tmp .= ',' . ltrim($item['box_id'], ',');
                    $mergedCommodities[$item['id']]['box_id'] = ltrim($tmp, ',');
                }
            } else {
                $mergedCommodities[$item['id']] = $item;
            }
        }
        // 在这里继续存放明细数据，头程能获取到更多的数据，所有在这里进行额外的存储
        foreach ($mergedCommodities as $commodity) {
            $modelItem = new WarehouseEntriesStocktakeItem();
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
            // 保存不合格数量
            foreach ($entry->items as $item) {
                if ($item->commodity_id == $commodity['id']) {
                    $item->unqualified_count += $commodity['unqualified_count'];
                    $item->save();
                    break;
                }
            }
        }
    }
}
