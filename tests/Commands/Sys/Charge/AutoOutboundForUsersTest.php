<?php

namespace Tests\Commands\Sys\Charge;

use App\Commodity;
use App\CommodityWarehouse;
use App\Console\Commands\Sys\Charge\AutoOutboundForUsers;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OutboundOrder;
use App\OrderAddress;
use App\WarehouseStorageBox;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Symfony\Component\Console\Output\ConsoleOutput;
use Tests\FeatureTestCase;

class AutoOutboundForUsersTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
        $this->mockMessageServer();
    }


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
            'label_image_url' => '',
            'item_count' => 1,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $order->warehouse->id,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();

        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'sorting_count' => 0
        ]);

        factory(WarehouseStorageCommodityBacklog::class)->create([
            'source_id' => $order->id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'count' => 1,
            'container_id' => $container->container_id,
            'batch_id' => 1,
            'warehouses_storages_id' => $container->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);

        $command = new AutoOutboundForUsers();
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $property->setValue($command, new ConsoleOutput());
        $this->setPrivateValue($command, 'userIds', [$this->user->id]);
        $command->handle();
        $this->assertEquals($order->refresh()->state, OutboundOrder::STATE_FINISHED);
    }
}
