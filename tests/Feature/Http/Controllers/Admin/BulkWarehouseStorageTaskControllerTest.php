<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Models\WarehouseStorageTask;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class BulkWarehouseStorageTaskControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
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
            'release_at' => null,
        ]);

        $this->adminSignIn()->postJson(
            route("admin.bulk-storage-task.commodity-transfer-create"),
            [
                'commodity_id' => $bulkCommodity->id,
                'storage_area' => Warehouse::AREA_RACK,
                'container_id' => $containerRack->container_id,
                'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER,
                'count' => 1,
            ]
        )->assertStatus(200)
        // 推荐空余储位
        ->assertSee($recommandContainer->id);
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
            'maxcount' => 200,
            'release_at' => null,
        ]);
        $stackBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $stackBox->id,
            'warehouse_id' => $containerStack->warehouse_id,
            'storage_area' => $containerStack->storage_area,
            'container_id' => $containerStack->container_id,
            'mounted_count' => 10,
        ]);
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
        $targetContaner = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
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
}
