<?php

namespace Tests\Feature\Admin;

use App\AdminRole;
use App\AdminUser;
use App\BulkCommodity;
use App\BulkCommodityDiscard;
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

class BulkCommodityDiscardControllerTest extends FeatureTestCase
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
     * 测试库存被锁住，应当无法弃置
     */
    public function testDiscardWhileLockStore()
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

        // 创建一个弃置订单，应当抛出异常
        $response = $this->signIn($this->user)->postJson(
            route('bulk.commodity-discard.create'),
            [
                'count' => 1,
                'commodityId' => $bulkCommodity->id,
                'warehouseId' => 1,
            ]
        );
        $response->assertStatus(400)->assertSee('只能从非转运储位,且未锁定库存中弃置');

        // 假设已经创建成功，如果编辑时，应当也抛出异常
        $discard = BulkCommodityDiscard::create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => BulkCommodityDiscard::STATE_DRAFT,
        ]);
        $response = $this->signIn($this->user)->patchJson(
            route('bulk.commodity-discard.update', ['id' => $discard->id]),
            [
                'count' => 1,
                'commodityId' => $bulkCommodity->id,
                'warehouseId' => 1,
            ]
        );
        $response->assertStatus(400)->assertSee('只能从非转运储位,且未锁定库存中弃置');

        // 当完成时，如果库存被锁定，应当抛出异常
        $discard->state = BulkCommodityDiscard::STATE_CONFIRM;
        $discard->save();
        $response = $this->adminSignIn()->put(
            route('admin.bulk-commodity-discard.finish', ['id' => $discard->id])
        );
        $response->assertStatus(400)->assertSee('只能从非转运储位,且未锁定部分弃置');
    }
}
