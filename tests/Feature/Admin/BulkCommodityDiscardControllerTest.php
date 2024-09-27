<?php

namespace Tests\Feature\Admin;

use App\BackendTask;
use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkCommodityDiscardRecord;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\Jobs\BackendTaskProcessJob;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Services\BackendTask\BTaskAdminBulkCommodityDiscardCancel;
use App\Services\BackendTask\BTaskAdminBulkCommodityDiscardFinish;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\WarehouseManager;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

// 废弃
class BulkCommodityDiscardControllerTest extends FeatureTestCase
{
    // use DatabaseTransactions;
    // use SignIn;
    // use WithFaker;

    // private $user = null;

    // public function setUp(): void
    // {
    //     parent::setUp();
    //     $this->seed(TestingSeeder::class);
    //     $this->user = User::query()->first();
    //     $this->mockUserPanel([]);
    // }

    // /**
    //  * 模拟库存
    //  * @param mixed $commodity
    //  * @param mixed $userId
    //  * @param mixed $warehouseId
    //  * @param mixed $storageArea
    //  * @return BulkWarehouseStorage
    //  * @throws BindingResolutionException
    //  * @throws InvalidCastException
    //  */
    // public static function factoryWarehouseStorage($commodity, $userId, $warehouseId, $storageArea)
    // {
    //     // 构造仓储货物
    //     $container = $box = null;
    //     if ($storageArea == Warehouse::AREA_RACK) {
    //         //流通区只有一个储位
    //         $container = BulkWarehouseStorage::query()->where([
    //             'commodity_id' => $commodity->id,
    //             'storage_area' => $storageArea,
    //             'warehouse_id' => $warehouseId,
    //         ])->first();
    //         if ($container) {
    //             $box = BulkStorageBox::query()->where([
    //                 'container_id' => $container->id
    //             ])->first();
    //         }
    //     }
    //     if (!$container) {
    //         $container = factory(BulkWarehouseStorage::class)->create([
    //             'type' => BulkWarehouseStorage::TYPE_BOX,
    //             'is_transport' => false,
    //             'user_id' => $userId,
    //             'commodity_id' => $commodity->id,
    //             'storage_area' => $storageArea,
    //             'warehouse_id' => $warehouseId,
    //             'maxcount' => 1000,
    //             'is_transport' => false,
    //             'container_id' => mt_rand(10000, 50000),
    //         ]);

    //         factory(BulkStorageHistory::class)->create([
    //             'released_at' => null,
    //             'user_id' => $userId,
    //             'container_id' => $container->id,
    //         ]);

    //         $box = factory(BulkStorageBox::class)->create([
    //             'container_id' => $container->id
    //         ]);
    //     }

    //     $batch = factory(BulkStorageBoxItem::class)->create([
    //         'count' => 1,
    //         'mounted_count' => 1,
    //         'user_id' => $userId,
    //         'commodity_id' => $commodity->id,
    //         'container_id' => $container->container_id,
    //         'warehouse_id' => $warehouseId,
    //         'released_at' => null,
    //         'storage_area' => $storageArea,
    //         'box_id' => $box->id
    //     ]);
    //     $container->take_batch_id = $batch->id;
    //     $container->take_batch_time = $batch->put_on_at;
    //     $container->save();

    //     $bulkCommodityWarehouse = BulkCommodityWarehouse::query()->where([
    //         'commodity_id' => $commodity->id,
    //         'warehouse_id' => $warehouseId,
    //     ])->exists();
    //     if (!$bulkCommodityWarehouse) {
    //         factory(BulkCommodityWarehouse::class)->create([
    //             'commodity_id' => $commodity->id,
    //             'warehouse_id' => $warehouseId,
    //             'sorting_count' => 0,
    //             'total_mounted_count' => 0,
    //         ]);
    //     }

    //     $areaExists = WarehouseCommoditiesArea::query()->where([
    //         'commodity_id' => $commodity->id,
    //         'warehouse_id' => $warehouseId,
    //         'storage_area' => $storageArea,
    //     ])->exists();
    //     if (!$areaExists) {
    //         factory(WarehouseCommoditiesArea::class)->create([
    //             'commodity_id' => $commodity->id,
    //             'warehouse_id' => $warehouseId,
    //             'storage_area' => $storageArea,
    //         ]);
    //     }

