<?php

namespace Tests\Feature\Admin;

use App\AdminRole;
use App\AdminUser;
use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkCommodityWarehouse;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\InventoryLog;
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


    /**
     * @return void
     * @throws \App\Exceptions\InventoryException
     * @throws \App\Exceptions\LogicException
     * 断言弃置后，库存日志的 before_quantity 应当为弃置前该商品的总库存
     */
    public function testDiscardInventoryLogBeforeQuantity()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerData = [
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ];
        //构建一个空储位
        $container1 = factory(BulkWarehouseStorage::class)->create($containerData);
        $container2 = factory(BulkWarehouseStorage::class)->create($containerData);
        $this->mockDispatch([], [$container1->toArray(),$container2->toArray()]);

        // 上架2次，分别占据 $container1 $container2
        BulkWarehouseStorage::scatterPutawayWithNewContainer($bulkCommodity->id, 1, 1, [
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'count' => 1,
            'from' => 'special_admin_scatter_putaway',
        ]);
        BulkWarehouseStorage::scatterPutawayWithNewContainer($bulkCommodity->id, 1, 1, [
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'count' => 1,
            'from' => 'special_admin_scatter_putaway',
        ]);

        BulkCommodity::discard($bulkCommodity->id, 1, 1, 'random');
        // 找到对应的一条出入库日志，before_quantity 应当为 2
        $log = BulkWarehouseInventoryLog::where([
            'commodity_id' => $bulkCommodity->id,
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD,
        ])->latest('id')->first();

        $this->assertEquals($log->before_quantity, 2);
    }
}
