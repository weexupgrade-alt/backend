<?php

namespace Tests\Feature\Admin;

use App\AdminRole;
use App\AdminUser;
use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\User;
use Carbon\Carbon;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\TestCase;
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
        //构建一个空储位
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ]);

        BulkWarehouseStorage::scatterPutawayWithNewContainer($bulkCommodity->id, 1, 1, [
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'count' => 1,
            'from' => 'special_admin_scatter_putaway',
        ]);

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
     * 零星上下架查询时，得到的储位可用库存，应当是减去了分拣锁定库存的
     */
    public function testQueryCheckContainerMountedCount()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 100,
        ]);
        // 假设分拣中占用为10， 那么读到的储位可用库存应当为 90
        $storage = BulkCommodityWarehouse::where([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
        ])->first();
        $storage->sorting_count = 10;
        $storage->save();

        $response = $this->adminSignIn()->get(route('admin.bulk-scattered.query', [
            'warehouseId' => 1,
            'barCode' => $bulkCommodity->barCode,
        ]));
        $response->assertStatus(200)->assertJsonFragment([
            'mounted_count' => 90,
        ]);
    }
}