    //     return $container;
    // }

    // /**
    //  * 测试库存被锁住，应当无法弃置
    //  */
    // public function testDiscardWhileLockStore()
    // {
    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //     ]);

    //     $this->factoryWarehouseStorage($bulkCommodity, $bulkCommodity->user_id, 1, Warehouse::AREA_RACK);

    //     $commodityWarehouse = $bulkCommodity->commodityWarehouse(1);
    //     $commodityWarehouse->total_mounted_count = 2;
    //     $commodityWarehouse->save();

    //     // 锁住库存
    //     $storage = BulkCommodityWarehouse::where([
    //         'commodity_id' => $bulkCommodity->id,
    //         'warehouse_id' => 1,
    //     ])->first();
    //     $storage->sorting_count = 1;
    //     $storage->save();

    //     // 创建一个弃置订单，应当抛出异常
    //     $response = $this->signIn($this->user)->postJson(
    //         route('bulk.commodity-discard.create'),
    //         [
    //             'count' => 1,
    //             'commodityId' => $bulkCommodity->id,
    //             'warehouseId' => 1,
    //         ]
    //     );
    //     $response->assertStatus(400)->assertSee('只能从非转运储位,且未锁定库存中弃置');

    //     // 假设已经创建成功，如果编辑时，应当也抛出异常
    //     $discard = BulkCommodityDiscard::create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'user_id' => $this->user->id,
    //         'warehouse_id' => 1,
    //         'count' => 1,
    //         'state' => BulkCommodityDiscard::STATE_DRAFT,
    //     ]);
    //     $response = $this->signIn($this->user)->patchJson(
    //         route('bulk.commodity-discard.update', ['id' => $discard->id]),
    //         [
    //             'count' => 1,
    //             'commodityId' => $bulkCommodity->id,
    //             'warehouseId' => 1,
    //         ]
    //     );
    //     $response->assertStatus(400)->assertSee('只能从非转运储位,且未锁定库存中弃置');

    //     // 当完成时，如果库存被锁定，应当抛出异常
    //     $discard->state = BulkCommodityDiscard::STATE_CONFIRM;
    //     $discard->save();
    //     $response = $this->adminSignIn()->put(
    //         route('admin.bulk-commodity-discard.finish', ['id' => $discard->id])
    //     );
    //     $response->assertStatus(400)->assertSee('只能从非转运储位,且未锁定部分弃置');
    // }


    // /**
    //  * @return void
    //  * @throws \App\Exceptions\InventoryException
    //  * @throws \App\Exceptions\LogicException
    //  * 断言弃置后，库存日志的 before_quantity 应当为弃置前该商品的总库存
    //  */
    // public function testDiscardInventoryLogBeforeQuantity()
    // {
    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //     ]);

    //     $this->factoryWarehouseStorage($bulkCommodity, $bulkCommodity->user_id, 1, Warehouse::AREA_RACK);
    //     $this->factoryWarehouseStorage($bulkCommodity, $bulkCommodity->user_id, 1, Warehouse::AREA_RACK);

    //     $commodityWarehouse = $bulkCommodity->commodityWarehouse(1);
    //     $commodityWarehouse->total_mounted_count = 2;
    //     $commodityWarehouse->save();

    //     $discard = factory(BulkCommodityDiscard::class)->create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'user_id' => $bulkCommodity->user->id,
    //         'warehouse_id' => 1,
    //         'count' => 1,
    //         'state' => BulkCommodityDiscard::STATE_CONFIRM
    //     ]);
    //     $discard->confirm();

    //     $inventoryManager = new WarehouseManager();
    //     $inventoryManager->outbound(
    //         $bulkCommodity->id,
    //         1,
    //         1,
    //         InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD,
    //         $discard->id,
    //         WarehousesStorageCommoditiesBacklog::SOURCE_BULK_COMMODITY_DISCARD
    //     );

