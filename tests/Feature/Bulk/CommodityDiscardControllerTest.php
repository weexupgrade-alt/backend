<?php

namespace Tests\Feature\Bulk;

use App\BackendTask;
use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Jobs\BackendTaskProcessJob;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Services\BackendTask\BTaskBulkCommodityDiscardCancel;
use App\Services\BackendTask\BTaskBulkCommodityDiscardConfirm;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

// 废弃
class CommodityDiscardControllerTest extends FeatureTestCase
{
//     use SignIn;
//     use WithFaker;

//     private $user = null;

//     public function setUp(): void
//     {
//         parent::setUp();
//         $this->seed(TestingSeeder::class);
//         $this->mockUserPanel([]);
//         $this->user = User::find(80000);
//     }

//     /**
//      * 查询大宗商品弃置列表 - 成功
//      * @group bulk-discards
//      */
//     public function testGetBulkCommodityDiscardsSuccess()
//     {
//         $bulkCommodity = factory(BulkCommodity::class)->create(
//             ['user_id' => $this->user->id]
//         );
//         $discard = factory(BulkCommodityDiscard::class)->create([
//             'commodity_id' => $bulkCommodity->id,
//             'user_id' => $bulkCommodity->user_id,
//             'warehouse_id' => 1,
//             'count' => 1,
//             'state' => BulkCommodityDiscard::STATE_DRAFT
//         ]);
//         $searchList = [
//             'multiSkuOrBarCode' => $bulkCommodity->barCode,
//             'state' => BulkCommodityDiscard::STATE_DRAFT
//         ];
//         foreach ($searchList as $key => $val) {
//             $this->signIn($this->user)->get(
//                 route('bulk.commodity-discard.index', [$key => $val])
//             )->assertStatus(200)
//                 ->assertJsonFragment(['id' => $discard->id]);
//         }
//     }

//     /**
//      * 取消大宗商品弃置列表 - 成功
//      * @group bulk-discards
//      */
//     public function testDelteBulkCommodityDiscardsSuccess()
//     {
//         $bulkCommodity = factory(BulkCommodity::class)->create(
//             ['user_id' => $this->user->id]
//         );
//         $discard = factory(BulkCommodityDiscard::class)->create([
//             'commodity_id' => $bulkCommodity->id,
//             'user_id' => $bulkCommodity->user_id,
//             'warehouse_id' => 1,
//             'count' => 1,
//             'state' => BulkCommodityDiscard::STATE_DRAFT
//         ]);

//         $this->signIn($this->user)->delete(
//             route('bulk.commodity-discard.cancel', ['id' => $discard->id])
//         )->assertStatus(200);
//         $this->assertEquals(0, BulkCommodityDiscard::count());
//     }

//     /**
//      * 取消大宗商品弃置列表 - 成功
//      * @group bulk-discards
//      */
//     public function testDelteBulkCommodityDiscardsFail()
//     {
//         $bulkCommodity = factory(BulkCommodity::class)->create(
//             ['user_id' => $this->user->id]
//         );
//         $discard = factory(BulkCommodityDiscard::class)->create([
//             'commodity_id' => $bulkCommodity->id,
//             'user_id' => $bulkCommodity->user_id,
//             'warehouse_id' => 1,
//             'count' => 1,
//             'state' => BulkCommodityDiscard::STATE_CONFIRM
//         ]);

//         $this->signIn($this->user)->delete(
//             route('bulk.commodity-discard.cancel', ['id' => $discard->id])
//         )->assertStatus(400)
//             ->assertSeeText('当前状态不能作废');
//     }

//     /**
//      * 大宗商品弃置确认失败 - 库存被锁定
//      * @group bulk-discards
//      */
//     public function testConfirmBulkCommodityDiscardsFail()
//     {
//         $bulkCommodity = factory(BulkCommodity::class)->create(
//             ['user_id' => $this->user->id]
//         );

//         $this->factoryWarehouseStorage($bulkCommodity, $bulkCommodity->user_id, 1, Warehouse::AREA_RACK);

//         $commodityWarehouse = $bulkCommodity->commodityWarehouse(1);
//         $commodityWarehouse->total_mounted_count = 2;
//         $commodityWarehouse->save();

//         $discard = factory(BulkCommodityDiscard::class)->create([
//             'commodity_id' => $bulkCommodity->id,
//             'user_id' => $bulkCommodity->user_id,
//             'warehouse_id' => 1,
//             'count' => 1,
//             'state' => BulkCommodityDiscard::STATE_DRAFT
//         ]);

//         // 锁住库存
//         $storage = BulkCommodityWarehouse::where([
//             'commodity_id' => $bulkCommodity->id,
//             'warehouse_id' => 1,
//         ])->first();
//         $storage->sorting_count = 1;
//         $storage->save();
//         $this->signIn($this->user)->put(
//             route('bulk.commodity-discard.confirm', ['id' => $discard->id]),
//         )->assertStatus(422)
//             ->assertSeeText('\u5546\u54c1\u5e93\u5b58\u4e0d\u8db3(\u53ea\u80fd\u4ece\u975e\u8f6c\u8fd0\u50a8\u4f4d,\u4e14\u672a\u9501\u5b9a\u90e8\u5206\u5f03\u7f6e)');//商品库存不只能从非转运储且未锁定部分弃
//     }

//     /**
//      * 大宗商品弃置批量确认 - 成功
//      * @group bulk-discards
//      */
//     public function testBatchConfirmBulkCommodityDiscardsSuccess()
//     {
//         $bulkCommodity = factory(BulkCommodity::class)->create([
//             'user_id' => $this->user->id,
//         ]);
//         factory(BulkCommodityDiscard::class, 10)->create([
//             'commodity_id' => $bulkCommodity->id,
//             'user_id' => $bulkCommodity->user->id,
//             'warehouse_id' => 1,
//             'count' => 1,
//         ]);
//         $discards = BulkCommodityDiscard::all()->pluck('id');
//         Queue::fake();
//         $this->signIn($this->user)->putJson(
//             route('bulk.commodity-discard.batch-confirm'),
//             [
//                 'ids' => $discards,
//             ]
//         )->assertStatus(200)
//             ->assertJsonFragment(['totalTargetNum' => 10]);

//         Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
//         $taskCount = BackendTask::where('type', BTaskBulkCommodityDiscardConfirm::TYPE)->count();
//         $this->assertEquals(1, $taskCount);
//     }

//     /**
//      * 大宗弃置批量确认参数不正确
//      * @group bulk-discards
//      */
//     public function testDiscardBatchConfirmFail()
//     {
//         $this->signIn($this->user)->putJson(
//             route('bulk.commodity-discard.batch-confirm'),
//             [
//                 'ids' => '1,2,3',
//             ]
//         )->assertStatus(400)
//             ->assertSee('参数格式不正确');
//     }

//     /**
//      * 大宗弃置批量确认参数不正确
//      * @group bulk-discards
//      */
//     public function testDiscardBatchConfirmNullParamFail()
//     {
//         $this->signIn($this->user)->putJson(
//             route('bulk.commodity-discard.batch-confirm'),
//         )->assertStatus(400)
//             ->assertSee('指定的批量操作参数不正确');
//     }

//     /**
//      * 大宗商品弃置批量取消 - 成功
//      * @group bulk-discards
//      */
//     public function testBatchCancelBulkCommodityDiscardsSuccess()
//     {
//         $bulkCommodity = factory(BulkCommodity::class)->create([
//             'user_id' => $this->user->id,
//         ]);
//         factory(BulkCommodityDiscard::class, 10)->create([
//             'commodity_id' => $bulkCommodity->id,
//             'user_id' => $bulkCommodity->user->id,
//             'warehouse_id' => 1,
//             'count' => 1,
//         ]);
//         Queue::fake();
//         $this->signIn($this->user)->deleteJson(
//             route('bulk.commodity-discard.batch-cancel'),
//             [
//                 'state' => BulkCommodityDiscard::STATE_DRAFT,
//             ]
//         )->assertStatus(200)
//             ->assertJsonFragment(['totalTargetNum' => 10]);

//         Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
//         $taskCount = BackendTask::where('type', BTaskBulkCommodityDiscardCancel::TYPE)->count();
//         $this->assertEquals(1, $taskCount);
//     }

//     /**
//      * 大宗弃置批量作废 所有页执行失败，数量过大
//      * @group bulk-discards
//      */
//     public function testDiscardBatchCancelWithTotalExceedFail()
//     {
//         $bulkCommodity = factory(BulkCommodity::class)->create([
//             'user_id' => $this->user->id,
//         ]);
//         $generated = BTaskBulkCommodityDiscardCancel::$maxTargetsNum + 1;
//         factory(BulkCommodityDiscard::class, $generated)->create([
//             'commodity_id' => $bulkCommodity->id,
//             'user_id' => $bulkCommodity->user->id,
//             'warehouse_id' => 1,
//             'count' => 1,
//             'state' => BulkCommodityDiscard::STATE_DRAFT
//         ]);
//         $this->signIn($this->user)->deleteJson(
//             route('bulk.commodity-discard.batch-cancel'),
//             [
//                 'warehouseId' => 1,
//                 'state' => BulkCommodityDiscard::STATE_DRAFT
//             ]
//         )->assertStatus(400)
//             ->assertSee('数目过大');
//     }

//     /**
//      * 大宗弃置批量作废 所有页执行失败，非草稿状态
//      * @group bulk-discards
//      */
//     public function testDiscardBatchCancelWithNonDraftFail()
//     {
//         $this->signIn($this->user)->deleteJson(
//             route('bulk.commodity-discard.batch-cancel'),
//             [
//                 'warehouseId' => 1,
//                 'state' => BulkCommodityDiscard::STATE_CONFIRM
//             ]
//         )->assertStatus(400)
//             ->assertSee('只有草稿状态的弃置订单才能执行批量操作');
//     }

//     /**
//      * 模拟库存
//      * @param mixed $commodity
//      * @param mixed $userId
//      * @param mixed $warehouseId
//      * @param mixed $storageArea
//      * @return void
//      * @throws BindingResolutionException
//      * @throws InvalidCastException
//      */
//     public function factoryWarehouseStorage($commodity, $userId, $warehouseId, $storageArea)
//     {
//         // 构造仓储货物
//         $container = $box = null;
//         if ($storageArea == Warehouse::AREA_RACK) {
//             //流通区只有一个储位
//             $container = BulkWarehouseStorage::query()->where([
//                 'commodity_id' => $commodity->id,
//                 'storage_area' => $storageArea,
//                 'warehouse_id' => $warehouseId,
//             ])->first();
//             if ($container) {
//                 $box = BulkStorageBox::query()->where([
//                     'container_id' => $container->id
//                 ])->first();
//             }
//         }

//         if (!$container) {
//             $container = factory(BulkWarehouseStorage::class)->create([
//                 'type' => BulkWarehouseStorage::TYPE_BOX,
//                 'is_transport' => false,
//                 'commodity_id' => $commodity->id,
//                 'storage_area' => $storageArea,
//                 'warehouse_id' => $warehouseId,
//                 'container_id' => mt_rand(50000, 60000),
//             ]);

//             $box = factory(BulkStorageBox::class)->create([
//                 'container_id' => $container->id
//             ]);
//         }

//         $batch = factory(BulkStorageBoxItem::class)->create([
//             'count' => 1,
//             'mounted_count' => 1,
//             'user_id' => $userId,
//             'commodity_id' => $commodity->id,
//             'container_id' => $container->container_id,
//             'warehouse_id' => $warehouseId,
//             'released_at' => null,
//             'storage_area' => $storageArea,
//             'box_id' => $box->id
//         ]);
//         $container->take_batch_id = $batch->id;
//         $container->take_batch_time = $batch->put_on_at;
//         $container->save();

//         $bulkCommodityWarehouse = BulkCommodityWarehouse::query()->where([
//             'commodity_id' => $commodity->id,
//             'warehouse_id' => $warehouseId,
//         ])->exists();
//         if (!$bulkCommodityWarehouse) {
//             factory(BulkCommodityWarehouse::class)->create([
//                 'commodity_id' => $commodity->id,
//                 'warehouse_id' => $warehouseId,
//                 'sorting_count' => 0,
//                 'total_mounted_count' => 0,
//             ]);
//         }

//         $areaExists = WarehouseCommoditiesArea::query()->where([
//             'commodity_id' => $commodity->id,
//             'warehouse_id' => $warehouseId,
//             'storage_area' => $storageArea,
//         ])->exists();
//         if ($areaExists) {
//             factory(WarehouseCommoditiesArea::class)->create([
//                 'commodity_id' => $commodity->id,
//                 'warehouse_id' => $warehouseId,
//                 'storage_area' => $storageArea,
//             ]);
//         }
//     }

//     /**
//      * 大宗商品弃置 - 确认 - 成功
//      * @group commodity-discards
//      */
//     public function testConfirmSuccess()
//     {
//         $bulkCommodity = factory(BulkCommodity::class)->create([
//             'user_id' => $this->user->id,
//         ]);

//         // 构造一个密集区储位、一个流通区储位，用于判断是否优先从密集区下架
//         $this->factoryWarehouseStorage($bulkCommodity, $bulkCommodity->user_id, 1, Warehouse::AREA_STACK);
//         $this->factoryWarehouseStorage($bulkCommodity, $bulkCommodity->user_id, 1, Warehouse::AREA_RACK);

//         $commodityDiscard = factory(BulkCommodityDiscard::class)->create([
//             'commodity_id' => $bulkCommodity->id,
//             'user_id' => $bulkCommodity->user_id,
//             'count' => 1,
//             'warehouse_id' => 1,
//         ]);

//         $response = $this->signIn($this->user)->putJson(
//             route('bulk.commodity-discard.confirm', ['id' => $commodityDiscard->id])
//         );
//         $response->assertStatus(200);

//         // 是否生成了 backlog
//         $commodityDiscard->refresh();
//         $this->assertEquals(1, count($commodityDiscard->backlogs));

//         // 状态是否变成了已确认
//         $commodityDiscard->refresh();
//         $this->assertEquals(BulkCommodityDiscard::STATE_CONFIRM, $commodityDiscard->state);

//         // 断言下架方案是否密集区
//         $backLog = WarehousesStorageCommoditiesBacklog::query()
//             ->where('commodity_id', $bulkCommodity->id)
//             ->where('source', WarehousesStorageCommoditiesBacklog::SOURCE_BULK_COMMODITY_DISCARD)
//             ->where('source_id', $commodityDiscard->id)
//             ->latest()
//             ->first();
//         $this->assertEquals(Warehouse::AREA_STACK, $backLog->storage_area);
//     }
}
