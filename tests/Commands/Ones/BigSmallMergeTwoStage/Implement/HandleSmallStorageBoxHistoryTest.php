<?php

namespace Ones\BigSmallMergeTwoStage\Implement;

use App\WarehouseStorageBox;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Tests\Unit\UnitTestCase;

class HandleSmallStorageBoxHistoryTest extends UnitTestCase
{
    /**
     * @test
     * @group big-small-merge-two
     * @group handle-small-storage-box-history
     */
//    public function testHandleSmallStorageBoxHistory()
//    {
//        // 生成一些测试数据
//        // 先来一些储位占据的数据
//        $list = [
//            WarehousesStorage::query()
//                ->where([
//                    'storage_area' => Warehouse::AREA_RACK,
//                    'warehouse_id' => 1,
//                    'container_id' => 1,
//                ])->first(),
//            WarehousesStorage::query()
//                ->where([
//                    'storage_area' => Warehouse::AREA_RACK,
//                    'warehouse_id' => 1,
//                    'container_id' => 2,
//                ])->first(),
//            WarehousesStorage::query()
//                ->where([
//                    'storage_area' => Warehouse::AREA_RACK,
//                    'warehouse_id' => 1,
//                    'container_id' => 3,
//                ])->first(),
//        ];
//
//        $batchs = [];
//        foreach ($list as $key => $item) {
//            $item->commodity_id = ($key + 1);
//            $item->user_id = 80000;
//            $item->save();
//            $batchs[] = factory(WarehousesStorageCommodity::class)->create([
//                'warehouse_id' => $item->warehouse_id,
//                'storage_area' => $item->storage_area,
//                'container_id' => $item->container_id,
//                'mounted_count' => 2,
//                'count' => 2,
//                'commodity_id' => $item->commodity_id,
//                'user_id' => 80000,
//            ]);
//        }
//
//        // 开始执行脚本，验证！
//        $this->artisan('ones:big-small-merge-two-stage:implement:handle-small-storage-box-history')->assertSuccessful();
//
//        // 看下数据
//        foreach ($batchs as $batch) {
//            $batch->refresh();
//            $this->assertNotNull($batch->box_id);
//
//            // 确保 box_id 写入，现在开始回查数据保证没问题
//            $box = StorageBox::query()->find($batch->box_id);
//            // 再去查储位表
//            $storage = WarehousesStorage::query()->find($box->container_id);
//
//            $this->assertEquals($storage->container_id, $batch->container_id);
//            $this->assertEquals($storage->warehouse_id, $batch->warehouse_id);
//            $this->assertEquals($storage->storage_area, $batch->storage_area);
//        }
//    }
}
