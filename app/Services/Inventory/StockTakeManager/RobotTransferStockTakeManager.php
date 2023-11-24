<?php

namespace App\Services\Inventory\StockTakeManager;

use App\Warehouse;
use Carbon\Carbon;
use App\OutboundOrder;
use App\Models\RobotTote;
use App\WarehousesStorage;
use App\Models\RobotToteBin;
use App\Models\RobotPutawayJob;
use App\Exceptions\LogicException;
use App\Models\RobotPutawayJobTask;
use App\WarehouseEntriesStocktakeItem;
use App\Models\WarehouseStorageRobotTask;

class RobotTransferStockTakeManager extends StockTakeManager
{
    public $adminUser;
    public $toteId;
    public $warehouseId;
    public $robotTask;
    protected $warehouseStorages = [];

    public function __construct($commodities, $sourceType, $sourceId, $toteId)
    {
        $isRobotJob = true;
        $containerStandard = null;
        $hasLiveUnloadingCharge = false;
        parent::__construct($commodities, $sourceType, $sourceId, $containerStandard, $hasLiveUnloadingCharge, $isRobotJob);

        $this->adminUser = auth('admin')->user();
        $this->toteId = $toteId;
        $this->warehouseId = $this->getRobotTask()->warehouse_id;
    }

    public function validateData(): void
    {
        parent::validateData();
        if (collect($this->commodities)->unique('id')->count() > 1) {
            throw new LogicException('存在多个补货商品，请检查');
        }
    }
    public function getRobotTask()
    {
        if (!$this->robotTask) {
            $this->robotTask = WarehouseStorageRobotTask::find($this->sourceId);
        }
        if (!$this->robotTask) {
            throw new LogicException('未找到对应的机器人补货任务');
        }
        return $this->robotTask;
    }
    /**
     * 保存前的处理 检查是否有可用储位
     * @return void
     */
    public function stockTakeBefore()
    {
        $shelvesData = [];
        foreach ($this->commodities as $item) {
            $warehouseStorage = WarehousesStorage::where('commodity_id', $item['id'])
                            ->where('warehouse_id', $this->warehouseId)
                            ->where('storage_area', Warehouse::AREA_RACK)
                            ->first();
            if (!$warehouseStorage) {
                throw new LogicException('储位不存在');
            }
            if (!$warehouseStorage->isNotFull()) {
                throw new LogicException('储位已满');
            }
            $commodity = $warehouseStorage->commodity;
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
            $shelvesData[] = $warehouseStorage;
        }
    }
    /**
     * 后续明细保存数据
     */
    public function stockTakeSave()
    {
        parent::stockTakeSave();
        $robotTask = $this->getRobotTask();
        $outbounOrder = null;
        if ($robotTask->source_type == WarehouseStorageRobotTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER) {
            // 如果是头程补货，将订单号显示出来
            $outbounOrder = OutboundOrder::find($robotTask->source_id);
        }
        // 在这里继续存放明细数据，头程能获取到更多的数据，所有在这里进行额外的存储
        foreach ($this->commodities as $commodity) {
            $modelItem = new WarehouseEntriesStocktakeItem();
            $modelItem->stocktake_id = $this->stockTake->id;
            $modelItem->commodity_id = $commodity['id'];
            $modelItem->warehouse_id = $this->warehouseId;
            $modelItem->count = $commodity['count'];
            $modelItem->unqualified_count = $commodity['unqualified_count'];
            $modelItem->put_item_count = 0;
            $modelItem->entry_max_count = $this->getRobotTask()->count;
            $modelItem->user_id = $this->adminUser->id;
            $modelItem->box_id = !empty($commodity['box_id']) ? $commodity['box_id'] : 1;
            $modelItem->save();
        }
        // 检查料箱是否已被占用
        $tote = RobotTote::occupy($this->toteId, $this->warehouseId);
        $job = RobotPutawayJob::create([
            'admin_id' => $this->adminUser->id,
            'tote_id' => $tote->id,
            'warehouse_id' => $this->warehouseId,
            'stocktake_id' => $this->stockTake->id,
            'source_type' => RobotPutawayJob::SOURCE_TYPE_TRANSFER,
            'job_date' => Carbon::now(),
            'order_sn' => $outbounOrder ? $outbounOrder->getOrderId() : null,
        ]);
        foreach ($this->commodities as $item) {
            // 检查料箱格是否已被占用、不同商品占用同一个料箱时，此处会报错
            $bin = RobotToteBin::occupy($item['bin_id']);
            $warehouseStorage = $this->warehouseStorages[$item['id']];
            // 使用区域 - 储位编号作为任务位置
            $task_location = $warehouseStorage['storage_area'] . '-' . $warehouseStorage['container_id'];
            RobotPutawayJobTask::create([
                'job_id' => $job->id,
                'warehouse_id' => $this->warehouseId,
                'container_id' => $warehouseStorage['container_id'],
                'storage_area' => $warehouseStorage['storage_area'],
                'user_id' => $warehouseStorage['user_id'],
                'bin_id' => $bin->id,
                'commodity_id' => $item['id'],
                'inner_license_plate' => '',
                'orderable_id' => $this->sourceId,
                'order_sn' => $outbounOrder ? $outbounOrder->getOrderId() : $this->sourceId,
                'orderable_type' => WarehouseStorageRobotTask::class,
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
    /**
     * 保存后的处理
     * @return void
     */
    public function stockTakeAfter()
    {
        $task = $this->getRobotTask();
        // 将任务状态改为清点中
        if ($task->isState(warehouseStorageRobotTask::STATUS_PICKING)) {
            $task->runEvent('stock');
        }
    }
}
