<?php

namespace Tests\Unit\Jobs\Inventory;

use App\BulkOutboundOrder;
use App\Commodity;
use App\CommodityWarehouse;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\Jobs\Inventory\OrderBacklogLockJob;
use App\Jobs\Inventory\OrderLockJob;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class AvaiInventoryIncreaseJobTest extends FeatureTestCase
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
     * 当大宗商品不存在（当事务回滚时可能发生），应当不会触发异常
     */
    public function testHandleWhenBulkCommodityNotExist()
    {
        $job = new AvaiInventoryIncreaseJob(1, 1, BulkOutboundOrder::class);
        $job->handle();
        $this->expectOutputString('');
    }

    /**
     * 当小包商品不存在（当事务回滚时可能发生），应当不会触发异常
     */
    public function testHandleWhenCommodityNotExist()
    {
        $job = new AvaiInventoryIncreaseJob(1, 1, OutboundOrder::class);
        $job->handle();
        $this->expectOutputString('');
    }


    /**
     * 正常情况下应当分发任务到OrderLockJob 和 OrderBacklogLockJob
     */
    public function testHandleDispatch()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'sorting_count' => 0
        ]);

        // 这个订单为缺货，应当分发到 OrderLockJob
        $orderUnsufficiency = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => '',
            'stock_sufficiency' => false,
        ]);
        $orderUnsufficiency->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $orderUnsufficiency['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);

        \Queue::fake();
        $job = new AvaiInventoryIncreaseJob(1, $commodity->id, OutboundOrder::class);
        $job->handle();
        $this->expectOutputString('');
        \Queue::assertPushedOn(BusinessEventsInventory::getQueue($commodity->user_id), OrderLockJob::class);
        \Queue::assertPushed(OrderLockJob::class, function ($job) use ($orderUnsufficiency) {
            return $job->orderIds == [$orderUnsufficiency->id];
        });

        // 这个订单为有货，但没有锁定库存，应当分发到 OrderBacklogLockJob
        $orderUnLockItem = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => '',
            'stock_sufficiency' => true,
        ]);
        $orderUnLockItem->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $orderUnLockItem['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);

        $job = new AvaiInventoryIncreaseJob(1, $commodity->id, OutboundOrder::class);
        $job->handle();
        $this->expectOutputString('');
        \Queue::assertPushedOn(BusinessEventsInventory::getQueue($commodity->user_id), OrderBacklogLockJob::class);
        \Queue::assertPushed(OrderBacklogLockJob::class, function ($job) use ($orderUnLockItem) {
            return $job->orderIds == [$orderUnLockItem->id];
        });
    }
}
