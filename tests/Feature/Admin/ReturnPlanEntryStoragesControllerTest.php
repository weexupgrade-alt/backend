<?php

namespace Tests\Feature\Admin;

use App\Commodity;
use App\BulkCommodityWarehouse;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\InboundOrderWarehouseStorageBoxMap;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseInventoryLog;
use App\InventoryLog;
use App\Models\WarehouseStorageCommodityBacklog;
use App\WarehouseStorageBox;
use App\WarehouseStorageHistory;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class ReturnPlanEntryStoragesControllerTest extends FeatureTestCase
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

    public function factoryBaseData()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulkCommodity->id,
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
        ]);

        $bulkStorageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        /**
         *                此处构建循环引用问题
         *   BulkOutboundOrder       ->     BulkOutboundOrderDelivery
         *          |                                    |
         * BulkOutboundOrderDelivery <- BulkOutboundOrderDeliveryBox
         */
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'warehouse_id' => 1,
            'type' => 'fba',
            'user_id' => $this->user->id,
            'price_table' => json_encode(['sum' => 0, 'items' => []])
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $bulkOutboundOrderDeliveryBox = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $bulkOutboundOrderDelivery->id
        ]);
        /**                 循环引用问题 end                       */
        $bulkWarehouseEntry = factory(WarehouseEntry::class)->create([
            'is_transport' => true
        ]);
        $bulkWarehouseEntryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $bulkWarehouseEntry->id,
            'order_id' => $bulkOutboundOrder->id
        ]);
        $bulkSotrageBoxMap = factory(InboundOrderWarehouseStorageBoxMap::class)->create([
            'bulk_warehouse_entry_box_id' => $bulkWarehouseEntryBox->id,
            'bulk_storage_box_id' => $bulkStorageBox->id
        ]);
        $item = factory(WarehouseStorageBoxCommodity::class)->create([
            'box_id' => $bulkStorageBox->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'mounted_count' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
        ]);
        $container->take_batch_id = $item->id;
        $container->take_batch_time = $item->put_on_at;
        $container->save();

        return compact(
            'bulkCommodity',
            'container',
            'bulkStorageBox',
            'bulkOutboundOrder',
            'bulkOutboundOrderDelivery',
            'bulkOutboundOrderDeliveryBox',
            'bulkWarehouseEntry',
            'bulkWarehouseEntryBox',
            'bulkSotrageBoxMap',
            'item'
        );
    }

    /**
     * 构建数据
     * @param $type string 储位类型
     * @param $isTransport bool
     */
    public function factoryData($type, $isTransport = false, $storageArea = 'rack', $bulkCommodity = null): array
    {
        /** @var Commodity $bulkCommodity */
        if (!$bulkCommodity) {
            $bulkCommodity = factory(Commodity::class)->create([
                'user_id' => $this->user->id,
            ]);
        }

        // 构建储位/box/item
        $container = factory(WarehouseStorage::class)->create([
            'type' => $type,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'is_transport' => $isTransport,
            'storage_area' => $storageArea,
            'commodity_id' => $bulkCommodity->id,
            'maxcount' => 1000,
        ]);
        //构建 储位历史
        factory(WarehouseStorageHistory::class)->create([
            'container_id' => $container->id,
            'type' => $type,
            'next_paid_at' => Carbon::now(),
            'user_id' => $this->user->id,
            'released_at' => null
        ]);

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container,
        ]);
        $item = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $box,
            'mounted_count' => 1,
            'count' => 1,
            'storage_area' => $storageArea,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'put_on_at' => now(),
            'released_at' => null,
        ]);
        $container->take_batch_id = $item->id;
        $container->take_batch_time = $item->put_on_at;
        $container->save();


        // 这里应该增加 BulkCommodityWarehouse 对应的数量
        $bulkCommodity->addWarehouseMountedCount(1, 1);
        return array($bulkCommodity, $box);
    }

    /**
     * 库存被锁住，应当无法清空储位
     */
    public function testDeleteStorageWhileLockBySortingCount()
    {
        list($bulkCommodity, $box) = $this->factoryData('box');

        // 锁住库存
        $storage = BulkCommodityWarehouse::where([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
        ])->first();
        $storage->sorting_count = 1;
        $storage->save();

        $response = $this->adminSignIn()->get(
            route('admin.return-plan-entry-tracking.delete', [
                'ids' => $box->id,
            ])
        );
        $response->assertStatus(422)->assertSee('mounted count greater than warehouse total mounted count.');
    }

    /**
     * 非转运储位删除，如果有库存被锁定，应当无法删除
     */
    public function testDeleteNonTransportStorageWhileLockByBacklog()
    {
        list($bulkCommodity, $box) = $this->factoryData('box', false);
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'source_id' => 123,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER,
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'count' => 1,
            'container_id' => $box->container_id,
            'batch_id' => $box->items->first()->id,
            'warehouses_storages_id' => $box->container_id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $response = $this->adminSignIn()->get(
            route('admin.return-plan-entry-tracking.delete', [
                'ids' => $box->id,
            ])
        );
        $response->assertStatus(422);
        $this->assertEquals("箱子：{$box->tracking_no} 有 1 个库存被锁定，不能删除", $response->json('message'));
    }

    /**
     * 退仓入库删除储位成功
     * @group ReturnPlanEntryStorage
     */
    public function testDeleteStorageSuccess()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerBox = factory(WarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $containerTruck = factory(WarehouseStorage::class)->create([
            'type' => 'truck',
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $box1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerBox->id,
        ]);
        $box2 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerTruck->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'type' => 'box',
            'container_id' => $containerBox->id,
            'user_id' => $this->user->id,
            'released_at' => null
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'type' => 'truck',
            'container_id' => $containerTruck->id,
            'user_id' => $this->user->id,
            'released_at' => null
        ]);
        $item1 = factory(WarehouseStorageBoxCommodity::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'mounted_count' => 1,
            'container_id' => $containerBox->container_id,
            'warehouse_id' => $containerBox->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => now(),
        ]);
        $containerBox->take_batch_id = $item1->id;
        $containerBox->take_batch_time = $item1->put_on_at;
        $containerBox->save();

        $item2 = factory(WarehouseStorageBoxCommodity::class)->create([
            'box_id' => $box2->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'mounted_count' => 1,
            'container_id' => $containerTruck->container_id,
            'warehouse_id' => $containerTruck->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => now(),
        ]);
        $response = $this->adminSignIn()->get(
            route('admin.return-plan-entry-tracking.delete', [
                'ids' => $box1->id,
            ])
        );
        $response->assertStatus(200);

        // box1 是否刪除
        $box1->refresh();
        $this->assertNotNull($box1->deleted_at);

        // box1 下面的 items 是否删除
        // $this->assertEquals(0, $box1->items()->count());

        // box2 是否未刪除
        $box2->refresh();
        $this->assertNull($box2->deleted_at);

        // box2 下面的 items 是否未删除
        $this->assertEquals(1, $box2->items()->count());

        // 断言最新的生成的出入库日志 before_id 为null
        $log = WarehouseInventoryLog::where([
            'commodity_id' => $bulkCommodity->id,
            'change_method' => InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE,
        ])->latest('id')->first();
        // 断言 before_quantity 为 2，即删除该box前该商品的库存数量为2
        $this->assertEquals($log->before_quantity, 2);

        // 看出入库日志
        $this->assertTrue(WarehouseInventoryLog::where([
            'event' => InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
            'commodity_id' => $bulkCommodity->id,
            'change_method' => InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE,
            'before_quantity' => 2,
            'deduce_quantity' => 1,
            'after_quantity' => 1,
        ])->exists());

        // 有更新了最老批次
        $this->assertNotNull($containerBox->take_batch_time);
        $this->assertNotNull($containerBox->take_batch_id);
    }

    /**
     * 退仓入库删除储位失败，被占用
     * @group ReturnPlanEntryStorage
     */
    public function testDeleteStorageOccupiedFail()
    {
        $array = $this->factoryBaseData();
        $box = $array['bulkStorageBox'];
        $this->adminSignIn()->get(
            route('admin.return-plan-entry-tracking.delete', [
                'ids' => $box->id,
            ])
        )->assertStatus(422)->assertSee('The storage box is occupied by an order');
    }

    /**
     * 查看退仓入库储位成功
     * @group ReturnPlanEntryStorage
     */
    public function testReturnPlanEntryWarehouseStorageSuccess()
    {
        $array = $this->factoryBaseData();
        $entryBox = $array['bulkWarehouseEntryBox'];
        $container = $array['container'];
        $this->adminSignIn()->get(
            route('admin.return-plan-entry.tracking', ['container_id' => $container->container_id])
        )->assertStatus(200)
            ->assertSee($entryBox->order_id);

        // 用字母编号查询
        $this->adminSignIn()->get(
            route('admin.return-plan-entry.tracking', ['container_id' => $container->letter_container_id])
        )->assertStatus(200)
            ->assertSee($entryBox->order_id);

        // 用储位区域查询，同时增加查询条件：storage_area 为该储位的区域，应当能查到
        $this->adminSignIn()->get(
            route('admin.return-plan-entry.tracking', ['container_id' => $container->container_id, 'storage_area' => $container->storage_area])
        )->assertStatus(200)
            ->assertSee($entryBox->order_id);

        // 用储位区域查询，同时增加查询条件：storage_area 为非该储位区域，应该查不到
        $otherArea = $container->storage_area == Warehouse::AREA_RACK ? Warehouse::AREA_STACK : Warehouse::AREA_RACK;
        $this->adminSignIn()->get(
            route('admin.return-plan-entry.tracking', ['container_id' => $container->container_id, 'storage_area' => $otherArea])
        )->assertStatus(200)
            ->assertDontSee($entryBox->order_id);
    }

    /**
     * 退仓入库删除储位失败，扣费锁定
     * @group ReturnPlanEntryStorage
     */
    public function testDeleteStorageBanBySimpleRoughLock()
    {
        // 扣费时的大锁
        $this->artisan("sys:charge:lock-for-schedules-making --lockSeconds=100 --lockType='Bulk'")->assertSuccessful();
        $box = factory(WarehouseStorageBox::class)->create();
        $response = $this->adminSignIn()->get(
            route('admin.return-plan-entry-tracking.delete', [
                'ids' => $box->id,
            ])
        );
        $response->assertStatus(422);
        $this->assertStringContainsString('系统正在对该功能进行锁定中，请稍后再试。', $response->json('message'));
        // 解锁
        $this->artisan("manuals:charge:delete-lock-for-schedules-making --lockType='Bulk'")->assertSuccessful();
    }

    /**
     * 测试删除转运储位
     * 转运储位没有锁定库存，应当可以正常删除
     */
    public function testDeleteStorageWithTransport()
    {
        $this->withoutExceptionHandling();
        list($bulkCommodity, $box) = $this->factoryData('transport_box');

        $this->adminSignIn()->get(
            route('admin.return-plan-entry-tracking.delete', [
                'ids' => $box->id,
            ])
        )->assertSee(200);

        $commodityWarehouse = $bulkCommodity->commodityWarehouse(1);

        // 看出入库日志
        $this->assertTrue(WarehouseInventoryLog::where([
            'event' => InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
            'commodity_id' => $bulkCommodity->id,
            'change_method' => InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE,
            'before_quantity' => 1,
            'deduce_quantity' => 1,
            'after_quantity' => 0,
        ])->exists());

        $items = $box->items()->withTrashed()->get();
        $this->assertEquals(0, $items->sum('mounted_count'));
        $this->assertNotNull($box->refresh()->deleted_at);
        $this->assertEquals(0, $commodityWarehouse->refresh()->total_mounted_count);
        $this->assertEquals(0, $bulkCommodity->warehouseMountedCountRealTime(1));
    }

    /**
     * @group ReturnPlanEntryStorageIndex
     */
    public function testIndexSuccess()
    {
        list($bulkCommodity, $box) = $this->factoryData('box');
        $container = WarehouseStorage::query()->find($box->container_id);
        $response = $this->adminSignIn()->get(
            route('admin.return-plan-entry-storage', ['commit' => 'commit', 'tracking' => $box->tracking_no, 'container_id' => $container->container_id])
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data['total']);

        // 用字母储位编号查询
        $response = $this->adminSignIn()->get(
            route('admin.return-plan-entry-storage', ['commit' => 'commit', 'tracking' => $box->tracking_no, 'container_id' => $container->letter_container_id])
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data['total']);
        $response->assertSee($container->id);
    }

    /**
     * 按照储位维度查询储位失败
     * @group ReturnPlanEntryStorageIndex
     */
    public function testIndexGroupByContainerWithoutCommodityIdFail()
    {
        $response = $this->adminSignIn()->get(
            route('admin.return-plan-entry-storage', ['groupByContainer' => 1])
        );
        $response->assertStatus(400);
    }

    /**
     * 按照储位维度查询储位成功
     * @group ReturnPlanEntryStorageIndex
     */
    public function testIndexGroupByContainerSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id
        ]);

        $this->factoryData('box', false, Warehouse::AREA_RACK, $commodity);
        $this->factoryData('box', false, Warehouse::AREA_STACK, $commodity);

        $response = $this->adminSignIn()->get(
            route('admin.return-plan-entry-storage', [
                'groupByContainer' => 1,
                'waehouseId' => 1,
                'commodityId' => $commodity->id,
            ])
        );
        $response->assertStatus(200);
        $response->assertSee('container_stack');
        $response->assertSee('container_rack');
    }
}
