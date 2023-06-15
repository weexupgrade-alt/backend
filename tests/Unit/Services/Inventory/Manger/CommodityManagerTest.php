<?php

namespace Tests\Unit\Services\Inventory\Manger;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Services\Inventory\Manager\CommodityManager;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

class CommodityManagerTest extends FeatureTestCase
{
    /**
     * 测试 doInventorySuccess 方法
     * 该方法主要作用是发送站内信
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

        $storage = WarehousesStorage::where('warehouse_id', $warehouse_id)->first();
        $storage->commodity_id = $commodity->id;
        $storage->save();

        factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $warehouse_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->id,
            'warehouse_id' => $warehouse_id,
            'released_at' => null
        ]);

        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => $container->id,
            ])->id,
            'mounted_count' => 1,
        ]);
        BulkCommodityWarehouse::where([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $warehouse_id,
        ])->update([
            'total_mounted_count' => 1
        ]);

        $manager = new CommodityManager($commodity);
        $manager->setBulkCommodity($bulkCommodity);
        $manager->setExternalData(['warehouse_id' => 1,]);
        $manager->doInventory();
        $manager->doInventorySuccess();
        // 因为message_server 已经被mock了，这里断言不会发生异常
        $this->expectOutputString("");
    }
}
