<?php

namespace Tests\Feature\Admin;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageBoxMap;
use App\BulkStorageHistory;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\User;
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
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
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
        $bulkWarehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'is_transport' => true
        ]);
        $bulkWarehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $bulkWarehouseEntry->id,
            'order_id' => $bulkOutboundOrder->id
        ]);
        $bulkSotrageBoxMap = factory(BulkStorageBoxMap::class)->create([
            'bulk_warehouse_entry_box_id' => $bulkWarehouseEntryBox->id,
            'bulk_storage_box_id' => $bulkStorageBox->id
        ]);
        $bulkStorageBoxItem = factory(BulkStorageBoxItem::class)->create([
            'box_id' => $bulkStorageBox->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'mounted_count' => 1,
        ]);
        return compact(
            'bulkCommodity',
            'bulkWarehouseStorage',
            'bulkStorageBox',
            'bulkOutboundOrder',
            'bulkOutboundOrderDelivery',
            'bulkOutboundOrderDeliveryBox',
            'bulkWarehouseEntry',
            'bulkWarehouseEntryBox',
            'bulkSotrageBoxMap',
            'bulkStorageBoxItem'
        );
    }

    /**
     * 构建数据
     * @param $type string 储位类型
     */
    public function factoryData($type): array
    {
        /** @var BulkCommodity $bulkCommodity */
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        // 构建储位/box/item
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => $type,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        //构建 储位历史
        factory(BulkStorageHistory::class)->create([
            'container_id' => $container->id,
            'type' => $type,
            'next_paid_at' => Carbon::now(),
            'user_id' => $this->user->id,
            'released_at' => null
        ]);
        $box = factory(BulkStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'mounted_count' => 1,
        ]);
        // 这里应该增加 BulkCommodityWarehouse 对应的数量
        $bulkCommodity->addWarehouseMountedCount(1, 1);
        return array($bulkCommodity, $box);
    }

    /**
     * 库存被锁住，应当无法清空储位
     */
    public function testDeleteStorageWhileLockStorage()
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
     * 退仓入库删除储位成功
     * @group ReturnPlanEntryStorage
     */
    public function testDeleteStorageSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerBox = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $containerTruck = factory(BulkWarehouseStorage::class)->create([
            'type' => 'truck',
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $box1 = factory(BulkStorageBox::class)->create([
            'container_id' => $containerBox->id,
        ]);
        $box2 = factory(BulkStorageBox::class)->create([
            'container_id' => $containerTruck->id,
        ]);
        factory(BulkStorageHistory::class)->create([
            'type' => 'box',
            'container_id' => $containerBox->id,
            'user_id' => $this->user->id,
            'released_at' => null
        ]);
        factory(BulkStorageHistory::class)->create([
            'type' => 'truck',
            'container_id' => $containerTruck->id,
            'user_id' => $this->user->id,
            'released_at' => null
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'mounted_count' => 1,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'box_id' => $box2->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'mounted_count' => 1,
        ]);
        $this->adminSignIn()->get(
            route('admin.return-plan-entry-tracking.delete', [
                'ids' => $box1->id,
            ])
        )->assertStatus(200);

        // box1 是否刪除
        $box1->refresh();
        $this->assertNotNull($box1->deleted_at);

        // box1 下面的 items 是否删除
        $this->assertEquals(0, $box1->items()->count());

        // box2 是否未刪除
        $box2->refresh();
        $this->assertNull($box2->deleted_at);

        // box2 下面的 items 是否未删除
        $this->assertEquals(1, $box2->items()->count());

        // 断言最新的生成的出入库日志 before_id 为null
        $log = BulkWarehouseInventoryLog::where([
            'commodity_id' => $bulkCommodity->id,
            'change_method' => InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE,
        ])->latest('id')->first();
        // 断言 before_quantity 为 2，即删除该box前该商品的库存数量为2
        $this->assertEquals($log->before_quantity, 2);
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
        $container = $array['bulkWarehouseStorage'];
        $this->adminSignIn()->get(
            route('admin.return-plan-entry.tracking', ['container_id' => $container->container_id])
        )->assertStatus(200)
        ->assertSee($entryBox->order_id);

        // 用字母编号查询
        $this->adminSignIn()->get(
            route('admin.return-plan-entry.tracking', ['container_id' => $container->letter_container_id])
        )->assertStatus(200)
        ->assertSee($entryBox->order_id);
    }

    /**
     * 退仓入库删除储位失败，扣费锁定
     * @group ReturnPlanEntryStorage
     */
    public function testDeleteStorageBanBySimpleRoughLock()
    {
        // 扣费时的大锁
        $this->artisan("sys:charge:lock-for-schedules-making --lockSeconds=100 --lockType='Bulk'")->assertSuccessful();
        $box = factory(BulkStorageBox::class)->create();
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
    }

    /**
     * @group remove-like
     */
    public function testIndexSuccess()
    {
        list($bulkCommodity, $box) = $this->factoryData('box');
        $container = BulkWarehouseStorage::query()->find($box->container_id);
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
    }
}
