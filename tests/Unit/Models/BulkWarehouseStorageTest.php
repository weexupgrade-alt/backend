<?php

namespace Tests\Unit\Models;

use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class BulkWarehouseStorageTest extends TestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $user = User::query()->first();
        $this->user = $user;
    }

    // @deprecated
//    public function testCacheChangedStorage()
//    {
//        $bulkWarehouseStorage = new BulkWarehouseStorage();
//        $bulkWarehouseStorage->cacheChangedStorage(123, 'A', 1, '456', 1);
//        $changedStorages = $this->getPrivateValue($bulkWarehouseStorage, 'changedStorages');
//        $this->assertArrayHasKey("123-A-1-456", $changedStorages);
//        $this->assertEquals(1, $changedStorages["123-A-1-456"]['count']);
//
//        $bulkWarehouseStorage->cacheChangedStorage(123, 'A', 1, '456', 2);
//        $changedStorages = $this->getPrivateValue($bulkWarehouseStorage, 'changedStorages');
//        $this->assertEquals(3, $changedStorages["123-A-1-456"]['count']);
//
//        $bulkWarehouseStorage->cacheChangedStorage(321, 'B', 1, '654', 100);
//        $changedStorages = $this->getPrivateValue($bulkWarehouseStorage, 'changedStorages');
//        $this->assertEquals(100, $changedStorages["321-B-1-654"]['count']);
//    }

    public function testTryRelease()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => 80000
        ]);
        factory(BulkStorageHistory::class)->create([
            'container_id' => $container->id,
            'user_id' => 80000,
            'released_at' => null
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 0,
        ]);

        $bulkStorageBox->tryRelease();
        $container->tryRelease();
        $container->refresh();
        $this->assertEquals($container->user_id, null);
        $this->assertEquals($container->source, null);
    }

    /**
     * 带转运标识的储位
     * 当箱子释放时is_full变为false
     * 当储位释放时is_transport变为false
     */
    public function testTryReleaseWhenContainerIsTransportAndFull()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => 80000,
            'is_transport' => true,
            'is_full' => true
        ]);
        factory(BulkStorageHistory::class)->create([
            'container_id' => $container->id,
            'user_id' => 80000,
            'released_at' => null
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 0,
        ]);

        $bulkStorageBox->tryRelease();
        $container->refresh();
        $this->assertEquals($container->is_full, false); // 清除储位标识
        $container->tryRelease();
        $container->refresh();
        $this->assertEquals($container->user_id, null);
        $this->assertEquals($container->source, null);
        $this->assertEquals($container->is_transport, false); // 清除储位标识
    }

// @deprecated
//    public function testTryHold()
//    {
//        $container = factory(BulkWarehouseStorage::class)->create([
//            'warehouse_id' => 1,
//            'type' => BulkWarehouseStorage::TYPE_BOX,
//            'user_id' => null,
//            'source' => null,
//        ]);
//        $container->tryHold(80000, BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY, 1);
//        $container->refresh();
//        $this->assertEquals($container->user_id, 80000);
//    }

// @deprecated BulkWarehouseStorage::allocateContainer 方法已经不存在了
//    public function testAllocateContainer()
//    {
//        $bulkCommodity = factory(Commodity::class)->create([
//            'user_id' => 80000,
//        ]);
//        $bulkWarehouseBox = BulkWarehouseBox::putAwayBuild(
//            [
//                'commodity' => $bulkCommodity,
//                'count' => 1
//            ],
//            1,
//            BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY,
//            null,
//            false,
//            false
//        );
//        $container = factory(BulkWarehouseStorage::class)->create([
//            'warehouse_id' => 1,
//            'type' => BulkWarehouseStorage::TYPE_BOX,
//            'user_id' => null,
//            'source' => null,
//        ]);
//        $allocateContainer = BulkWarehouseStorage::allocateContainer($bulkWarehouseBox);
//        $this->assertEquals($allocateContainer->id, $container->id);
//    }
}
