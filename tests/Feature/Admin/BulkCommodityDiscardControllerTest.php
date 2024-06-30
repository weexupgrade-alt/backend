<?php

namespace Tests\Feature\Admin;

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
use App\BulkCommodityDiscardRecord;
use App\BulkWarehouseBox;
use App\Jobs\BackendTaskProcessJob;
use App\Services\BackendTask\BTaskAdminBulkCommodityDiscardCancel;
use App\Services\Inventory\Manager\BulkDiscardManager;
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

        $bulkWarehouseBox = BulkWarehouseBox::outboundBuild(
            ['commodity' => $bulkCommodity, 'count' => 1],
            1,
            BulkWarehouseStorage::SOURCE_BULK_COMMODITY_DISCARD
        );
        $bulkWarehouseBox->setMeta('commodity', $bulkCommodity);

        $inventoryManager = new BulkDiscardManager($bulkWarehouseBox);
        $inventoryManager->doInventory();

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
        BulkWarehouseStorage::scatterPutawayWithNewContainer($bulkCommodity->id, 1, 2, [
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'count' => 2,
            'from' => 'special_admin_scatter_putaway',
        ]);

        // 断言储位 take_batch_id 和 take_batch_time 是否更新
        $container->refresh();
        $this->assertNotNull($container->take_batch_id);
        $this->assertNotNull($container->take_batch_time);

        $discard = factory(BulkCommodityDiscard::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user->id,
            'warehouse_id' => 1,
            'count' => 2,
            'state' => BulkCommodityDiscard::STATE_CONFIRM
        ]);
        $this->adminSignIn()->putJson(
            route('admin.bulk-commodity-discard.finish', ['id' => $discard->id])
        )->assertStatus(200);

        // 断言出库日志
        $log = BulkWarehouseInventoryLog::query()
            ->where('commodity_id', $bulkCommodity->id)
            ->latest()
            ->first();

        $this->assertEquals(InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD, $log->change_method);
        $this->assertEquals(2, $log->deduce_quantity);
        $this->assertEquals(2, $log->before_quantity);
        $this->assertEquals(0, $log->after_quantity);
        $this->assertEquals($container->id, $log->container_id);
        $this->assertEquals($bulkCommodity->user_id, $log->user_id);

        // 断言库存
        $bulkCommodity->refresh();
        $this->assertEquals(0, $bulkCommodity->availableCount(1));

        // 断言弃置记录
        $this->assertEquals(1, BulkCommodityDiscardRecord::where([
            'warehouse_id' => $discard->warehouse_id,
            'user_id' => $discard->user_id,
            'container_id' => $container->id,
            'container' => $container->container_id,
            'barCode' => $discard->commodity->barCode,
            'number' => $discard->count,
        ])->count());

        // 断言储位 take_batch_id 和 take_batch_time 清除
        $container->refresh();
        $this->assertNull($container->take_batch_id);
        $this->assertNull($container->take_batch_time);
    }

    /**
     * 大宗订单弃置成功 - BulkStorageBoxItem 不够减扣
     * 实际操作中因为控制器中有验证，BulkStorageBoxItem 不够减扣的话直接在减库存之前就终止，走不到 BulkWarehouseStorage@outbound 不够减扣的逻辑分支
     * 为了方便测试这里跳过了库存验证进行了测试，结果符合预期，提交代码是会注释掉这个测试
     */
    // public function testDiscardFinishItemCountLackSuccess()
    // {
        // $bulkCommodity = factory(BulkCommodity::class)->create([
        //     'user_id' => $this->user->id,
        // ]);
        // $container = factory(BulkWarehouseStorage::class)->create([
        //     'type' => 'box',
        //     'warehouse_id' => 1,
        //     'user_id' => null,
        //     'source' => null,
        // ]);
        // $this->mockDispatch([], [$container]);
        // // 通过零星上架 1 个
        // BulkWarehouseStorage::scatterPutawayWithNewContainer($bulkCommodity->id, 1, 1, [
        //     'commodity_id' => $bulkCommodity->id,
        //     'warehouse_id' => 1,
        //     'count' => 1,
        //     'from' => 'special_admin_scatter_putaway',
        // ]);

        // // 通过零星上架 2 个
        // BulkWarehouseStorage::scatterPutawayWithNewContainer($bulkCommodity->id, 1, 2, [
        //     'commodity_id' => $bulkCommodity->id,
        //     'warehouse_id' => 1,
        //     'count' => 1,
        //     'from' => 'special_admin_scatter_putaway',
        // ]);

        // $discard = factory(BulkCommodityDiscard::class)->create([
        //     'commodity_id' => $bulkCommodity->id,
        //     'user_id' => $bulkCommodity->user->id,
        //     'warehouse_id' => 1,
        //     'count' => 4,
        //     'state' => BulkCommodityDiscard::STATE_CONFIRM
        // ]);
        // $response = $this->adminSignIn()->putJson(
        //     route('admin.bulk-commodity-discard.finish', ['id' => $discard->id])
        // );
        // $response->assertStatus(200);

        // // 断言出库日志
        // $log = BulkWarehouseInventoryLog::query()
        //     ->where('commodity_id', $bulkCommodity->id)
        //     ->latest()
        //     ->first();

        // $this->assertEquals(InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD, $log->change_method);
        // $this->assertEquals(3, $log->deduce_quantity);
        // $this->assertEquals(3, $log->before_quantity);
        // $this->assertEquals(0, $log->after_quantity);
        // $this->assertEquals($bulkCommodity->user_id, $log->user_id);

        // // 断言库存
        // $bulkCommodity->refresh();
        // $this->assertEquals(0, $bulkCommodity->availableCount(1));

        // // 断言弃置记录
        // $this->assertEquals(2, BulkCommodityDiscardRecord::query()
        //     ->where([
        //         'warehouse_id' => $discard->warehouse_id,
        //         'user_id' => $discard->user_id,
        //         'barCode' => $discard->commodity->barCode,
        //     ])
        //     ->latest()
        //     ->count());
    // }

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
        $discards = BulkCommodityDiscard::all()->pluck('id');
        Queue::fake();
        $this->adminSignIn()->deleteJson(
            route('admin.bulk-commodity-discard.batch-cancel'),
            [
                'ids' => $discards,
            ]
        )->assertStatus(200)
        ->assertJsonFragment(['totalTargetNum' => 10]);
        Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
        $taskCount = BackendTask::where('type', BTaskAdminBulkCommodityDiscardCancel::TYPE)->count();
        $this->assertEquals(1, $taskCount);
    }
    /**
     * 大宗弃置批量作废 所有页执行
     */
    public function testDiscardBatchCancelWithFilterSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(BulkCommodityDiscard::class, 10)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => BulkCommodityDiscard::STATE_CONFIRM
        ]);
        Queue::fake();
        $this->adminSignIn()->deleteJson(
            route('admin.bulk-commodity-discard.batch-cancel'),
            [
                'warehouseId' => 1,
                'state' => BulkCommodityDiscard::STATE_CONFIRM,
                'userId' => $bulkCommodity->user->id,
            ]
        )->assertStatus(200)
        ->assertJsonFragment(['totalTargetNum' => 10]);
        Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
    }
    /**
     * 大宗弃置批量作废 所有页执行失败，数量过大
     */
    public function testDiscardBatchCancelWithTotalExceedFail()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $generated = BTaskAdminBulkCommodityDiscardCancel::$maxTargetsNum + 1;
        factory(BulkCommodityDiscard::class, $generated)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => BulkCommodityDiscard::STATE_CONFIRM
        ]);
        $this->adminSignIn()->deleteJson(
            route('admin.bulk-commodity-discard.batch-cancel'),
            [
                'warehouseId' => 1,
                'state' => BulkCommodityDiscard::STATE_CONFIRM
            ]
        )->assertStatus(400)
        ->assertSee('数目过大');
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
        $discards = BulkCommodityDiscard::all()->pluck('id');
        Queue::fake();
        $this->adminSignIn()->putJson(
            route('admin.bulk-commodity-discard.batch-finish'),
            [
                'ids' => $discards,
            ]
        )->assertStatus(200)
        ->assertJsonFragment(['totalTargetNum' => 10]);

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
    /**
     * 大宗弃置批量完成参数不正确
     */
    public function testDiscardBatchFinishWithWrongStateFail()
    {
        $this->adminSignIn()->putJson(
            route('admin.bulk-commodity-discard.batch-finish'),
            [
                'warehouseId' => 1,
                'state' => BulkCommodityDiscard::STATE_FINISHED
            ]
        )->assertStatus(400)
        ->assertSee('只有确认状态的弃置订单才能执行批量操作');
    }
    /**
     * 大宗弃置搜索订单
     */
    public function testDiscardSearchDeletedOnlySuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $discard = factory(BulkCommodityDiscard::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => BulkCommodityDiscard::STATE_CONFIRM
        ]);
        $discard2 = factory(BulkCommodityDiscard::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $bulkCommodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => BulkCommodityDiscard::STATE_CONFIRM
        ]);
        $discard->delete();
        // 已作废
        $this->adminSignIn()->getJson(
            route('admin.bulk-commodity-discard.index', ['state' => BulkCommodityDiscard::STATE_DELETED])
        )->assertStatus(200)
        ->assertJsonFragment(['id' => $discard->id,'show_state' => 'deleted']);
        // 已确认
        $this->adminSignIn()->getJson(
            route('admin.bulk-commodity-discard.index', ['state' => BulkCommodityDiscard::STATE_CONFIRM])
        )->assertStatus(200)
        ->assertJsonFragment(['id' => $discard2->id,'show_state' => 'confirmed']);
    }
}
