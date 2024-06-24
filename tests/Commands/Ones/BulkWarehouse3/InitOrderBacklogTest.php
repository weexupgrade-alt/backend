<?php

namespace Tests\Commands\Ones\BulkWarehouse3;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityWarehouse;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PayPal\Api\Order;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class InitOrderBacklogTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * @test
     * @group test-commands-ones-warehouse3-init-order-backlog
     * @return void
     */
    public function testHandle()
    {
        $commodityRack = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodityRack->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $commodityStack = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodityStack->id,
            'storage_area' => Warehouse::AREA_STACK,
        ]);

        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'is_transport' => false,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order,
        ]);

        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $commodityRack->id,
            'count' => 1,
        ]);

        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $commodityStack->id,
            'count' => 1,
        ]);

        $this->storage($commodityRack, $order, Warehouse::AREA_RACK);
        $this->storage($commodityStack, $order, Warehouse::AREA_STACK);

        $order->changeState(BulkOutboundOrder::STATE_WAITING_FOR_SORT);

        $this->artisan('ones:warehouse3:init-order-backlog')->assertSuccessful();

        // 断言都生成了 backlog
        $this->assertEquals(1, WarehousesStorageCommoditiesBacklog::where([
            'commodity_id' => $commodityRack->id,
            'source_id' => $order->id,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER
        ])->count());
        $this->assertEquals(1, WarehousesStorageCommoditiesBacklog::where([
            'commodity_id' => $commodityStack->id,
            'source_id' => $order->id,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER
        ])->count());

        // 再次运行，断言会跳过，还是各自只有一条 backlog 记录
        $this->artisan('ones:warehouse3:init-order-backlog')->assertSuccessful();
        $this->assertEquals(1, WarehousesStorageCommoditiesBacklog::where([
            'commodity_id' => $commodityRack->id,
            'source_id' => $order->id,
        ])->count());
        $this->assertEquals(1, WarehousesStorageCommoditiesBacklog::where([
            'commodity_id' => $commodityStack->id,
            'source_id' => $order->id,
        ])->count());
    }

    /**
     * @param Commodity $commodity
     * @param Order $order
     * @return void
     * 初始化库存和批次 和 发货区域
     */
    public function storage($bulk, $order, $area): void
    {
        $container = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => $area,
            'commodity_id' => $bulk->id,
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
            'is_transport' => false,
        ]);

        $item = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulk->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => $container,
            ]),
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => $area,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'put_on_at' => now(),
            'released_at' => null,
        ]);
        $container->take_batch_id = $item->id;
        $container->take_batch_time = $item->put_on_at;
        $container->save();

        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $bulk,
            'warehouse_id' => $order->warehouse->id,
            'sorting_count' => 0
        ]);
    }
}
