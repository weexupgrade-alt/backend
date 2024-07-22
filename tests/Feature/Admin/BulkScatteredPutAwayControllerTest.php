<?php

namespace Tests\Feature\Admin;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class BulkScatteredPutAwayControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use SignIn;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->user = User::query()->first();
    }

    /**
     * 测试库存被锁住，应当无法零星下架
     */
    public function testBulkScatterDeduceWhileLockStore()
    {
        $this->mockUserPanel([]);
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $container = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $bulkCommodity->user_id,
            'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulkCommodity->id,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $bulkStorageBoxItem = factory(BulkStorageBoxItem::class)->create([
            'container_id' => $container->container_id,
            'box_id' => $bulkStorageBox->id,
            'commodity_id' => $bulkCommodity->id,
            'mounted_count' => 1,
            'count' => 1,
            'put_on_at' => now()->addDays(-1),
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $container->take_batch_id = $bulkStorageBoxItem->id;
        $container->take_batch_time = $bulkStorageBoxItem->put_on_at;
        $container->save();

        // 因为这里是 mock 的 BulkStorageBoxItem 需要给 BulkCommodityWarehouse 也增加对应的数量
        $bulkCommodity->addWarehouseMountedCount(2, 1);

        // 锁住库存
        $storage = BulkCommodityWarehouse::where([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
        ])->first();
        $storage->sorting_count = 1;
        $storage->save();

        $response = $this->adminSignIn()->postJson(
            route('admin.bulk-scattered.change'),
            [
                'count' => 1,
                'change-method' => 'deduce',
                'commodity_id' => $bulkCommodity->id,
                'warehouse_id' => 1,
                'container_id' => $container->id,
            ]
        );
        $response->assertStatus(400)->assertSee('只能从非转运储位,且未锁定部分扣减库存');
    }

    /**
     * 零星上下架查询时，能得到储位及其库存数量
     */
    public function testQueryCheckContainerMountedCount()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulkCommodity->id,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'container_id' => $bulkWarehouseStorage->container_id,
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $bulkWarehouseStorage2 = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulkCommodity->id,
        ]);
        $bulkStorageBox2 = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage2->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'container_id' => $bulkWarehouseStorage2->container_id,
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkStorageBox2->id,
            'mounted_count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $response = $this->adminSignIn()->get(route('admin.bulk-scattered.query', [
            'warehouseId' => 1,
            'barCode' => $bulkCommodity->barCode,
        ]));
        $response->assertOk();
        // 看到库存总量
        $this->assertEquals(200, $response->json('data.commodity.sum_mounted_count'));
    }
}
