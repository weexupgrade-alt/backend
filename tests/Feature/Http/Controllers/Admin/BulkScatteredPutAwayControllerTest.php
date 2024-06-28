<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\Models\WarehouseStorageTask;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/BulkScatteredPutAwayController.php
 */
class BulkScatteredPutAwayControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 零星下架 - 创建任务 - 并完成任务 - 成功
     * @return void
     */
    public function testChangeDeduceNormalSuccess()
    {
        $warehouseId = 1;
        $commodity = factory(BulkCommodity::class)->create();
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $commodity->user_id,
            'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'is_transport' => false,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $bulkStorageBoxItem = factory(BulkStorageBoxItem::class)->create([
            'container_id' => $bulkWarehouseStorage->container_id,
            'box_id' => $bulkStorageBox->id,
            'commodity_id' => $commodity->id,
            'mounted_count' => 100,
            'count' => 100,
            'put_on_at' => now()->addDays(-1),
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $bulkStorageBoxItem1 = factory(BulkStorageBoxItem::class)->create([
            'box_id' => $bulkStorageBox->id,
            'commodity_id' => $commodity->id,
            'mounted_count' => 100,
            'count' => 100,
            'put_on_at' => now(),
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $bulkWarehouseStorage->take_batch_id = $bulkStorageBoxItem->id;
        $bulkWarehouseStorage->take_batch_time = $bulkStorageBoxItem->put_on_at;
        $bulkWarehouseStorage->save();

        // 因为这里是 mock 的 BulkStorageBoxItem 需要给 BulkCommodityWarehouse 也增加对应的数量
        $commodity->addWarehouseMountedCount(200, $warehouseId);
        $response = $this->adminSignIn()->json('POST', 'admin/bulk-scattered-change', [
            'count' => 2,
            'change-method' => 'deduce',
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
        ]);
        $response->assertStatus(200);

        // 是否返回下架方案
        $response->assertSee('backlogs');

        // 是否返回拼接的储位编号
        $response->assertSee($bulkWarehouseStorage->join_container_id);

        $responseData = json_decode($response->getContent(), true)['data'];
        // 拿到下架任务 id
        $taskId = $responseData['id'];

        // 完成大宗零星下架任务
        $task = WarehouseStorageTask::query()->find($taskId);

        // 完成任务
        $response = $this->adminSignIn()->post(route("admin.storage-task.finish"), [
            'ids' => $task->id,
        ]);
        $response->assertOk();

        $task->refresh();
        // 断言 task 状态
        $this->assertEquals(WarehouseStorageTask::STATUS_FINISHED, $task->status);

        // 断言出库日志
        $log = BulkWarehouseInventoryLog::query()
            ->where('commodity_id', $commodity->id)
            ->latest()
            ->first();

        $this->assertEquals(BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY, $log->change_method);
        $this->assertEquals(InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE, $log->event);
        $this->assertEquals(2, $log->deduce_quantity);
        $this->assertEquals(200, $log->before_quantity);
        $this->assertEquals(198, $log->after_quantity);
        $this->assertEquals($commodity->user_id, $log->user_id);
        $this->assertEquals($bulkWarehouseStorage->container_id, $log->container_id);

        // 断言库存
        $commodity->refresh();
        $this->assertEquals(198, $commodity->availableCount($warehouseId));
        // 断言是否下架的最早上架的 boxItem
        $bulkStorageBoxItem->refresh();
        $this->assertEquals(98, $bulkStorageBoxItem->mounted_count);
        $this->assertEquals(100, $bulkStorageBoxItem->count);
        $bulkStorageBoxItem1->refresh();
        $this->assertEquals(100, $bulkStorageBoxItem1->mounted_count);
        $this->assertEquals(100, $bulkStorageBoxItem1->count);
    }
}
