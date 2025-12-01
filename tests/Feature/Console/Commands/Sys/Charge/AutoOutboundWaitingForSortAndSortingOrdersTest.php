<?php

namespace Tests\Feature\Console\Commands\Sys\Charge;

use App\Commodity;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderAddress;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Console\Command;
use Tests\FeatureTestCase;

class AutoOutboundWaitingForSortAndSortingOrdersTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }


    public function testHandle()
    {
        $this->user = User::query()->find(80000);
        $orders = [];
        for ($i = 0; $i < 4; $i++) {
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
                'stock_sufficiency' => true,
            ]);
            $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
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

            $this->commodityWarehouseCreateOrUpdate([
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

            if ($i % 2 == 0) {
                $order->changeState(OutboundOrder::STATE_SORTING);
            }

            switch ($i) {
                case 0:
                    $order->orderId = 'O8000025112600017';
                    $order->save();
                    break;
                case 1:
                    $order->orderId = 'O8000025112600018';
                    $order->save();
                    break;
                case 2:
                    $order->orderId = 'O8000025112600019';
                    $order->save();
                    break;
                case 3:
                    $order->orderId = 'O8000025112600020';
                    $order->stock_sufficiency = false;
                    $order->save();
                    break;
            }
            $orders[] = $order;
        }

        $file = base_path('tests/Feature/Console/Commands/Sys/Charge/auto_outbound_waiting_for_sort_and_sorting_orders.xlsx');
        $this->artisan('auto-outbound-for-waiting-for-sort-and-sorting-orders --file=' . $file)
            ->assertExitCode(Command::SUCCESS);

        foreach ($orders as $order) {
            $order->refresh();
            if ('O8000025112600020' != $order->orderId) {
                $this->assertEquals($order->refresh()->state, OutboundOrder::STATE_UNCHARGED);
            } else {
                $this->assertEquals($order->refresh()->state, OutboundOrder::STATE_WAITING_FOR_SORT);
            }
        }
    }
}
