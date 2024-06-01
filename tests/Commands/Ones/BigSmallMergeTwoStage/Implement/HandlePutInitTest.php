<?php

namespace Ones\BigSmallMergeTwoStage\Implement;

use App\Commodity;
use App\InventoryLog;
use App\StorageHistory;
use App\Warehouse;
use App\WarehousesPutCommodityBatch;
use App\WarehousesPutStorageBatch;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Tests\Unit\UnitTestCase;

class HandlePutInitTest extends UnitTestCase
{
    /**
     * 测试一下初始化脚本
     * @group handle-put-init-test
     */
    public function testHandlePutInitTest()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        // 占据一个储位
        $storage = WarehousesStorage::query()
            ->where([
                'storage_area' => Warehouse::AREA_RACK,
                'warehouse_id' => 1,
            ])
            ->whereNull('commodity_id')
            ->first();

        // 创建两个批次
        $batch1 = factory(WarehousesStorageCommodity::class)->create([
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $storage->container_id,
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'user_id' => 80000,
            'mounted_count' => 10,
            'released_at' => null,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'box_id' => null,
            'storage_batch_id' => null,
        ]);
        $batch2 = factory(WarehousesStorageCommodity::class)->create([
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $storage->container_id,
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'user_id' => 80000,
            'mounted_count' => 10,
            'released_at' => null,
            'source' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
            'box_id' => null,
            'storage_batch_id' => null,
        ]);

        $storage->commodity_id = $commodity->id;
        $storage->take_batch_id = $batch1->id;
        $storage->take_batch_time = $batch1->put_on_at;
        $storage->save();

        // 执行脚本
        $this->artisan('ones:big-small-merge-two-stage:implement:handle-put-init')->assertSuccessful();

        // 查看下批次创建情况
        $batch = WarehousesPutStorageBatch::query()->get();
        // 应该产生了 两个批次数据
        $this->assertCount(2, $batch);

        $sourceList = $batch->pluck('source')->toArray();
        if ($sourceList != [InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY]) {
            $this->assertTrue(false);
        }

        // 根据两个批次表应该可以查到对应的批次数据表
        $batch->each(function ($item, $index) {
            $batchItem = WarehousesPutCommodityBatch::query()
                ->where('parent_batch_id', $item->id)
                ->get();
            $this->assertCount(1, $batchItem);
        });

        // 初始化一下 储位历史表试试，
        $this->artisan('ones:big-small-merge-two-stage:implement:handle-history-init')->assertSuccessful();
        $history = StorageHistory::query()
            ->get();
        $this->assertCount(1, $history);

        $history = $history->first();
        $this->assertEquals('box', $history->type);
        $this->assertEquals(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY, $history->source);
    }
}
