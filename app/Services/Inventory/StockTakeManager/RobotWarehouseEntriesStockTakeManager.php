<?php

namespace App\Services\Inventory\StockTakeManager;

use App\Helper;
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
use App\Services\Inventory\StorageManager\StorageManager;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;

class RobotWarehouseEntriesStockTakeManager extends WarehouseEntriesStockTakeManager
{
    public $adminUser;
    public $toteId;
    protected $warehouseStorages;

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
            if (!empty($this->warehouseStorages) && in_array($item['id'], array_keys($this->warehouseStorages))) {
                // 若重复清点商品，只设置一次储位信息
                continue;
            }
            $shelveManager = new ShelvesManager('commodity', $item['id'], $entry->warehouse_id, $entry->total_items_count, ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES, $entry->id);
            // ShelvesManager中会检查商品是否存在
            /** @var Commodity $commodity */
            $commodity = Commodity::find($item['id']);
            $allWarehouseStorages = $shelveManager->getAvailableWarehouseStorage();
            // 检查储位是否可用
            if (!$allWarehouseStorages || $allWarehouseStorages->sum('can_count') < 1) {
                throw new LogicException('产品SKU：' . $commodity->SKU . '，没有可用储位');
            }
            // 检查储位可用上架数量，若清点多次相同商品，需要把所有相同商品的数量和储位可放数量做比较
            $itemCount = collect($this->commodities)->where('id', $item['id'])->sum('count');
            // 同时考虑已清点未上架的产品数量
            $onTheWayTask = RobotPutawayJobTask::whereIn('state', RobotPutawayJobTask::getStockingState())
                    ->where("commodity_id", $item['id'])
                    ->get();
            Helper::writeLog('robot_putaway_job', 'stocktake onTheWayTask:' . json_encode($onTheWayTask));
            $onTheWayCount = $onTheWayTask->sum('task_qty');
            if ($allWarehouseStorages->sum("can_count") < ($itemCount + $onTheWayCount)) {
                throw new LogicException("产品SKU： {$commodity->SKU}，储位可用上架数量不足");
            }
            foreach ($allWarehouseStorages as $warehouseStorage) {
                $storageOnTheWayCount = $onTheWayTask
                            ->where('storage_area', $warehouseStorage->storage_area)
                            ->where('container_id', $warehouseStorage->container_id)
                            ->sum('task_qty');
                // 将商品信息填入到 warehouseStorage
                $warehouseStorage['barCode'] = $commodity->barCode;
                $warehouseStorage['SKU'] = $commodity->SKU;
                $warehouseStorage['length'] = $commodity->length;
                $warehouseStorage['width'] = $commodity->width;
                $warehouseStorage['height'] = $commodity->height;
                $warehouseStorage['weight'] = $commodity->weight;
                $warehouseStorage['imageUrl'] = $commodity->imageUrl;
                $warehouseStorage['user_id'] = $commodity->user_id;
                $warehouseStorage['on_the_way'] = $storageOnTheWayCount; // 标记储位在之前清点中分配的数量
                $this->warehouseStorages[$item['id']][] = $warehouseStorage;
                $shelvesData[] = $warehouseStorage;
            }
        }
        Helper::writeLog('robot_putaway_job', 'stocktake shelvesData:' . json_encode($shelvesData));
        // 检查储位是否被占用
        WarehousesStorage::tryHoldJudge($shelvesData, $entry->warehouse_id);
    }
    /**
     * 后续明细保存数据
     * 机器人清点需要保存清点数据和putawayJob作业数据
     * 清点数据与机器人RobotPutawayJobTask一一对应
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
        // 暂存当前清点批次已占的储位数量
        $holdStorages = [];
        foreach ($this->commodities as $item) {
            // 检查料箱格是否已被占用、不同商品占用同一个料箱时，此处会报错
            $bin = RobotToteBin::occupy($item['bin_id']);
            // 创建清点
            $stocktakeItem = new WarehouseEntriesStocktakeItem();
            $stocktakeItem->stocktake_id = $this->stockTake->id;
            $stocktakeItem->commodity_id = $item['id'];
            $stocktakeItem->warehouse_id = $entry->warehouse_id;
            $stocktakeItem->count = $item['count'];
            $stocktakeItem->unqualified_count = $item['unqualified_count'];
            $stocktakeItem->put_item_count = 0;
            $stocktakeItem->entry_max_count = $entry->total_items_count;
            $stocktakeItem->user_id = $user->id;
            $stocktakeItem->box_id = !empty($item['box_id']) ? $item['box_id'] : 1;
            if (mb_strlen(strval($stocktakeItem->box_id)) > 2000) {
                $stocktakeItem->box_id = mb_substr(strval($stocktakeItem->box_id), 0, 2000);
            }
            $stocktakeItem->save();
            /**
             * 要支持多个密集区储位上架 根据管理员要上架商品的总数，查询商品已占据的储位
             * 由程序分配每个储位需要上架的数量，拆分出多个上架作业的子任务
             * 分配储位时要考虑已清点还未上架的产品数量(通过RobotPutawayJobTask查询)
             * 同时要考虑当前清点批次中多次清点相同商品，占用不同储位的情况
             */
            $allWarehouseStorages = $this->warehouseStorages[$item['id']];
            $totalItemCount = $item['count'];
            foreach ($allWarehouseStorages as $warehouseStorage) {
                // 当前清点批次已占的空间
                $holdCount = isset($holdStorages[$warehouseStorage['id']]) ? $holdStorages[$warehouseStorage['id']]['count'] : 0;
                // 储位可用空间 = 储位总空间 - 其他清点批次已占空间 - 当前清点批次已占空间
                $canCount = $warehouseStorage['can_count'] - $warehouseStorage['on_the_way'] - $holdCount;
                Helper::writeLog('robot_putaway_job', "stocktake create: holdCount=$holdCount,canCount=$canCount," . json_encode([$item,$warehouseStorage]));
                // 在之前同类产品清点中已放满
                if ($canCount <= 0 || $totalItemCount <= 0) {
                    continue;
                }
                // 清点数量小于等于储位可用空间
                if ($totalItemCount <= $canCount) {
                    $canCount = $totalItemCount;
                }
                $totalItemCount -= $canCount;
                // 用于排他锁
                $holdStorages[$warehouseStorage['id']] = [
                    'storage_area' => $warehouseStorage['storage_area'],
                    'container_id' => $warehouseStorage['container_id'],
                    'commodity_id' => $item['id'],
                    'count' => $holdCount + $canCount,
                ];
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
                    'stocktake_item_id' => $stocktakeItem->id,
                    'inner_license_plate' => '',
                    'orderable_id' => $entry->id,
                    'order_sn' => $entry->entryId,
                    'orderable_type' => WarehouseEntry::class,
                    'cust_owner' => 'ZIPTO',
                    'site_id' => '',
                    'task_qty' => $canCount,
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
        // 储位排他锁
        $storageManager = new StorageManager();
        $storageManager->exclusiveBatchStorageLock(
            StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY,
            $entry->id,
            WarehouseEntry::class,
            $this->adminUser->id,
            $entry->warehouse_id,
            array_values($holdStorages)
        );
    }

    /**
     * 保存后的处理
     * 将清点产品的不合格数量回写到头程中
     */
    public function stockTakeAfter()
    {
        // 拿取头程数据
        $entry = $this->getEntry();
        $commodities = collect($this->commodities);
        foreach ($entry->items as $item) {
            $unQualifiedCount = $commodities->where('id', $item->commodity_id)->sum('unqualified_count');
            $item->unqualified_count += $unQualifiedCount;
            $item->save();
        }
    }
}
