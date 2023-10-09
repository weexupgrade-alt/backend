<?php

namespace Tests\Commands\Ones\Warehouse3;

use App\Commodity;
use App\CommodityWarehouse;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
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
        $commodityRack = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodityRack->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $commodityStack = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodityStack->id,
            'storage_area' => Warehouse::AREA_STACK,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => '',
            'stock_sufficiency' => true,
        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodityRack['id'],
            'count' => 2,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodityStack['id'],
            'count' => 2,
        ]);


        $this->storage($commodityRack, $order, Warehouse::AREA_RACK);
        $this->storage($commodityStack, $order, Warehouse::AREA_STACK);

        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);

        $this->artisan('ones:warehouse3:init-order-backlog')->assertSuccessful();
        // 因为当前订单为等待分拣，那么只有 commodityRack 的商品，才有 backlog
        $this->assertEquals(1, WarehousesStorageCommoditiesBacklog::where([
            'commodity_id' => $commodityRack->id,
            'source_id' => $order->id,
        ])->count());
        $this->assertEquals(0, WarehousesStorageCommoditiesBacklog::where([
            'commodity_id' => $commodityStack->id,
            'source_id' => $order->id,
        ])->count());

        // 变更订单状态为分拣中，再次运行，断言密集区发货的，也有了 backlog
        $order->changeState(OutboundOrder::STATE_SORTING);
        $this->artisan('ones:warehouse3:init-order-backlog')->assertSuccessful();
        $this->assertEquals(1, WarehousesStorageCommoditiesBacklog::where([
            'commodity_id' => $commodityRack->id,
            'source_id' => $order->id,
        ])->count());
        $this->assertEquals(1, WarehousesStorageCommoditiesBacklog::where([
            'commodity_id' => $commodityStack->id,
            'source_id' => $order->id,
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
    public function storage($commodity, $order, $area): void
    {
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'release_at' => null,
            'storage_area' => $area,
        ]);

        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $order->warehouse->id,
            'released_at' => null,
            'storage_area' => $area,
        ]);

        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'sorting_count' => 0
        ]);
    }
}
