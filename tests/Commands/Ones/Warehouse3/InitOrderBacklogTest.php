<?php

namespace Tests\Commands\Ones\Warehouse3;

use App\Commodity;
use App\CommodityWarehouse;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $order->warehouse->id,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'sorting_count' => 0
        ]);

        $this->artisan('ones:warehouse3:init-order-backlog')->assertSuccessful();
        // 断言有一条 backlog 记录
        $this->assertEquals(1, WarehousesStorageCommoditiesBacklog::query()->count());
        $backlog = WarehousesStorageCommoditiesBacklog::first();
        $this->assertEquals($backlog->source_id, $order->id);
        $this->assertEquals($backlog->commodity_id, $commodity->id);
        $this->assertEquals($backlog->source, WarehousesStorageCommoditiesBacklog::SOURCE_ORDER);
        $this->assertEquals($backlog->count, 2);

        // 再次运行，断言会跳过，还是只有一条 backlog 记录
        $this->artisan('ones:warehouse3:init-order-backlog')->assertSuccessful();
        $this->assertEquals(1, WarehousesStorageCommoditiesBacklog::query()->count());
    }
}
