<?php

namespace Tests\Feature\Console\Commands\Manuals\Empty;

use App\Commodity;
use App\CommodityDiscard;
use App\Console\Commands\Manuals\Empty\EmptyCommodityStorage;
use App\InventoryLog;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\Models\WarehouseStorageTaskLog;
use App\OrderItem;
use App\OutboundOrder;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\FeatureTestCase;

class EmptyCommodityStorageTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    public function testHandleWillPersistLogsToFile(): void
    {
        $logPath = storage_path('logs/empty-commodity-storage.log');
        if (file_exists($logPath)) {
            unlink($logPath);
        }

        $artisan = new EmptyCommodityStorage();
        $artisan->userIds = [80000];
        $artisan->setLaravel(app());

        $tester = new CommandTester($artisan);
        $tester->execute(['--save' => 0]);

        $this->assertFileExists($logPath);
        $logContent = file_get_contents($logPath) ?: '';
        $this->assertStringContainsString('80000 Found return plan entry errors', $logContent);
    }

    /**
     * @group testEmptyBacklogAndTask
     * @return void
     */
    public function testHandleWhenEmptyBacklogAndTask()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 储位表
        $storage = factory(WarehouseStorage::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'is_transport' => false,
        ]);

        // 箱子表
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => 80000,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $storage->id,
        ]);

        // 箱子物品表
        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'mounted_count' => 50,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => WarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            'box_id' => $box->id,
        ]);

        //弃置
        $commodityDiscard = factory(CommodityDiscard::class)->create([
            'state' => 0,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'user_id' => $commodity->user_id,
            'count' => 10,
        ]);
        $commodityDiscardLog = factory(WarehouseStorageCommodityBacklog::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'warehouses_storages_id' => $storage->id,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD,
            'source_id' => $commodityDiscard->id
        ]);


        //零星下架
        $scatteredPutAwayTask = factory(WarehouseStorageTask::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source_type' => WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
        ]);
        $scatteredPutAwayLog = factory(WarehouseStorageCommodityBacklog::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'warehouses_storages_id' => $storage->id,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source' => WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
            'source_id' => $scatteredPutAwayTask->id
        ]);

        //跨区转移
        $crossAreaTransferTask = factory(WarehouseStorageTask::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER,
        ]);
        $crossAreaTransferLog = factory(WarehouseStorageCommodityBacklog::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'warehouses_storages_id' => $storage->id,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source' => WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER,
            'source_id' => $crossAreaTransferTask->id
        ]);
        factory(WarehouseStorageTaskLog::class)->create([
            'task_id' => $crossAreaTransferTask->id,
            'meta' => [
                'from_container_id' => $storage->id,
            ],
        ]);

        //同区转移只生成 task
        $commodityTransferTask = factory(WarehouseStorageTask::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
        ]);

        //出库单
        $orderLogs = factory(WarehouseStorageCommodityBacklog::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'warehouses_storages_id' => $storage->id,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
        ]);

        $artisan = new EmptyCommodityStorage();
        $artisan->userIds = [80000];
        $artisan->setLaravel(app()); // 设置 Laravel 应用实例

        // 使用 CommandTester 测试命令
        $tester = new CommandTester($artisan);
        $tester->execute(['--save' => 1]);

        $commodityDiscard->refresh();
        $commodityDiscardLog->refresh();
        //弃置已被取消
        $this->assertEquals($commodityDiscard->state, CommodityDiscard::STATE_DELETED);
        $this->assertEquals($commodityDiscardLog->status, WarehouseStorageCommodityBacklog::STATUS_CANCEL);

        //零星已被取消
        $scatteredPutAwayTask->refresh();
        $scatteredPutAwayLog->refresh();
        $this->assertEquals($scatteredPutAwayTask->status, WarehouseStorageTask::STATUS_CANCELED);
        $this->assertEquals($scatteredPutAwayLog->status, WarehouseStorageCommodityBacklog::STATUS_CANCEL);

        //跨区转移已被取消
        $crossAreaTransferTask->refresh();
        $crossAreaTransferLog->refresh();
        $this->assertEquals($crossAreaTransferTask->status, WarehouseStorageTask::STATUS_CANCELED);
        $this->assertEquals($crossAreaTransferLog->status, WarehouseStorageCommodityBacklog::STATUS_CANCEL);

        //同区转移已被取消
        $commodityTransferTask->refresh();
        $this->assertEquals($commodityTransferTask->status, WarehouseStorageTask::STATUS_CANCELED);

        //出库单锁定下架任务不会被取消
        $orderLogs->refresh();
        $this->assertEquals($orderLogs->status, WarehouseStorageCommodityBacklog::STATUS_DRAFT);

        // 构造有货订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);
        $orderLogs->source_id = $order->id;
        $orderLogs->save();

        //执行脚本，出库单要被删除掉，锁定任务要取消掉
        $tester->execute(['--save' => 1]);

        $order->refresh();
        $orderLogs->refresh();
        //订单已被删除
        $this->assertNotNull($order->deleted_at);
        //锁定任务已被取消
        $this->assertEquals($orderLogs->status, WarehouseStorageCommodityBacklog::STATUS_CANCEL);
    }
}
