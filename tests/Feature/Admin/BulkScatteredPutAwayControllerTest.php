<?php

namespace Tests\Feature\Admin;

use App\AdminRole;
use App\AdminUser;
use App\BulkCommodity;
use App\BulkCommodityWarehouse;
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

        $this->mock("dispatch_service", function ($mock) use ($container) {
            $mock->shouldReceive('getBulkStorage')->withAnyArgs()->andReturn([
                [
                    'id' => 1,
                    'type' => 'box',
                    'warehouse_id' => 1,
                    'container_id' => $container->container_id
                ]
            ]);
            $mock->shouldReceive('bulkStorageHold')->withAnyArgs();
        });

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
}
