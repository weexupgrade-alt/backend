<?php

namespace Tests\Unit\Jobs\Inventory;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Jobs\Inventory\OrderBacklogLockJob;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class OrderBacklogLockJobTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * 订单库存充足时，触发该 job 的测试，应当生成 backlog
     */
    public function testHandleWhileStockSuffiencyOrder()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'type' => null,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'box_id' => factory(WarehouseStorageBox::class)->create([
                'container_id' => $container->id,
            ])->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'sorting_count' => 0
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $container->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $orderSufficiency = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => '',
            'stock_sufficiency' => true,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_OUTBOUND_ORDER,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_CUSTOMER_LABEL,
            ])
        ]);
        $orderSufficiency->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $orderSufficiency['id'],
            'orderable_type' => $orderSufficiency->isBulkOrder() ? BulkOutboundOrder::class : OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);

        $job = new OrderBacklogLockJob([$orderSufficiency->id]);
        $job->handle();
        $this->expectOutputString('');

        // 断言生成了backlog
        $this->assertDatabaseHas('warehouse_storage_commodity_backlogs', [
            'source_id' => $orderSufficiency->id,
            'batch_id' => $batch->id,
            'count' => 1,
        ]);
    }
}