    //     // 找到对应的一条出入库日志，before_quantity 应当为 2
    //     $log = BulkWarehouseInventoryLog::where([
    //         'commodity_id' => $bulkCommodity->id,
    //         'change_method' => InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD,
    //     ])->latest('id')->first();

    //     $this->assertEquals($log->before_quantity, 2);
    // }

    // /**
    //  * 大宗订单弃置成功
    //  */
    // public function testDiscardFinishSuccess()
    // {
    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //     ]);

    //     // 构造一个密集区储位、一个流通区储位，用于判断是否优先从密集区下架
    //     $container = $this->factoryWarehouseStorage($bulkCommodity, $bulkCommodity->user_id, 1, Warehouse::AREA_STACK);
    //     $containerRack = $this->factoryWarehouseStorage($bulkCommodity, $bulkCommodity->user_id, 1, Warehouse::AREA_RACK);

    //     $commodityWarehouse = $bulkCommodity->commodityWarehouse(1);
    //     $commodityWarehouse->total_mounted_count = 2;
    //     $commodityWarehouse->save();

    //     // 断言储位 take_batch_id 和 take_batch_time 是否更新
    //     $container->refresh();
    //     $this->assertNotNull($container->take_batch_id);
    //     $this->assertNotNull($container->take_batch_time);

    //     $discard = factory(BulkCommodityDiscard::class)->create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'user_id' => $bulkCommodity->user->id,
    //         'warehouse_id' => 1,
    //         'count' => 2,
    //         'state' => BulkCommodityDiscard::STATE_DRAFT
    //     ]);
    //     $discard->confirm();

    //     $this->adminSignIn()->putJson(
    //         route('admin.bulk-commodity-discard.finish', ['id' => $discard->id])
    //     )->assertStatus(200);

    //     // 断言出库日志
    //     $logs = BulkWarehouseInventoryLog::query()
    //         ->where('commodity_id', $bulkCommodity->id)
    //         ->where('change_method', InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD)
    //         ->orderBy('id', 'desc')
    //         ->get();

    //     $this->assertEquals(2, $logs->count());
    //     foreach ($logs as $key => $log) {
    //         $this->assertEquals(InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD, $log->change_method);
    //         $this->assertEquals($bulkCommodity->user_id, $log->user_id);
    //         if (0 == $key) {
    //             $this->assertEquals(1, $log->deduce_quantity);
    //             $this->assertEquals(1, $log->before_quantity);
    //             $this->assertEquals(0, $log->after_quantity);
    //             $this->assertEquals($containerRack->id, $log->container_id);
    //             // @cjm note 上一阶段大宗日志是通过 储位 id 关联的，目前调整以后变成储位编号了，需要讨论怎么统一以及历史数据处理，暂时按储位编号断言
    //         } else {
    //             $this->assertEquals(1, $log->deduce_quantity);
    //             $this->assertEquals(2, $log->before_quantity);
    //             $this->assertEquals(1, $log->after_quantity);
    //             $this->assertEquals($container->id, $log->container_id);
    //         }
    //     }

    //     // 断言库存
    //     $bulkCommodity->refresh();
    //     $this->assertEquals(0, $bulkCommodity->availableCount(1));

    //     // 断言弃置记录
    //     $discardRecords = BulkCommodityDiscardRecord::query()
    //         ->where([
    //             'warehouse_id' => $discard->warehouse_id,
    //             'user_id' => $discard->user_id,
    //             'barCode' => $discard->commodity->barCode,
    //         ])
    //         ->latest()
    //         ->get();
    //     $this->assertEquals(2, $discardRecords->count());

    //     // 断言储位 take_batch_id 和 take_batch_time 清除
    //     $container->refresh();
    //     $this->assertNull($container->take_batch_id);
    //     $this->assertNull($container->take_batch_time);

    //     $containerRack->refresh();
    //     $this->assertNull($containerRack->take_batch_id);
    //     $this->assertNull($containerRack->take_batch_time);
    // }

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

    // /**
    //  * 大宗弃置完成参数不正确
    //  */
    // public function testDiscardFinishFail()
    // {
    //     $this->adminSignIn()->putJson(
    //         route('admin.bulk-commodity-discard.finish', ['id' => 999])
    //     )->assertStatus(400)
    //         ->assertSee('未找到弃置订单');
    // }

