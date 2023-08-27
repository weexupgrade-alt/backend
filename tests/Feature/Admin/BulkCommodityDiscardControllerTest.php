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
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;
use App\Services\BackendTask\BTaskAdminBulkCommodityDiscardFinish;
use App\BackendTask;
use App\Jobs\BackendTaskProcessJob;
use Illuminate\Support\Facades\Queue;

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
        factory(BulkWarehouseStorage::class)->create([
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
        factory(BulkWarehouseStorage::class)->create($containerData);
        factory(BulkWarehouseStorage::class)->create($containerData);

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

    /**
     * 大宗订单弃置成功
     */
    public function testDiscardFinishSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ]);
        $this->mockDispatch([], [$container]);
        // 通过零星上架
        BulkWarehouseStorage::scatterPutawayWithNewContainer($bulkCommodity->id, 1, 1, [
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'count' => 1,
            'from' => 'special_admin_scatter_putaway',
        ]);
        $discard = factory(BulkCommodityDiscard::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => BulkCommodityDiscard::STATE_CONFIRM
        ]);
        $this->adminSignIn()->putJson(
            route('admin.bulk-commodity-discard.finish', ['id' => $discard->id])
        )->assertStatus(200);
    }

    /**
     * 大宗弃置完成参数不正确
     */
    public function testDiscardFinishFail()
    {
        $this->adminSignIn()->putJson(
            route('admin.bulk-commodity-discard.finish', ['id' => 999])
        )->assertStatus(400)
        ->assertSee('未找到弃置订单');
    }

    /**
     * 大宗弃置批量作废成功
     */
    public function testDiscardBatchCancelSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(BulkCommodityDiscard::class, 10)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
        ]);
        $ids = [];
        $discards = BulkCommodityDiscard::all();
        foreach ($discards as $i => $row) {
            $ids[] = $row->id;
            $row->state = $i % 2 == 0 ? BulkCommodityDiscard::STATE_FINISHED : BulkCommodityDiscard::STATE_CONFIRM;
            $row->save();
        }
        // 一半成功，一半失败
        $this->adminSignIn()->deleteJson(
            route('admin.bulk-commodity-discard.batch-cancel'),
            [
                'ids' => $ids,
            ]
        )->assertStatus(200)
        ->assertJsonFragment(['success' => 5,'fail' => 5]);
    }

    /**
     * 大宗弃置批量作废参数不正确
     */
    public function testDiscardBatchCancelFail()
    {
        $this->adminSignIn()->deleteJson(
            route('admin.bulk-commodity-discard.batch-cancel'),
            [
                'ids' => '1,2,3',
            ]
        )->assertStatus(400)
        ->assertSee('参数格式不正确');
    }

    /**
     * 大宗弃置批量完成
     */
    public function testDiscardBatchFinishSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(BulkCommodityDiscard::class, 10)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
        ]);
        $ids = [];
        $discards = BulkCommodityDiscard::all();
        foreach ($discards as $i => $row) {
            $ids[] = $row->id;
            $row->state = $i % 2 == 0 ? BulkCommodityDiscard::STATE_DRAFT : BulkCommodityDiscard::STATE_CONFIRM;
            $row->save();
        }
        Queue::fake();
        $this->adminSignIn()->putJson(
            route('admin.bulk-commodity-discard.batch-finish'),
            [
                'ids' => $ids,
            ]
        )->assertStatus(200);

        Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
        $taskCount = BackendTask::where('type', BTaskAdminBulkCommodityDiscardFinish::TYPE)->count();
        $this->assertEquals(1, $taskCount);
    }
    /**
     * 大宗弃置批量完成参数不正确
     */
    public function testDiscardBatchFinishFail()
    {
        $this->adminSignIn()->putJson(
            route('admin.bulk-commodity-discard.batch-finish'),
            [
                'ids' => '1,2,3',
            ]
        )->assertStatus(400)
        ->assertSee('参数格式不正确');
    }
}
