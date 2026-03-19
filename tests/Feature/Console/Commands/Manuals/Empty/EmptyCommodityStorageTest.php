<?php

namespace Tests\Feature\Console\Commands\Manuals\Empty;

use App\Commodity;
use App\CommodityDiscard;
use App\CommodityWarehouse;
use App\Console\Commands\Manuals\Empty\EmptyCommodityStorage;
use App\InventoryLog;
use App\Models\SfExpress\SfTransferOrder;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\Models\WarehouseStorageTaskLog;
use App\OrderItem;
use App\OutboundOrder;
use App\ReturnPlanEntryError;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use App\Jobs\SfExpress\SfCustomerLabelOrderDeleteStatus;
use App\Jobs\SfExpress\SfTransferOrderDeleteStatus;
use App\Jobs\Temu\CustomerLabelOrderDeleteStatus;
use App\Jobs\Temu\OrderDeleteStatus;
use App\Jobs\Tiktok\CustomerLabelOrderRequestCancel;
use App\Jobs\Tiktok\OrderRequestCancel;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\FeatureTestCase;

class EmptyCommodityStorageTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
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

    /**
     * @group testEmptyCommodityStorage
     */
    public function testHandleWithPlatformOrders()
    {
        Queue::fake();
        $userId = 80000;

        // 1. Temu Bulk Order (Customer Label)
        $temuBulkOrder = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        factory(TemuQueryCustomerLabelBatchOrderList::class)->create([
            'user_id' => $userId,
            'bulk_outbound_order_id' => $temuBulkOrder->id
        ]);

        // 2. Temu Small Order
        $temuSmallOrder = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        factory(TemuQueryBatchOrderList::class)->create([
            'user_id' => $userId,
            'outbound_order_id' => $temuSmallOrder->id
        ]);

        // 3. Tiktok Bulk Order
        $tiktokBulkOrder = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $tkOrderBulk = factory(TkOriginalOrder::class)->create(['user_id' => $userId]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id' => $userId,
            'tk_original_order_id' => $tkOrderBulk->id,
            'tk_order_id' => $tkOrderBulk->tk_order_id,
            'outbound_order_id' => $tiktokBulkOrder->id,
        ]);

        // 4. Tiktok Small Order
        $tiktokSmallOrder = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        $tkOrderSmall = factory(TkOriginalOrder::class)->create(['user_id' => $userId]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id' => $userId,
            'tk_original_order_id' => $tkOrderSmall->id,
            'tk_order_id' => $tkOrderSmall->tk_order_id,
            'outbound_order_id' => $tiktokSmallOrder->id,
        ]);

        // 5. Sf Bulk Order
        $sfBulkOrder = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        SfCustomerLabelOrder::create([
            'user_id' => $userId,
            'outbound_order_id' => $sfBulkOrder->id,
            'sf_user_id'        => 1,
            'state'             => SfCustomerLabelOrder::STATE_ACCEPTED,
            'transaction_id'    => 'TEST_TX_' . uniqid(),
            'company_code'      => 'ZMT',
            'warehouse_code'    => 'IL1',
            'erp_order'         => 'ERP' . rand(100000, 999999),
            'shipment_id'       => 'SHIP' . rand(100000, 999999),
            'receiver_company'  => 'ACME LTD',
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ]);

        $artisan = new EmptyCommodityStorage();
        $artisan->userIds = [$userId];
        $artisan->setLaravel(app());

        $tester = new CommandTester($artisan);
        $tester->execute(['--save' => 1]);

        // Assert Queues
        Queue::assertPushedOn('temu:bulk-order-admin-delete-status', CustomerLabelOrderDeleteStatus::class);
        Queue::assertPushedOn('temu:order-admin-delete-status', OrderDeleteStatus::class);
        Queue::assertPushedOn('tiktok:bulk-order-request-cancel', CustomerLabelOrderRequestCancel::class);
        Queue::assertPushedOn('tiktok:order-request-cancel', OrderRequestCancel::class);
        Queue::assertPushedOn('sf-express:customer-label-order-admin-delete-status', SfCustomerLabelOrderDeleteStatus::class);

        // Assert orders are still there (since they are dispatched to jobs and not deleted immediately by the command for these types)
        // Actually, the command only dispatches the job and DOES NOT call $order->delete() for these types.
        $this->assertDatabaseHas('outbound_orders', ['id' => $temuBulkOrder->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('outbound_orders', ['id' => $tiktokBulkOrder->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('outbound_orders', ['id' => $sfBulkOrder->id, 'deleted_at' => null]);
    }

    /**
     * @group testEmptyCommodityStorage
     * 测试转运订单（Transfer Order）处理
     */
    public function testHandleWithSfTransferOrder()
    {
        Queue::fake();
        $userId = 80000;

        // 创建转运订单
        $sfTransferOrder = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
        ]);
        SfTransferOrder::create([
            'user_id'           => $userId,
            'outbound_order_id' => $sfTransferOrder->id,
            'sf_user_id'        => 1,
            'state'             => SfTransferOrder::STATE_ACCEPTED,
            'transaction_id'    => 'TEST_TRANSFER_TX_' . uniqid(),
            'company_code'      => 'A3069',
            'warehouse_code'    => 'IL1',
            'erp_order'         => 'ERP_TRANSFER_' . rand(100000, 999999),
            'shipment_id'       => 'SHIP_TRANSFER_' . rand(100000, 999999),
            'receiver_company'  => 'ACME LTD',
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ]);

        $artisan = new EmptyCommodityStorage();
        $artisan->userIds = [$userId];
        $artisan->setLaravel(app());

        $tester = new CommandTester($artisan);
        $tester->execute(['--save' => 1]);

        // 验证转运订单删除任务被派发
        Queue::assertPushedOn('sf-express:transfer-order-admin-delete-status', SfTransferOrderDeleteStatus::class);
        // 订单未被直接删除（由 Job 处理）
        $this->assertDatabaseHas('outbound_orders', ['id' => $sfTransferOrder->id, 'deleted_at' => null]);
    }

    /**
     * @group testEmptyCommodityStorage
     * 测试转运库存清理（is_transport=true）
     */
    public function testHandleWithTransportStorage()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        // 创建转运储位
        $transportStorage = factory(WarehouseStorage::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => null, // 转运库存可能没有 commodity_id
            'is_transport' => true,
        ]);

        // 创建箱子
        $transportBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $transportStorage->id,
        ]);

        // 创建箱子物品
        $transportBoxCommodity = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'mounted_count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => WarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            'box_id' => $transportBox->id,
        ]);

        // 创建储位历史记录
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => 80000,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $transportStorage->id,
        ]);

        $artisan = new EmptyCommodityStorage();
        $artisan->userIds = [80000];
        $artisan->setLaravel(app());

        $tester = new CommandTester($artisan);
        $tester->execute(['--save' => 1]);

        // 验证转运库存被清空
        $transportBoxCommodity->refresh();
        $this->assertEquals(0, $transportBoxCommodity->mounted_count);
    }

    /**
     * @group testEmptyCommodityStorage
     * 测试禁用用户选项
     */
    public function testHandleWithDisableUserOption()
    {
        // 注意：UserPanelService 在 TestCase 中已被 mock
        // 这里测试 --disableuser 选项不会导致错误
        $artisan = new EmptyCommodityStorage();
        $artisan->userIds = [80000];
        $artisan->setLaravel(app());

        $tester = new CommandTester($artisan);

        // 执行命令，确保不会抛出异常
        $tester->execute(['--save' => 0, '--disableuser' => true]);
        $this->assertEquals(0, $tester->getStatusCode());
    }

    /**
     * @group testEmptyCommodityStorage
     * 测试商品禁用状态
     */
    public function testHandleWithCommodityDisable()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
            'state' => 'enabled',
        ]);

        // 创建商品仓库关联
        CommodityWarehouse::create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'total_mounted_count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        // 创建储位
        $storage = factory(WarehouseStorage::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'is_transport' => false,
        ]);

        // 创建箱子
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);

        // 创建箱子物品
        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'mounted_count' => 50,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => WarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            'box_id' => $box->id,
        ]);

        // 创建储位历史记录
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => 80000,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $storage->id,
        ]);

        $artisan = new EmptyCommodityStorage();
        $artisan->userIds = [80000];
        $artisan->setLaravel(app());

        $tester = new CommandTester($artisan);
        $tester->execute(['--save' => 1]);

        // 验证商品状态被禁用
        $commodity->refresh();
        $this->assertEquals('disabled', $commodity->state);

        // 验证仓库库存被清零
        $warehousePivot = $commodity->warehouses()->where('warehouse_id', 1)->first();
        $this->assertEquals(0, $warehousePivot->total_mounted_count);
    }

    /**
     * @group testEmptyCommodityStorage
     * 测试普通订单直接删除
     */
    public function testHandleWithNormalOrderDelete()
    {
        $userId = 80000;

        // 创建普通订单（非平台订单）
        $normalOrder = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'state' => OutboundOrder::STATE_DRAFT,
        ]);

        $artisan = new EmptyCommodityStorage();
        $artisan->userIds = [$userId];
        $artisan->setLaravel(app());

        $tester = new CommandTester($artisan);
        $tester->execute(['--save' => 1]);

        // 验证普通订单被直接删除
        $normalOrder->refresh();
        $this->assertNotNull($normalOrder->deleted_at);
    }

    /**
     * @group testEmptyCommodityStorage
     * 测试 save=0 模式下不执行实际操作
     */
    public function testHandleWithSaveZero()
    {
        $userId = 80000;

        // 创建普通订单
        $normalOrder = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'state' => OutboundOrder::STATE_DRAFT,
        ]);

        // 创建商品和库存
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
            'state' => 'enabled',
        ]);

        CommodityWarehouse::create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'total_mounted_count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $storage = factory(WarehouseStorage::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'is_transport' => false,
        ]);

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);

        $boxCommodity = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'mounted_count' => 50,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => WarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            'box_id' => $box->id,
        ]);

        // 创建储位历史记录
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $userId,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $storage->id,
        ]);

        $artisan = new EmptyCommodityStorage();
        $artisan->userIds = [$userId];
        $artisan->setLaravel(app());

        $tester = new CommandTester($artisan);
        $tester->execute(['--save' => 0]);

        // 验证订单未被删除
        $normalOrder->refresh();
        $this->assertNull($normalOrder->deleted_at);

        // 验证库存未被清空
        $boxCommodity->refresh();
        $this->assertEquals(50, $boxCommodity->mounted_count);

        // 验证商品状态未被改变
        $commodity->refresh();
        $this->assertEquals('enabled', $commodity->state);
    }

    /**
     * @group testEmptyCommodityStorage
     * 测试异常货物删除（save=0 模式不删除）
     */
    public function testHandleWithReturnPlanEntryErrorSaveZero()
    {
        $userId = 80000;

        // 创建异常货物记录
        $returnPlanError = factory(ReturnPlanEntryError::class)->create([
            'user_id' => $userId,
        ]);

        $artisan = new EmptyCommodityStorage();
        $artisan->userIds = [$userId];
        $artisan->setLaravel(app());

        $tester = new CommandTester($artisan);
        $tester->execute(['--save' => 0]);

        // 验证 save=0 模式下异常货物记录不被删除
        $this->assertDatabaseHas('return_plan_entry_errors', [
            'id' => $returnPlanError->id,
        ]);
    }

    /**
     * @group testEmptyCommodityStorage
     * 测试异常货物删除（save=1 模式删除）
     */
    public function testHandleWithReturnPlanEntryErrorSaveOne()
    {
        $userId = 80000;

        // 创建异常货物记录
        $returnPlanError = factory(ReturnPlanEntryError::class)->create([
            'user_id' => $userId,
        ]);

        $artisan = new EmptyCommodityStorage();
        $artisan->userIds = [$userId];
        $artisan->setLaravel(app());

        $tester = new CommandTester($artisan);
        $tester->execute(['--save' => 1]);

        // 验证异常货物记录被删除（软删除）
        $this->assertSoftDeleted('return_plan_entry_errors', [
            'id' => $returnPlanError->id,
        ]);
    }

    /**
     * @group testEmptyCommodityStorage
     * 测试弃置任务 save=0 模式
     */
    public function testHandleBacklogWithSaveZero()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        $storage = factory(WarehouseStorage::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'is_transport' => false,
        ]);

        // 创建弃置任务
        $commodityDiscard = factory(CommodityDiscard::class)->create([
            'state' => CommodityDiscard::STATE_DRAFT,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'user_id' => $commodity->user_id,
            'count' => 10,
        ]);

        $backlog = factory(WarehouseStorageCommodityBacklog::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'warehouses_storages_id' => $storage->id,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD,
            'source_id' => $commodityDiscard->id
        ]);

        $artisan = new EmptyCommodityStorage();
        $artisan->userIds = [80000];
        $artisan->setLaravel(app());

        $tester = new CommandTester($artisan);
        $tester->execute(['--save' => 0]);

        // 验证弃置任务未被取消
        $commodityDiscard->refresh();
        $backlog->refresh();
        $this->assertEquals(CommodityDiscard::STATE_DRAFT, $commodityDiscard->state);
        $this->assertEquals(WarehouseStorageCommodityBacklog::STATUS_DRAFT, $backlog->status);
    }
}