    // /**
    //  * 大宗弃置批量作废成功
    //  */
    // public function testDiscardBatchCancelSuccess()
    // {
    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //     ]);
    //     factory(BulkCommodityDiscard::class, 10)->create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'user_id' => $bulkCommodity->user->id,
    //         'warehouse_id' => 1,
    //         'count' => 1,
    //     ]);
    //     $discards = BulkCommodityDiscard::all()->pluck('id');
    //     Queue::fake();
    //     $this->adminSignIn()->deleteJson(
    //         route('admin.bulk-commodity-discard.batch-cancel'),
    //         [
    //             'ids' => $discards,
    //         ]
    //     )->assertStatus(200)
    //         ->assertJsonFragment(['totalTargetNum' => 10]);
    //     Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
    //     $taskCount = BackendTask::where('type', BTaskAdminBulkCommodityDiscardCancel::TYPE)->count();
    //     $this->assertEquals(1, $taskCount);
    // }

    // /**
    //  * 大宗弃置批量作废 所有页执行
    //  */
    // public function testDiscardBatchCancelWithFilterSuccess()
    // {
    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //     ]);
    //     factory(BulkCommodityDiscard::class, 10)->create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'user_id' => $bulkCommodity->user->id,
    //         'warehouse_id' => 1,
    //         'count' => 1,
    //         'state' => BulkCommodityDiscard::STATE_CONFIRM
    //     ]);
    //     Queue::fake();
    //     $this->adminSignIn()->deleteJson(
    //         route('admin.bulk-commodity-discard.batch-cancel'),
    //         [
    //             'warehouseId' => 1,
    //             'state' => BulkCommodityDiscard::STATE_CONFIRM,
    //             'userId' => $bulkCommodity->user->id,
    //         ]
    //     )->assertStatus(200)
    //         ->assertJsonFragment(['totalTargetNum' => 10]);
    //     Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
    // }

    // /**
    //  * 大宗弃置批量作废 所有页执行失败，数量过大
    //  */
    // public function testDiscardBatchCancelWithTotalExceedFail()
    // {
    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //     ]);
    //     $generated = BTaskAdminBulkCommodityDiscardCancel::$maxTargetsNum + 1;
    //     factory(BulkCommodityDiscard::class, $generated)->create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'user_id' => $bulkCommodity->user->id,
    //         'warehouse_id' => 1,
    //         'count' => 1,
    //         'state' => BulkCommodityDiscard::STATE_CONFIRM
    //     ]);
    //     $this->adminSignIn()->deleteJson(
    //         route('admin.bulk-commodity-discard.batch-cancel'),
    //         [
    //             'warehouseId' => 1,
    //             'state' => BulkCommodityDiscard::STATE_CONFIRM
    //         ]
    //     )->assertStatus(400)
    //         ->assertSee('数目过大');
    // }

    // /**
    //  * 大宗弃置批量完成
    //  */
    // public function testDiscardBatchFinishSuccess()
    // {
    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //     ]);
    //     factory(BulkCommodityDiscard::class, 10)->create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'user_id' => $bulkCommodity->user->id,
    //         'warehouse_id' => 1,
    //         'count' => 1,
    //     ]);
    //     $discards = BulkCommodityDiscard::all()->pluck('id');
    //     Queue::fake();
    //     $this->adminSignIn()->putJson(
    //         route('admin.bulk-commodity-discard.batch-finish'),
    //         [
    //             'ids' => $discards,
    //         ]
    //     )->assertStatus(200)
    //         ->assertJsonFragment(['totalTargetNum' => 10]);

    //     Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
    //     $taskCount = BackendTask::where('type', BTaskAdminBulkCommodityDiscardFinish::TYPE)->count();
    //     $this->assertEquals(1, $taskCount);
    // }

