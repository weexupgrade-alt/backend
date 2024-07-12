<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class BulkWarehouseStorageTaskControllerTest extends FeatureTestCase
{
    use RefreshDatabase;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
        $this->mockMessageServer();
    }

    /**
     * 大宗商品库内转移 - 搜索（没有任务，展示储位信息）
     */
    public function testTransferSearchShowContainerSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $containerRack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $containerStack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);

        $this->adminSignIn()->get(route("admin.bulk-storage-task.commodity-transfer-search", [
            'barCode' => $bulkCommodity->barCode,
        ]))->assertStatus(200)
            // 断言有流通区储位
            ->assertSee($containerRack->id)
            // 断言有密集区储位
            ->assertSee($containerStack->id);
    }
    /**
     * 大宗商品库内转移 - 搜索（展示任务信息）
     */
    public function testTransferSearchShowTaskSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $recommandContainer = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 200,
            'release_at' => null,
        ]);
        $containerStack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $bulkBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkBox->id,
            'warehouse_id' => $containerStack->warehouse_id,
            'storage_area' => $containerStack->storage_area,
            'container_id' => $containerStack->container_id,
        ]);
        $task = factory(WarehouseStorageTask::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER,
            'user_id' => $bulkCommodity->user_id,
        ]);
        $task->log()->create([
            'meta' => [
                'from_container_id' => $containerStack->id,
            ],
        ]);

        $this->adminSignIn()->get(route("admin.bulk-storage-task.commodity-transfer-search", [
            'barCode' => $bulkCommodity->barCode,
        ]))->assertStatus(200)
        // 断言返回已有任务
        ->assertSee($task->id)
        // 断言返回推荐储位
        ->assertSee($recommandContainer->id);
    }
    /**
     * 大宗商品库内转移 - 创建转移
     */
    public function testCreateTransferTaskSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $containerRack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $bulkBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkBox->id,
            'warehouse_id' => $containerRack->warehouse_id,
            'storage_area' => $containerRack->storage_area,
            'container_id' => $containerRack->container_id,
        ]);
        $recommandContainer = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'allow_type' => BulkWarehouseStorage::ALLOW_TYPE_ALL,
            'release_at' => null,
        ]);

        $this->adminSignIn()->postJson(
            route("admin.bulk-storage-task.commodity-transfer-create"),
            [
                'commodity_id' => $bulkCommodity->id,
                'storage_area' => Warehouse::AREA_RACK,
                'container_id' => $containerRack->container_id,
                'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER,
            ]
        )->assertStatus(200)
        // 推荐空余储位
        ->assertSee($recommandContainer->id);
    }
    /**
     * 大宗商品库内转移 - 跨区转移
     * group BulkTransfer
     */
    public function testCreateCrossTransferTaskSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $containerStack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $bulkBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        $stackItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkBox->id,
            'warehouse_id' => $containerStack->warehouse_id,
            'storage_area' => $containerStack->storage_area,
            'container_id' => $containerStack->container_id,
        ]);
        $containerStack->take_batch_id = $stackItem->id;
        $containerStack->take_batch_time = $stackItem->put_on_at;
        $containerStack->save();
        $recommandContainer = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'allow_type' => BulkWarehouseStorage::ALLOW_TYPE_ALL,
            'release_at' => null,
        ]);
        $this->adminSignIn()->postJson(
            route("admin.bulk-storage-task.commodity-transfer-create"),
            [
                'commodity_id' => $bulkCommodity->id,
                'storage_area' => $containerStack->storage_area,
                'container_id' => $containerStack->container_id,
                'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER,
                'count' => 1,
            ]
        )->assertStatus(200)
        // 推荐空余储位
        ->assertSee($recommandContainer->id);
    }
    /**
     * 大宗商品库内转移 - 跨区转移无可用储位
     * group BulkTransfer
     */
    public function testCreateCrossTransferTaskFail()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $containerStack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $bulkBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        $stackItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkBox->id,
            'warehouse_id' => $containerStack->warehouse_id,
            'storage_area' => $containerStack->storage_area,
            'container_id' => $containerStack->container_id,
        ]);
        $containerStack->take_batch_id = $stackItem->id;
        $containerStack->take_batch_time = $stackItem->put_on_at;
        $containerStack->save();
        $this->adminSignIn()->postJson(
            route("admin.bulk-storage-task.commodity-transfer-create"),
            [
                'commodity_id' => $bulkCommodity->id,
                'storage_area' => $containerStack->storage_area,
                'container_id' => $containerStack->container_id,
                'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER,
                'count' => 1,
            ]
        )->assertStatus(422)
        // 无可用储位
        ->assertSee('\u65e0\u53ef\u7528\u50a8\u4f4d');
    }
    /**
     * 大宗商品库内转移 - 完成跨区域转移
     */
    public function testFinishCrossAreaTransferTaskSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $containerRack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $rackBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $rackBox->id,
            'warehouse_id' => $containerRack->warehouse_id,
            'storage_area' => $containerRack->storage_area,
            'container_id' => $containerRack->container_id,
        ]);
        $containerStack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'allow_type' => BulkWarehouseStorage::ALLOW_TYPE_ALL,
            'maxcount' => 200,
            'release_at' => null,
        ]);
        $stackBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        $stackItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $stackBox->id,
            'warehouse_id' => $containerStack->warehouse_id,
            'storage_area' => $containerStack->storage_area,
            'container_id' => $containerStack->container_id,
            'mounted_count' => 10,
        ]);
        $containerStack->take_batch_id = $stackItem->id;
        $containerStack->take_batch_time = $stackItem->put_on_at;
        $containerStack->save();
        $task = factory(WarehouseStorageTask::class)->create([
            'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER,
            'source_id' => $bulkCommodity->id,
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user_id,
            'count' => 10
        ]);
        $task->log()->create([
            'meta' => [
                'from_container_id' => $containerRack->id,
            ],
        ]);

        $this->adminSignIn()->postJson(
            route("admin.bulk-storage-task.commodity-transfer-finish"),
            [
                'id' => $task->id,
                'storage_area' => $containerStack->storage_area,
                'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER,
                'container_id' => $containerStack->container_id
            ]
        )->assertStatus(200);
        $this->assertEquals(WarehouseStorageTask::STATUS_FINISHED, $task->refresh()->status);
    }
    /**
     * 大宗商品库内转移 - 完成同区域转移
     */
    public function testFinishSameAreaTransferTaskSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $containerRack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'user_id' => $bulkCommodity->user_id,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $rackBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        $rackItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $rackBox->id,
            'warehouse_id' => $containerRack->warehouse_id,
            'storage_area' => $containerRack->storage_area,
            'container_id' => $containerRack->container_id,
        ]);
        $containerRack->take_batch_id = $rackItem->id;
        $containerRack->take_batch_time = $rackItem->put_on_at;
        $containerRack->save();
        factory(BulkStorageHistory::class)->create([
            'container_id' => $containerRack->id,
            'user_id' => $bulkCommodity->user_id,
            'released_at' => null,
        ]);
        $targetContaner = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'allow_type' => BulkWarehouseStorage::ALLOW_TYPE_ALL,
            'release_at' => null,
        ]);
        factory(BulkStorageBox::class)->create([
            'container_id' => $targetContaner->id,
        ]);

        $task = factory(WarehouseStorageTask::class)->create([
            'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER,
            'source_id' => $bulkCommodity->id,
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user_id,
            'count' => $containerRack->total_mounted_count
        ]);
        $task->log()->create([
            'meta' => [
                'from_container_id' => $containerRack->id,
            ],
        ]);

        $this->adminSignIn()->postJson(
            route("admin.bulk-storage-task.commodity-transfer-finish"),
            [
                'id' => $task->id,
                'storage_area' => $targetContaner->storage_area,
                'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER,
                'container_id' => $targetContaner->container_id
            ]
        )->assertStatus(200);
        $this->assertEquals(WarehouseStorageTask::STATUS_FINISHED, $task->refresh()->status);
    }
    /**
     * 大宗商品库内转移 - 同区域转移历史储位失败
     */
    public function testFinishSameAreaTransferTaskFail()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $containerRack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'user_id' => $bulkCommodity->user_id,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $rackBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        $rackItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $rackBox->id,
            'warehouse_id' => $containerRack->warehouse_id,
            'storage_area' => $containerRack->storage_area,
            'container_id' => $containerRack->container_id,
        ]);
        $containerRack->take_batch_id = $rackItem->id;
        $containerRack->take_batch_time = $rackItem->put_on_at;
        $containerRack->save();
        factory(BulkStorageHistory::class)->create([
            'container_id' => $containerRack->id,
            'user_id' => $bulkCommodity->user_id,
            'released_at' => null,
        ]);
        $targetContaner = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'allow_type' => BulkWarehouseStorage::ALLOW_TYPE_OUTBOUND, // 历史储位类型
            'release_at' => null,
        ]);
        factory(BulkStorageBox::class)->create([
            'container_id' => $targetContaner->id,
        ]);

        $task = factory(WarehouseStorageTask::class)->create([
            'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER,
            'source_id' => $bulkCommodity->id,
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user_id,
            'count' => $containerRack->total_mounted_count
        ]);

        $this->adminSignIn()->postJson(
            route("admin.bulk-storage-task.commodity-transfer-finish"),
            [
                'id' => $task->id,
                'storage_area' => $targetContaner->storage_area,
                'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER,
                'container_id' => $targetContaner->container_id
            ]
        )->assertStatus(422)
        // 储位 XXX 为历史储位，不允许转入
        ->assertSee("\u4e3a\u5386\u53f2\u50a8\u4f4d\uff0c\u4e0d\u5141\u8bb8\u8f6c\u5165");
    }
    /**
     * 大宗商品补货 - 可补货列表
     */
    public function testCanTransferListSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $containerRack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $rackBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $rackBox->id,
            'warehouse_id' => $containerRack->warehouse_id,
            'storage_area' => $containerRack->storage_area,
            'container_id' => $containerRack->container_id,
            'mounted_count' => 1,
        ]);
        $containerStack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $stackBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        $stackItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $stackBox->id,
            'warehouse_id' => $containerStack->warehouse_id,
            'storage_area' => $containerStack->storage_area,
            'container_id' => $containerStack->container_id,
        ]);
        $containerStack->take_batch_id = $stackItem->id;
        $containerStack->take_batch_time = $stackItem->put_on_at;
        $containerStack->save();
        // 构造有等待补货的订单
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => $containerRack->warehouse_id,
            'state' => BulkOutboundOrder::STATE_WAITING_FOR_SORT,
        ]);
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 10,
            'lock_status' => OrderItem::SKU_WAIT_SUPPLY,
            'delivery_id' => factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $order->id
            ])
        ]);
        $this->adminSignIn()->get(route("admin.bulk-storage-task.can-transfer-list", [
            'barCode' => $bulkCommodity->barCode,
            'container_id' => $containerRack->contaier_id,
        ]))
        ->assertStatus(200)
        // 断言有等待补货的订单
        ->assertJsonFragment(['wait_supply_order' => 1]);
    }
    /**
     * 大宗商品补货 - 创建手动补货
     */
    public function testCreateTransferSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $containerRack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'allow_type' => BulkWarehouseStorage::ALLOW_TYPE_ALL,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $rackBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        $rackItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $rackBox->id,
            'warehouse_id' => $containerRack->warehouse_id,
            'storage_area' => $containerRack->storage_area,
            'container_id' => $containerRack->container_id,
            'mounted_count' => 1,
        ]);
        $containerRack->take_batch_id = $rackItem->id;
        $containerRack->take_batch_time = $rackItem->put_on_at;
        $containerRack->save();
        $containerStack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $stackBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        $stackItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $stackBox->id,
            'warehouse_id' => $containerStack->warehouse_id,
            'storage_area' => $containerStack->storage_area,
            'container_id' => $containerStack->container_id,
        ]);
        $containerStack->take_batch_id = $stackItem->id;
        $containerStack->take_batch_time = $stackItem->put_on_at;
        $containerStack->save();
        // 需要补满的数量(最大可放入数量 - 已有数量)
        $supplyCount = $containerRack->maxcount - $containerRack->total_mounted_count;
        $this->adminSignIn()->postJson(
            route("admin.bulk-storage-task.create-transfer"),
            [
                'ids' => $containerRack->id,
            ]
        )->assertStatus(200)
        // 断言创建了补货任务,并且补货数量为需要补满的数量
        ->assertJsonFragment([
            'source_type' => WarehouseStorageTask::SOURCE_BULK_RACK_COMMODITIES_TRANSFER,
            'status' => 'starting',
            'count' => $supplyCount,
        ]);
    }
    /**
     * 大宗商品补货 - 创建订单补货
     */
    public function testCreateOrderTransferSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $containerRack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'allow_type' => BulkWarehouseStorage::ALLOW_TYPE_ALL,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $rackBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $rackBox->id,
            'warehouse_id' => $containerRack->warehouse_id,
            'storage_area' => $containerRack->storage_area,
            'container_id' => $containerRack->container_id,
            'mounted_count' => 10,
        ]);
        $containerStack = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $stackBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        $stackItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $stackBox->id,
            'warehouse_id' => $containerStack->warehouse_id,
            'storage_area' => $containerStack->storage_area,
            'container_id' => $containerStack->container_id,
        ]);
        $containerStack->take_batch_id = $stackItem->id;
        $containerStack->take_batch_time = $stackItem->put_on_at;
        $containerStack->save();
        // 构造有等待补货的订单
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => $containerRack->warehouse_id,
            'state' => BulkOutboundOrder::STATE_WAITING_FOR_SORT,
        ]);
        $orderItem = factory(BulkOutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 10,
            'lock_status' => OrderItem::SKU_WAIT_SUPPLY,
            'delivery_id' => factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $order->id
            ])
        ]);
        // 需要补满的数量(最大可放入数量 - 已有数量)
        $supplyCount = $containerRack->maxcount - $containerRack->total_mounted_count;
        $this->adminSignIn()->postJson(
            route("admin.bulk-storage-task.create-outbound-transfer"),
            [
                'order_id' => $order->id,
                'item_id' => $orderItem->id,
            ]
        )->assertStatus(200)
        // 断言创建了补货任务,并且补货数量为需要补满的数量
        ->assertJsonFragment([
            'source_type' => WarehouseStorageTask::SOURCE_BULK_OUTBOUND_RACK_COMMODITIES_TRANSFER,
            'source_id' => $order->id,
            'status' => 'starting',
            'count' => $supplyCount,
        ]);
    }
}
