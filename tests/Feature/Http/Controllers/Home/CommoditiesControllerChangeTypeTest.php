<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Models\WarehouseStorageTask;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\Assert;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/CommoditiesController.php
 */
class CommoditiesControllerChangeTypeTest extends FeatureTestCase
{
    use DatabaseTransactions;

    private int $userId = 80000;
    private int $warehouseId = 1;

    private string $uri = 'home/commodities/%s/change-type';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
        $this->user = User::where(['id' => $this->userId])->first();
        $this->withoutExceptionHandling();
    }

    /**
     * ChangeType 提交的JSON格式
     * @param int $mountedCount
     * @param string $barCode
     * @return array
     */
    private function formatGetChangeTypeBody(int $count, string $barCode)
    {
        return [
            'count' => '1',
            'newBarCode' => $barCode,
        ];
    }

    /**
     * @param array $chargeDetails
     * @param string $chargeName
     * @return bool
     */
    private function checkChargeExist(array $chargeDetails, string $chargeName)
    {
        foreach ($chargeDetails as $chargeVal) {
            if (isset($chargeVal['name']) && $chargeVal['name'] == $chargeName) {
                return true;
            }
        }
        return false;
    }

    /**
     * 构造数据
     */
    private function factoryChangeType(int $mountedCount = 1)
    {
        $userId = $this->userId;
        $warehouseId = $this->warehouseId;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $batch = factory(WarehousesStorageCommodity::class)->create([
            'warehouse_id' => $warehouseId,
            'container_id' => $container->container_id,
            'commodity_id' => $commodity->id,
            'mounted_count' => $mountedCount,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $batch->released_at = null;
        $batch->save();
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
        ]);
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouseId,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => null,
            'source' => null,
        ]);
        $box = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $boxItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $box->id
        ]);
        $getStorageReturn = [[
            'type' => 'box',
            'warehouse_id' => $warehouseId,
            'container_id' => $bulkWarehouseStorage->container_id
        ]];
        $this->mockDispatch($container->toArray(), $getStorageReturn);
        return [$commodity, $container, $batch];
    }

    /**
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testCommodityChangeToBulk()
    {
        [$commodity, $container, $batch] = $this->factoryChangeType(10);
        $body = $this->formatGetChangeTypeBody(1, $commodity->barCode);
        $response = $this->signIn($this->user)->json('PATCH', sprintf($this->uri, $commodity->id), $body);
        $response->assertStatus(200);
        // 断言生成了一个 task ，但还未生成下架方案
        $task = WarehouseStorageTask::where([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $this->warehouseId,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
        ])->first();
        $this->assertNotEmpty($task);
        $this->assertEquals($task->status, WarehouseStorageTask::STATUS_DRAFT);
        // 断言log
        $this->assertEquals($task->log->meta['warehouse_id'], $this->warehouseId);
        $this->assertEquals($task->log->meta['commodity_id'], $commodity->id);
        $this->assertEmpty($task->backLogs());

        $this->checkTaskList($task);
        $this->checkStart($task, $container, $batch);

        $this->checkFinish($task, $container, $batch, $commodity);
    }

    public function checkStart(WarehouseStorageTask $task, $container, $batch)
    {
        $task->runEvent('start');
        $task->refresh();
        $this->assertEquals($task->status, WarehouseStorageTask::STATUS_STARTING);
        $backlog = $task->backLogs()->first();
        // 断言一下生成的下架方案
        $this->assertEquals($backlog->warehouses_storages_id, $container->id);
        $this->assertEquals($backlog->container_id, $container->container_id);
        $this->assertEquals($backlog->batch_id, $batch->id);
        $this->assertEquals($backlog->count, 1);
    }

    private function checkTaskList(WarehouseStorageTask $task)
    {
        $this->signIn($this->user)->get(route('home.storage-task.list'))
            ->assertOk()->assertSee($task->id);
    }

    private function checkFinish(WarehouseStorageTask $task, $container, $batch, $commodity)
    {
        $task->runEvent('finish');

        //验证小包产品库存扣减验证-1
        $warehousesStorageCommodity = WarehousesStorageCommodity::where(['commodity_id' => $task->commodity_id])->get();
        Assert::assertEquals($warehousesStorageCommodity->sum('mounted_count'), 9);

        //验证是否有正常新增大宗产品
        $bulkCommodity = BulkCommodity::where([
            'user_id' => $this->userId,
            'SKU' => $commodity->SKU,
        ])->get();
        Assert::assertEquals($bulkCommodity->count(), 1);
        $bulkCommodityId = $bulkCommodity[0]->id;

        //验证大宗产品库存扣减验证 +1
        $bulkStorageBoxItems = BulkStorageBoxItem::where(['commodity_id' => $bulkCommodityId])
            ->get();
        Assert::assertEquals($bulkStorageBoxItems->sum('mounted_count'), 1);

        // 验证大宗产品出入库日志上架总数
        $log = BulkWarehouseInventoryLog::where([
            'commodity_id' => $bulkCommodityId,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId
        ])->orderByDesc("id")->get();
        dd(BulkWarehouseInventoryLog::all());exit;
        Assert::assertEquals(1, $log->count());
        Assert::assertEquals(1, $log[0]["after_quantity"]);
    }

    /**
     * 验证小包产品库存扣减验证/上架时间转移验证
     * 验证大宗产品库存增加/出入库日志/正常占用储位验证
     *
     * @group warehouses_storage_3.0
     * @return void
     * @note 因为储位3.0后，这个的测试方案已经不适用了,将在 task 中来测试
     */
