<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\Commodity;
use App\CommodityDiscard;
use App\BackendTask;
use App\CommodityWarehouse;
use App\Jobs\BackendTaskProcessJob;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Services\Business\BackendTask\BTaskCommodityDiscardConfirm;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\InvalidCastException;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class CommodityDiscardControllerTest extends FeatureTestCase
{
    protected $commodity;
    protected $userId;
    protected $warehouseId;


    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);

        $this->userId = 80000;
        $this->warehouseId = 1;
        $this->commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId
        ]);
        // 构造一个密集区储位、一个流通区储位，用于判断是否有限从密集区下架
        $this->factoryWarehouseStorage($this->commodity, $this->userId, $this->warehouseId, Warehouse::AREA_STACK);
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
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'storage_area' => $storageArea,
            'warehouse_id' => $warehouseId,
        ]);

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'sorting_count' => 0
        ]);

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);

        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 1,
            'mounted_count' => 1,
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

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'storage_area' => $storageArea,
        ]);
    }

    /**
     * 小包商品弃置列表 - 成功
     * @group commodity-discards
     */
    public function testIndex()
    {
        // 多个 barCode
        $response = $this->json('GET', 'home/commodity-discard', [
            'state' => '0',
            'warehouseId' => $this->warehouseId,
            'multiSkuOrBarCode' => (string)$this->commodity->SKU . ',3432432',
        ]);
        $response->assertStatus(200);

        $response = $this->json('POST', 'home/commodity-discard', [
            'total_mounted_count' => 1,
            'count' => '1',
            'commodityId' => $this->commodity->id,
        ]);

        $response = $this->json('GET', 'home/commodity-discard', [
            'state' => '0',
            'warehouseId' => $this->warehouseId,
            'multiSkuOrBarCode' => (string)$this->commodity->SKU,
        ]);
        $response->assertStatus(200);
        $response->assertSee($this->commodity->SKU);
    }

    /**
     * 小包商品弃置 - 创建 - 成功
     * @group commodity-discards
     */
    public function testStoreSuccess()
    {
        $response = $this->json('POST', 'home/commodity-discard', [
            'total_mounted_count' => 1,
            'count' => '1',
            'commodityId' => $this->commodity->id,
        ]);
        $response->assertStatus(200);
    }

    /**
     * 小包商品弃置 - 创建 - 库存不足 - 失败
     * @group commodity-discards
     */
    public function testStoreWhenCreateStockLackFail()
    {
        $response = $this->json('POST', 'home/commodity-discard', [
            'total_mounted_count' => 1,
            'count' => '10',
            'commodityId' => $this->commodity->id,
        ]);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '商品库存不足',
            'code' => 400,
            'data' => [],
            'meta' => [],
        ]);
    }

    /**
     * 小包商品弃置 - 确认 - 成功
     * @group commodity-discards
     */
    public function testConfirmSuccess()
    {
        $commodityDiscard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $this->commodity->id,
            'user_id' => $this->userId,
            'count' => 1,
            'warehouse_id' => $this->warehouseId,
        ]);

        $response = $this->json('PUT', 'home/commodity-discard/confirm/' . $commodityDiscard->id);
        $response->assertStatus(200);

        // 是否生成了 backlog
        $commodityDiscard->refresh();
        $this->assertEquals(1, $commodityDiscard->backlogs->count());

        // 状态是否变成了已确认
        $commodityDiscard->refresh();
        $this->assertEquals(CommodityDiscard::STATE_CONFIRM, $commodityDiscard->state);

        // 断言下架方案是否密集区
        $backLog = WarehouseStorageCommodityBacklog::query()
            ->where('commodity_id', $this->commodity->id)
            ->where('source', WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD)
            ->where('source_id', $commodityDiscard->id)
            ->latest()
            ->first();
        $this->assertEquals(Warehouse::AREA_STACK, $backLog->storage_area);
    }

    /**
     * 小包商品弃置确认失败 - 状态不正确
     * @group commodity-discards
     */
    public function testConfirmWhenCommodityDiscardsStateErrorFail()
    {
        $commodity = factory(Commodity::class)->create();
        $commodityDiscard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'count' => 1,
            'warehouse_id' => $this->warehouseId,
            'state' => CommodityDiscard::STATE_CONFIRM
        ]);

        $response = $this->put(
            route('home.commodity-discard.confirm', ['id' => $commodityDiscard->id]),
        );
        $response->assertStatus(400);
        $response->assertExactJson([
            'data' => [],
            'meta' => [],
            'message' => '当前状态不能确认',
            'code' => 400,
        ]);
    }

    /**
     * 小包商品弃置确认失败 - 库存不足
     * @group commodity-discards
     */
    public function testConfirmWhenCommodityDiscardsFail()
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
        $storage->sorting_count = 1;
        $storage->save();
        $response = $this->put(
            route('home.commodity-discard.confirm', ['id' => $commodityDiscard->id]),
        );
        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => "商品：{$commodity->barCode} 可用库存不足（0）",
            'code' => 0
        ]);
    }

    /**
     * 小包商品弃置 - 更新 - 成功
     * @group commodity-discards
     */
    public function testUpdateSuccess()
    {
        $commodityDiscard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $this->commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId,
        ]);

        $response = $this->json('PATCH', 'home/commodity-discard/' . $commodityDiscard->id, [
            'count' => '1'
        ]);
        $response->assertStatus(200);
    }

    /**
     * 小包商品弃置 - 更新 - 状态不支持修改 - 失败
     * @group commodity-discards
     */
    public function testUpdateWhenStateCantSupport()
    {
        $commodity = factory(Commodity::class)->create();
        $commodityDiscard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId,
            'state' => CommodityDiscard::STATE_FINISHED,
        ]);

        $response = $this->json('PATCH', 'home/commodity-discard/' . $commodityDiscard->id, [
            'count' => '1'
        ]);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '当前状态不能修改',
            'code' => 400,
            'data' => [],
            'meta' => [],
        ]);
    }

    /**
     * 小包商品弃置 - 更新 - 库存不足 - 失败
     * @group commodity-discards
     */
    public function testUpdateWhenStockLack()
    {
        $commodity = factory(Commodity::class)->create();
        $commodityDiscard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId,
        ]);

        $response = $this->json('PATCH', 'home/commodity-discard/' . $commodityDiscard->id, [
            'count' => '1'
        ]);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '商品库存不足',
            'code' => 400,
            'data' => [],
            'meta' => [],
        ]);
    }

    /**
     * 小包商品弃置 - 取消 - 成功
     * @group commodity-discards
     */
    public function testCancelSuccess()
    {
        $commodity = factory(Commodity::class)->create();
        $commodityDiscard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId,
        ]);

        $this->delete(
            route('home.commodity-discard.cancel', ['id' => $commodityDiscard->id])
        )->assertStatus(200);
        $this->assertEquals(0, CommodityDiscard::query()->count());
    }

    /**
     * 取消小包商品弃置列表 - 失败 - 当前状态不能作废
     * @group commodity-discards
     */
    public function testCancelWhenDeleteCommodityDiscardsFail()
    {
        $commodity = factory(Commodity::class)->create();
        $commodityDiscard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId,
            'state' => CommodityDiscard::STATE_CONFIRM
        ]);

        $this->delete(
            route('home.commodity-discard.cancel', ['id' => $commodityDiscard->id])
        )->assertStatus(400)
        ->assertSeeText('当前状态不能作废');
    }

    /**
     * 小包商品弃置批量确认 - 成功
     * @group commodity-discards
     */
    public function testConfirmWhenBatchConfirmCommodityDiscardsSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId,
        ]);
        factory(CommodityDiscard::class, 10)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId,
            'count' => 1,
        ]);
        $discards = CommodityDiscard::all()->pluck('id');
        Queue::fake();
        $this->putJson(
            route('home.commodity-discard.batch-confirm'),
            [
                'ids' => $discards,
            ]
        )->assertStatus(200)
        ->assertJsonFragment(['totalTargetNum' => 10]);

        Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
        $taskCount = BackendTask::where('type', BTaskCommodityDiscardConfirm::TYPE)->count();
        $this->assertEquals(1, $taskCount);
    }

    /**
     * 小包商品弃置批量确认 - 数目过大 - 失败
     * @group commodity-discards
     */
    public function testBatchConfirmWhenBatchConfirmCommodityDiscardsTaskTooMany()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId,
        ]);
        factory(CommodityDiscard::class, 1001)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId,
            'count' => 1,
        ]);
        $discards = CommodityDiscard::all()->pluck('id');
        Queue::fake();
        $this->putJson(
            route('home.commodity-discard.batch-confirm'),
            [
                'ids' => $discards,
            ]
        )->assertStatus(400)
        ->assertSee('当前可执行的该类订单数目为1001，数目过大，请缩小筛选范围。');
    }

    /**
     * 小包弃置批量确认参数不正确
     * @group commodity-discards2
     */
    public function testBatchConfirmWhenDiscardBatchConfirmFail()
    {
        $response = $this->putJson(
            route('home.commodity-discard.batch-confirm'),
            [
                'ids' => '1,2,3',
            ]
        );
        $response->assertStatus(400);
        $response->assertJson([
            'message' => 'ids 必须是个数组',
            'code' => 400,
        ]);
    }

    /**
     * 小包弃置批量确认参数不正确
     * @group commodity-discards
     */
    public function testBatchConfirmWhenDiscardBatchConfirmNullParamFail()
    {
        $this->putJson(
            route('home.commodity-discard.batch-confirm'),
        )->assertStatus(400)
        ->assertSee('指定的批量操作参数不正确');
    }

    /**
     * 小包商品弃置批量取消 - 非草稿状态 - 失败
     * @group commodity-discards
     */
    public function testBatchCancelWhenCommodityDiscardsNotDraft()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId,
        ]);
        factory(CommodityDiscard::class, 10)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId,
            'count' => 1,
        ]);
        $discards = CommodityDiscard::all()->pluck('id');
        Queue::fake();
        $this->deleteJson(
            route('home.commodity-discard.batch-cancel'),
            [
                'ids' => $discards,
                'state' => CommodityDiscard::STATE_CONFIRM
            ]
        )->assertStatus(400)
        ->assertSee('只有草稿状态的弃置订单才能执行批量操作');
    }

    /**
     * 小包商品弃置批量取消 - 成功
     * @group commodity-discards
     */
    public function testBatchCancelWhenCommodityDiscardsDraft()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId,
        ]);
        factory(CommodityDiscard::class, 10)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId,
            'count' => 1,
        ]);
        $discards = CommodityDiscard::all()->pluck('id');
        Queue::fake();
        $this->deleteJson(
            route('home.commodity-discard.batch-cancel'),
            [
                'ids' => $discards,
                'state' => CommodityDiscard::STATE_DRAFT
            ]
        )->assertStatus(200);
    }

    public function testIndexWhenNoFilterLimited3Months(): void
    {
        $recentCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $recentDiscard = $this->createCommodityDiscard($recentCommodity);

        $oldCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $oldDiscard = $this->createCommodityDiscard($oldCommodity, [
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->signIn($this->user)->get(route('home.commodity-discard.index', [
            'warehouseId' => 1,
        ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn($id) => (string)$id)
            ->all();
        $this->assertContains((string)$recentDiscard->id, $ids);
        $this->assertNotContains((string)$oldDiscard->id, $ids);
    }

    public function testIndexWhenSkuFilterNotLimited3Months(): void
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'DISCARD-SKU-001',
        ]);
        $oldDiscard = $this->createCommodityDiscard($commodity, [
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->signIn($this->user)->get(route('home.commodity-discard.index', [
            'warehouseId' => 1,
            'multiSkuOrBarCode' => $commodity->SKU,
        ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn($id) => (string)$id)
            ->all();
        $this->assertContains((string)$oldDiscard->id, $ids);
    }

    private function createCommodityDiscard(Commodity $commodity, array $overrides = []): CommodityDiscard
    {
        return factory(CommodityDiscard::class)->create(array_merge([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
        ], $overrides));
    }
}
