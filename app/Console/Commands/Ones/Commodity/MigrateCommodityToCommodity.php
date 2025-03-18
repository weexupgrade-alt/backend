<?php

namespace App\Console\Commands\Ones\Commodity;

use App\ChargeDetail;
use App\Commodity;
use App\CommodityDiscard;
use App\CommodityWarehouse;
use App\DataScopePermission;
use App\Helper;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktakeItem;
use App\InventoryLog;
use App\Models\RobotOrderJobTask;
use App\Models\RobotPutawayJobTask;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\OutboundOrderDeliveryBoxItem;
use App\OutboundOrderDeliveryTempBox;
use App\OutboundOrderDeliveryTempItem;
use App\PutawayWarehouseCommodityBatch;
use App\PutawayWarehouseStorageBatch;
use App\ReturnPlanEntryBoxItem;
use App\Services\Inventory\Logger\WarehousePutAwayLogBuilder;
use App\Services\Inventory\Manager\ScatteredShelvesManager;
use App\Services\SnowflakeService;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStocktakeRecommendStorageLog;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MigrateCommodityToCommodity extends Command
{
    protected $signature = 'ones:commodity:migrate-commodity-to-commodity';

    protected $description = '迁移一个产品的数据到另一个产品，支持多个产品迁移';

    public function handle()
    {
        // 零星上架一个产品到指定储位
        // 459369267826135040
//        $warehouseId = 1;
//        $fromCommodityId = 459369267826135040;
//        $commodityId = 573800651243524096;
//        $storageArea = Warehouse::AREA_STACK;
//        $containerId = '142996';
//        $isTransport = false;
//        $maxCount = 10000;
//        $count = 1;
//        $lastPaidAt = '2025-02-11 17:00:00';
//        $lastExecutedAt = '2025-02-11 17:08:23';
//        $nextPaidAt = '2025-02-12 17:00:00';
//        $putOnAt = '2023-02-09 00:59:17';

        // 567751488017928192
//        $warehouseId = 1;
//        $fromCommodityId = 567751488017928192;
//        $commodityId = 382792980685262848;
//        $storageArea = Warehouse::AREA_STACK;
//        $containerId = '102439';
//        $isTransport = false;
//        $maxCount = 1;
//        $count = 1;
//        $lastPaidAt = '2025-02-11 17:00:00';
//        $lastExecutedAt = '2025-02-11 17:31:59';
//        $nextPaidAt = '2025-02-12 17:00:00';
//        $putOnAt = '2023-05-12 02:39:35';

        // 403059811064877056
//        $warehouseId = 2;
//        $fromCommodityId = 403059811064877056;
//        $commodityId = 563049767106646016;
//        $storageArea = Warehouse::AREA_RACK;
//        $containerId = '117';
//        $isTransport = false;
//        $maxCount = 5000;
//        $count = 1;
//        $lastPaidAt = '2025-02-17 17:00:00';
//        $lastExecutedAt = '2025-02-17 18:23:52';
//        $nextPaidAt = '2025-02-18 17:00:00';
//        $putOnAt = '2023-11-23 06:22:43';

        // 403059811064877056
        $warehouseId = 1;
        $fromCommodityId = 131065;
        $commodityId = 567751255867396096;
        $storageArea = Warehouse::AREA_RACK;
        $containerId = '889';
        $isTransport = false;
        $maxCount = 10000;
        $count = 1;
        $lastPaidAt = '2025-02-17 17:00:00';
        $lastExecutedAt = '2025-02-17 17:37:43';
        $nextPaidAt = '2025-02-18 17:00:00';
        $putOnAt = '2024-04-12 01:19:45';

        $fromCommodity = Commodity::query()->find($fromCommodityId);
        $commodity = Commodity::query()->find($commodityId);
        // 拿取指定储位
        $newStorage = WarehouseStorage::query()
            ->where('warehouse_id', $warehouseId)
            ->where('storage_area', $storageArea)
            ->where('container_id', $containerId)
            ->first();

        // 根据新的储位来进行一个上架操作
        $now = now();
        // 创建批次记录
        $storageBatch = new PutawayWarehouseStorageBatch();
        $storageBatch->user_id = $commodity->user_id;
        $storageBatch->warehouse_id = $warehouseId;
        $storageBatch->source = InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY;
        $storageBatch->source_id = $commodity->id;
        $storageBatch->put_at = $now;
        $storageBatch->save();

        // 占据储位之前，创建批次记录
        PutawayWarehouseCommodityBatch::tryGenerate($storageBatch, $commodityId);

        // 开始占据储位
//        $newStorage->is_transport = $isTransport;
//        $newStorage->commodity_id = $commodityId;
//        $newStorage->user_id = $commodity->user_id;
//        $newStorage->save();

        // 创建储位历史
//        $newStorage->histories()->create([
//            'user_id' => $storageBatch->user_id,
//            'type' => WarehouseStorage::TYPE_BOX,
//            'source' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
//            'held_at' => $now,
//            // 最后扣费时间 null
//            'last_paid_at' => null,
//            'next_paid_at' => $now,
//        ]);

        // 设置储位最大容量
//        $newStorage->setMaxCount($maxCount);

        /**
         * 创建对应的箱子数据
         */
        $storageBox = $newStorage->createOrFindStorageBox(false);

        // 创建对应的批次（箱子商品）数据
        $storageCommodity = WarehouseStorageBoxCommodity::create([
            'storage_area' => $storageArea,
            'container_id' => $newStorage->container_id,
            'mounted_count' => $count,
            'put_on_at' => $putOnAt,
            'warehouse_id' => $newStorage->warehouse_id,
            'source' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
            'count' => $count,
            'commodity_id' => $commodityId,
            // 这里应该有问题， storageBox 对应的表没有 user_id 字段，应该取储位的 user_id
            'user_id' => $newStorage->user_id,
            'box_id' => $storageBox->id,
            'storage_batch_id' => $storageBatch->id,
            'next_paid_at' => $nextPaidAt,
            'last_paid_at' => $lastPaidAt,
            'last_executed_at' => $lastExecutedAt,
        ]);

        // 更新批次id 和 上架时间
        $newStorage->take_batch_id = $storageCommodity->id;
        $newStorage->take_batch_time = $storageCommodity->put_on_at;
        $newStorage->save();

        $commodityWarehouse = $commodity->commodityWarehouse($warehouseId, true);
        $beforeQuantity = $commodityWarehouse->total_mounted_count;

        $uuid = Str::uuid();
        $date = now()->format('Ymd');

        $remark = "产品预处理合并 - {$date} - {$uuid} - ";
        $remark .= "条码：{$fromCommodity->barCode} / SKU：{$fromCommodity->SKU} / 储位：{$newStorage->container_id} 的库存 {$count}, ";
        $remark .= "数据迁移至新产品条码：{$commodity->barCode} / SKU：{$commodity->SKU} / 储位：{$newStorage->container_id} - ";
        $delintingRemark = $remark . " - 原产品库存清零";
        $listingRemark = $remark . " - 新产品库存上架";
        // 记录出入库日志
        $log = WarehousePutAwayLogBuilder::getInstance();
        $log->setStorageArea($storageArea);
        $log->setWarehousesStorageCommodity($storageCommodity);
        $log->setChangeMethod(InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY);
        $log->setBeforeQuantity($beforeQuantity);
        $log->setAddQuantity($count);
        $log->setRemark($listingRemark);
        $log->setBeforeMaxCount($maxCount);
        $log->setAfterMaxCount($maxCount);
        $log->setContainerType($newStorage->container_type);
        $log->setEvent(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE);
        $log->setContainerId($newStorage->id);
        $log->setMeta([]);
        $log->saveLog();

        // 修改下架产品的出入库日志备注
        $offLog = WarehouseInventoryLog::query()
            ->where('commodity_id', $fromCommodityId)
            ->latest()
            ->first();
        $offLog->remark = $delintingRemark;
        $offLog->save();

        $commodity->addWarehouseMountedCount($count, $warehouseId);
    }
}