//    public function testChangeTypeInventory()
//    {
//        $mountedCount = 10;
//        list($commodities) = $this->factoryChangeType($mountedCount);
//        $changeTypeCount = 1;
//        $mountedCount -= $changeTypeCount;
//        $body = $this->formatGetChangeTypeBody($changeTypeCount, $commodities->barCode);
//        $response = $this->json('PATCH', sprintf($this->uri, $commodities->id), $body);
//        $response->assertStatus(200);
//
//        //验证小包产品库存扣减验证-1
//        $warehousesStorageCommodity = WarehousesStorageCommodity::where(['commodity_id' => $commodities->id])->get();
//        Assert::assertEquals($warehousesStorageCommodity->sum('mounted_count'), $mountedCount);
//
//        //验证是否有正常新增大宗产品
//        $bulkCommodity = BulkCommodity::where([
//            'user_id' => $this->userId,
//            'SKU' => $commodities->SKU,
//        ])->get();
//        Assert::assertEquals($bulkCommodity->count(), $changeTypeCount);
//        $bulkCommodityId = $bulkCommodity[0]->id;
//
//        //验证大宗产品库存扣减验证-1
//        $bulkStorageBoxItems = BulkStorageBoxItem::where(['commodity_id' => $bulkCommodityId])->get();
//        Assert::assertEquals($bulkStorageBoxItems->sum('mounted_count'), $changeTypeCount);
//
//        //验证大宗产品出入库日志上架总数
//        $log = BulkWarehouseInventoryLog::where([
//            'commodity_id' => $bulkCommodityId,
//            'user_id' => $this->userId,
//            'warehouse_id' => $this->warehouseId
//        ])->orderByDesc("id")->get();
//        Assert::assertEquals(1, $log->count());
//        Assert::assertEquals($changeTypeCount, $log[0]["after_quantity"]);
//
//        //验证大宗产品还是有占用到储位
//        $containers = BulkWarehouseStorage::where([
//            'warehouse_id' => $this->warehouseId,
//            'source' => 'from_commodity',
//            "type" => BulkWarehouseStorage::TYPE_BOX,
//        ])->whereNotNull('container_id')->get();
//        Assert::assertEquals($containers->count(), 1);
//
//        //验证上架时间转移
//        $bulkBatch = BulkWarehousesPutStorageBatch::where([
//            'warehouse_id' => $this->warehouseId,
//            'source_id' => $commodities->id,
//        ])->get();
//        Assert::assertEquals($warehousesStorageCommodity[0]->put_on_at, $bulkBatch[0]->put_at);
//    }
}