    // /**
    //  * 大宗弃置批量完成参数不正确
    //  */
    // public function testDiscardBatchFinishFail()
    // {
    //     $this->adminSignIn()->putJson(
    //         route('admin.bulk-commodity-discard.batch-finish'),
    //         [
    //             'ids' => '1,2,3',
    //         ]
    //     )->assertStatus(400)
    //         ->assertSee('参数格式不正确');
    // }

    // /**
    //  * 大宗弃置批量完成参数不正确
    //  */
    // public function testDiscardBatchFinishWithWrongStateFail()
    // {
    //     $this->adminSignIn()->putJson(
    //         route('admin.bulk-commodity-discard.batch-finish'),
    //         [
    //             'warehouseId' => 1,
    //             'state' => BulkCommodityDiscard::STATE_FINISHED
    //         ]
    //     )->assertStatus(400)
    //         ->assertSee('只有确认状态的弃置订单才能执行批量操作');
    // }

    // /**
    //  * 大宗弃置搜索订单
    //  */
    // public function testDiscardSearchDeletedOnlySuccess()
    // {
    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //     ]);
    //     $discard = factory(BulkCommodityDiscard::class)->create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'user_id' => $bulkCommodity->user->id,
    //         'warehouse_id' => 1,
    //         'count' => 1,
    //         'state' => BulkCommodityDiscard::STATE_CONFIRM
    //     ]);
    //     $discard2 = factory(BulkCommodityDiscard::class)->create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'user_id' => $bulkCommodity->user->id,
    //         'warehouse_id' => 1,
    //         'count' => 1,
    //         'state' => BulkCommodityDiscard::STATE_CONFIRM
    //     ]);
    //     $discard->delete();
    //     // 已作废
    //     $this->adminSignIn()->getJson(
    //         route('admin.bulk-commodity-discard.index', ['state' => BulkCommodityDiscard::STATE_DELETED])
    //     )->assertStatus(200)
    //         ->assertJsonFragment(['id' => $discard->id, 'show_state' => 'deleted']);
    //     // 已确认
    //     $this->adminSignIn()->getJson(
    //         route('admin.bulk-commodity-discard.index', ['state' => BulkCommodityDiscard::STATE_CONFIRM])
    //     )->assertStatus(200)
    //         ->assertJsonFragment(['id' => $discard2->id, 'show_state' => 'confirmed']);
    // }

    // /**
    //  * 大宗弃置单作废成功
    //  */
    // public function testDiscardCancelSuccess()
    // {
    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $this->user->id,
    //     ]);

    //     // 构造一个密集区储位、一个流通区储位，用于判断是否优先从密集区下架
    //     $container = $this->factoryWarehouseStorage($bulkCommodity, $bulkCommodity->user_id, 1, Warehouse::AREA_STACK);
    //     $containerRack = $this->factoryWarehouseStorage($bulkCommodity, $bulkCommodity->user_id, 1, Warehouse::AREA_RACK);

    //     $commodityWarehouse = $bulkCommodity->commodityWarehouse(1);
    //     $commodityWarehouse->total_mounted_count = 2;
    //     $commodityWarehouse->save();

    //     // 断言储位 take_batch_id 和 take_batch_time 是否更新
    //     $container->refresh();
    //     $this->assertNotNull($container->take_batch_id);
    //     $this->assertNotNull($container->take_batch_time);

    //     $discard = factory(BulkCommodityDiscard::class)->create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'user_id' => $bulkCommodity->user->id,
    //         'warehouse_id' => 1,
    //         'count' => 2,
    //         'state' => BulkCommodityDiscard::STATE_DRAFT
    //     ]);
    //     $discard->confirm();

    //     // 作废前下架方案数量
    //     $this->assertEquals(2, $discard->backlogs->count());

    //     $this->adminSignIn()->delete(
    //         route('admin.bulk-commodity-discard.cancel', ['id' => $discard->id])
    //     )->assertStatus(200);

    //     // 断言弃置订单状态
    //     $discard->refresh();
    //     $this->assertEquals(BulkCommodityDiscard::STATE_DELETED, $discard->state);
    //     $this->assertNotNull($discard->deleted_at);

    //     // 断言下架方案是否删除
    //     $this->assertEquals(0, $discard->backlogs->count());
    // }
}
