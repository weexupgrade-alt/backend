<?php

namespace Tests\Feature\Admin;

use App\BackendTask;
use App\Commodity;
use App\CommodityDiscard;
use App\CommodityDiscardRecord;
use App\CommodityWarehouse;
use App\InventoryLog;
use App\Jobs\BackendTaskProcessJob;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Services\Business\BackendTask\BTaskAdminCommodityDiscardCancel;
use App\Services\Business\BackendTask\BTaskAdminCommodityDiscardFinish;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\SignIn;

class CommodityDiscardControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use SignIn;
    use WithFaker;

    private $user = null;
    protected $commodity;
    protected $userId;
    protected $warehouseId;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        // mock message service
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
        $this->user = User::query()->first();

        $this->userId = $this->user->id;
        $this->warehouseId = 1;
        $this->commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId
        ]);

        $this->factoryWarehouseStorage($this->commodity, $this->userId, $this->warehouseId, Warehouse::AREA_RACK);
    }

    /**
     * 模拟库存
     * @param mixed $commodity
     * @param mixed $userId
     * @param mixed $warehouseId
     * @param mixed $storageArea
     * @return void
     * @throws BindingResolutionException
     * @throws InvalidCastException
     */
    public function factoryWarehouseStorage($commodity, $userId, $warehouseId, $storageArea)
    {
        // 构造仓储货物
        $container = null;
        if ($storageArea == Warehouse::AREA_RACK) {
            //流通区只有一个储位
            $container = WarehouseStorage::query()->where([
                'commodity_id' => $commodity->id,
                'storage_area' => $storageArea,
                'warehouse_id' => $warehouseId,
            ])->first();
        }

        if (!$container) {
            $container = factory(WarehouseStorage::class)->create([
                'commodity_id' => $commodity->id,
                'storage_area' => $storageArea,
                'warehouse_id' => $warehouseId,
                'container_id' => mt_rand(70000, 80000),
            ]);
        }

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $commodity->user_id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $container->id,
        ]);

        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 10,
            'mounted_count' => 10,
            'user_id' => $userId,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $warehouseId,
            'released_at' => null,
            'storage_area' => $storageArea,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();

        $commodity->addWarehouseMountedCount(10, $warehouseId);

        $CommodityWarehouse = CommodityWarehouse::query()->where([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
        ])->exists();
        if (!$CommodityWarehouse) {
            $this->commodityWarehouseCreateOrUpdate([
                'commodity_id' => $commodity->id,
                'warehouse_id' => $warehouseId,
                'sorting_count' => 0,
                'total_mounted_count' => 10,
            ]);
        }

        $areaExists = CommodityWarehouse::query()->where([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'storage_area' => $storageArea,
        ])->exists();
        if (!$areaExists) {
            $this->commodityWarehouseCreateOrUpdate([
                'commodity_id' => $commodity->id,
                'warehouse_id' => $warehouseId,
                'storage_area' => $storageArea,
            ]);
        }
    }

    /**
     * 测试库存被锁住，应当无法弃置
     */
    public function testDiscardWhileLockStore()
    {
        $commodity = factory(Commodity::class)->create();
        $commodityDiscard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'count' => 1,
            'warehouse_id' => $this->warehouseId,
        ]);

        // 锁住库存
        $storage = CommodityWarehouse::where([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $this->warehouseId,
        ])->first();
        $storage->sorting_count = 10;
        $storage->save();

        // 当完成时，如果库存被锁定，应当抛出异常
        $commodityDiscard->state = CommodityDiscard::STATE_CONFIRM;
        $commodityDiscard->save();
        $response = $this->adminSignIn()->put(
            route('admin.commodity-discard.finish', ['id' => $commodityDiscard->id])
        );
        $response->assertStatus(400)->assertSee("商品库存不足");
    }

    /**
     * 完成-小包弃置订单-成功
     */
    public function testDiscardFinishSuccess()
    {
        $storage = CommodityWarehouse::where([
            'commodity_id' => $this->commodity->id,
            'warehouse_id' => $this->warehouseId,
        ])->first();
        $this->mockDispatch([$storage]);

        $discard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $this->commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId,
            'count' => 10,
            'state' => CommodityDiscard::STATE_DRAFT
        ]);
        $discard->confirm();

        $this->adminSignIn()->putJson(
            route('admin.commodity-discard.finish', ['id' => $discard->id])
        )->assertStatus(200);

        // 断言订单状态
        $discard->refresh();
        $this->assertEquals(CommodityDiscard::STATE_FINISHED, $discard->state);

        // 找到对应的一条出入库日志
        $log = WarehouseInventoryLog::where([
            'commodity_id' => $this->commodity->id,
            'change_method' => InventoryLog::CHANGE_METHOD_COMMODITY_DISCARD,
        ])->latest('id')->first();
        $this->assertEquals($log->deduce_quantity, 10);
        $this->assertEquals($log->before_quantity, 10);
        $this->assertEquals($log->after_quantity, 0);

        // 断言下架方案状态
        $this->assertEquals(1, WarehouseStorageCommodityBacklog::where([
            'commodity_id' => $discard->commodity_id,
            'warehouse_id' => $discard->warehouse_id,
            'source_id' => $discard->id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD,
            'status' => WarehouseStorageCommodityBacklog::STATUS_CONFIRM,
        ])->count());

        // 弃置记录
        $this->assertEquals(1, CommodityDiscardRecord::where([
            'warehouse_id' => $discard->warehouse_id,
            'user_id' => $discard->user_id,
            'barCode' => $discard->commodity->barCode,
            'number' => $discard->count,
        ])->count());
    }

    /**
     * 小包弃置完成参数不正确
     */
    public function testDiscardFinishFail()
    {
        $this->adminSignIn()->putJson(
            route('admin.commodity-discard.finish', ['id' => 999])
        )->assertStatus(400)
            ->assertSee('未找到弃置订单');
    }

    /**
     * 小包弃置完成 - 状态不正确
     */
    public function testDiscardFinishStateErrorFail()
    {
        $commodity = factory(Commodity::class)->create();
        $commodityDiscard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'count' => 1,
            'warehouse_id' => $this->warehouseId,
            'state' => CommodityDiscard::STATE_DRAFT,
        ]);

        $this->adminSignIn()->putJson(
            route('admin.commodity-discard.finish', ['id' => $commodityDiscard->id])
        )->assertStatus(400)
            ->assertSee('当前订单状态无法确认完成');
    }

    /**
     * 作废-小包弃置订单-成功
     */
    public function testDiscardCancelSuccess()
    {
        $storage = CommodityWarehouse::where([
            'commodity_id' => $this->commodity->id,
            'warehouse_id' => $this->warehouseId,
        ])->first();
        $this->mockDispatch([$storage]);

        $discard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $this->commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId,
            'count' => 10,
            'state' => CommodityDiscard::STATE_DRAFT
        ]);
        $discard->confirm();

        $this->adminSignIn()->delete(
            route('admin.commodity-discard.cancel', ['id' => $discard->id])
        )->assertStatus(200);

        // 断言订单状态
        $discard->refresh();
        $this->assertEquals(CommodityDiscard::STATE_DELETED, $discard->state);

        // 断言下架方案状态
        $this->assertEquals(1, WarehouseStorageCommodityBacklog::where([
            'commodity_id' => $discard->commodity_id,
            'warehouse_id' => $discard->warehouse_id,
            'source_id' => $discard->id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD,
            'status' => WarehouseStorageCommodityBacklog::STATUS_CANCEL,
        ])->count());
    }

    /**
     * 作废-小包弃置 - 状态不正确
     */
    public function testDiscardCancelStateErrorFail()
    {
        $commodity = factory(Commodity::class)->create();
        $commodityDiscard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'count' => 1,
            'warehouse_id' => $this->warehouseId,
            'state' => CommodityDiscard::STATE_FINISHED,
        ]);

        $this->adminSignIn()->delete(
            route('admin.commodity-discard.cancel', ['id' => $commodityDiscard->id])
        )->assertStatus(400)
            ->assertSee('当前状态不能作废');
    }

    /**
     * 小包弃置批量作废成功
     */
    public function testDiscardBatchCancelSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(CommodityDiscard::class, 10)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
        ]);
        $discards = CommodityDiscard::all()->pluck('id');
        Queue::fake();
        $this->adminSignIn()->deleteJson(
            route('admin.commodity-discard.batch-cancel'),
            [
                'ids' => $discards,
            ]
        )->assertStatus(200)
            ->assertJsonFragment(['totalTargetNum' => 10]);
        Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
        $taskCount = BackendTask::where('type', BTaskAdminCommodityDiscardCancel::TYPE)->count();
        $this->assertEquals(1, $taskCount);
    }

    /**
     * 小包弃置批量作废 所有页执行
     */
    public function testDiscardBatchCancelWithFilterSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(CommodityDiscard::class, 10)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => CommodityDiscard::STATE_CONFIRM
        ]);
        Queue::fake();
        $this->adminSignIn()->deleteJson(
            route('admin.commodity-discard.batch-cancel'),
            [
                'warehouseId' => 1,
                'state' => CommodityDiscard::STATE_CONFIRM,
                'userId' => $commodity->user->id,
            ]
        )->assertStatus(200)
            ->assertJsonFragment(['totalTargetNum' => 10]);
        Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
    }

    /**
     * 小包弃置批量作废 所有页执行失败，数量过大
     */
    public function testDiscardBatchCancelWithTotalExceedFail()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $generated = BTaskAdminCommodityDiscardCancel::$maxTargetsNum + 1;
        factory(CommodityDiscard::class, $generated)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => CommodityDiscard::STATE_CONFIRM
        ]);
        $this->adminSignIn()->deleteJson(
            route('admin.commodity-discard.batch-cancel'),
            [
                'warehouseId' => 1,
                'state' => CommodityDiscard::STATE_CONFIRM
            ]
        )->assertStatus(400)
            ->assertSee('数目过大');
    }

    /**
     * 小包弃置批量完成
     */
    public function testDiscardBatchFinishSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(CommodityDiscard::class, 10)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
        ]);
        $discards = CommodityDiscard::all()->pluck('id');
        Queue::fake();
        $this->adminSignIn()->putJson(
            route('admin.commodity-discard.batch-finish'),
            [
                'ids' => $discards,
            ]
        )->assertStatus(200)
            ->assertJsonFragment(['totalTargetNum' => 10]);

        Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
        $taskCount = BackendTask::where('type', BTaskAdminCommodityDiscardFinish::TYPE)->count();
        $this->assertEquals(1, $taskCount);
    }

    /**
     * 小包弃置批量完成参数不正确
     */
    public function testDiscardBatchFinishFail()
    {
        $response = $this->adminSignIn()->putJson(
            route('admin.commodity-discard.batch-finish'),
            [
                'ids' => '1,2,3',
            ]
        )->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('ids 必须是个数组', $content['message']);
    }

    /**
     * 小包弃置批量完成参数不正确
     */
    public function testDiscardBatchFinishWithWrongStateFail()
    {
        $this->adminSignIn()->putJson(
            route('admin.commodity-discard.batch-finish'),
            [
                'warehouseId' => 1,
                'state' => CommodityDiscard::STATE_FINISHED
            ]
        )->assertStatus(400)
            ->assertSee('只有确认状态的弃置订单才能执行批量操作');
    }

    /**
     * 小包弃置搜索订单
     */
    public function testDiscardSearchDeletedOnlySuccess()
    {
        // 普通查询
        $response = $this->adminSignIn()->getJson(
            route('admin.commodity-discard.index', [
                'multiSkuOrBarCode' => $this->faker()->randomNumber(),
                'userId' => 80000,
                'warehouseId' => 1,
            ])
        );
        $response->assertStatus(200);

        // 多个 barCode
        $response = $this->adminSignIn()->getJson(
            route('admin.commodity-discard.index', [
                'multiSkuOrBarCode' => $this->faker()->randomNumber() . ',' . $this->faker()->randomNumber(),
            ])
        );
        $response->assertStatus(200);

        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $discard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => CommodityDiscard::STATE_CONFIRM
        ]);
        $discard2 = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => CommodityDiscard::STATE_CONFIRM
        ]);
        $discard->cancel();

        // 已作废
        $response = $this->adminSignIn()->getJson(
            route('admin.commodity-discard.index', ['state' => CommodityDiscard::STATE_DELETED])
        );
        $response->assertStatus(200);
        $response->assertSee($discard->id);
        $response->assertSee('deleted');

        // 已确认
        $response = $this->adminSignIn()->getJson(
            route('admin.commodity-discard.index', ['state' => CommodityDiscard::STATE_CONFIRM])
        );
        $response->assertStatus(200);
        $response->assertSee($discard2->id);
        $response->assertSee('confirmed');
    }
}
