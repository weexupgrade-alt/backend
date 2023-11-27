<?php

namespace Tests\Unit\Services\Inventory\Manger;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\Services\Inventory\Manager\CommodityManager;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

class CommodityManagerTest extends FeatureTestCase
{
    /**
     * 测试小转大
     */
    public function testDoInventorySuccess()
    {
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([
            'credit' => 1000,
            'balance' => 1000,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ]);
        $this->mockDispatch([], [$container->toArray()]);
        $warehouse_id = 1;

        //构建商品、储位、上架批次
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        $commodityContainer = WarehousesStorage::where('warehouse_id', $warehouse_id)->first();
        $commodityContainer->commodity_id = $commodity->id;
        $commodityContainer->storage_area = Warehouse::AREA_RACK;
        $commodityContainer->save();

        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $warehouse_id,
            'commodity_id' => $commodity->id,
            'container_id' => $commodityContainer->container_id,
            'warehouse_id' => $warehouse_id,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $commodityContainer->take_batch_id = $batch->id;
        $commodityContainer->take_batch_time = $batch->put_on_at;
        $commodityContainer->save();

        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => $container->id,
            ])->id,
            'mounted_count' => 1,
        ]);
        $bulkCommodityWarehouse = BulkCommodityWarehouse::where([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $warehouse_id,
        ])->first();
        $bulkCommodityWarehouse->update([
            'total_mounted_count' => 1
        ]);

        $commodity->toBulkCommodity(1, $warehouse_id, $bulkCommodity->barCode);
        $task = WarehouseStorageTask::latest()->first();
        $task->runEvent('start');
        $task->finish();

        // 断言小包少了一个库存， 大宗多了一个库存
        $this->assertEquals($commodityContainer->refresh()->getTotalMountedCountAttribute(), 99);
        $this->assertEquals($bulkCommodityWarehouse->refresh()->total_mounted_count, 2);
    }
}
