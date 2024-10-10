<?php

namespace Tests\Unit\Jobs\Inventory;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Jobs\Inventory\OrderLockJob;
use App\OrderItem;
use App\OutboundOrder;
use App\StorageBox;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class OrderLockJobTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    public function testHandleWhileStockSuffiencyOrder()
    {
        list($commodity, $batch, $orderUnsufficiency) = $this->prepareOrderData();

        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity);
        $job->handle();
        $this->expectOutputString('');

        $this->assertEquals(true, $orderUnsufficiency->refresh()->stock_sufficiency);

        // 断言生成了 backlog
        $this->assertDatabaseHas('warehouses_storage_commodities_backlogs', [
            'source_id' => $orderUnsufficiency->id,
            'batch_id' => $batch->id,
            'count' => 1,
        ]);
    }

    public function testHandleWhileStockSuffiencyBulkOrder()
    {
        list($bulk, $batch, $orderUnsufficiency) = $this->prepareBulkOrderData();

        $job = new OrderLockJob([$orderUnsufficiency->id], $bulk, BulkOutboundOrder::class);
        $job->handle();
        $this->expectOutputString('');

        $this->assertEquals(true, $orderUnsufficiency->refresh()->stock_sufficiency);

        // 断言生成了 backlog
        $this->assertDatabaseHas('warehouses_storage_commodities_backlogs', [
            'source_id' => $orderUnsufficiency->id,
            'batch_id' => $batch->id,
            'count' => 1,
        ]);
    }

    public function testHandleWhileStockUnSuffiencyOrder()
    {
        list($commodity, $batch, $orderUnsufficiency) = $this->prepareOrderData();
        $batch->delete();

        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, OutboundOrder::class);
        $job->handle();

        $this->assertEquals(false, $orderUnsufficiency->refresh()->stock_sufficiency);

        // 没有生成 backlog
        $this->assertDatabaseMissing('warehouses_storage_commodities_backlogs', [
            'source_id' => $orderUnsufficiency->id,
        ]);
    }

    public function testHandleWhileStockUnSuffiencyBulkOrder()
    {
        list($bulk, $batch, $orderUnsufficiency) = $this->prepareBulkOrderData();
        $batch->delete();

        $job = new OrderLockJob([$orderUnsufficiency->id], $bulk, BulkOutboundOrder::class);
        $job->handle();

        $this->assertEquals(false, $orderUnsufficiency->refresh()->stock_sufficiency);

        // 没有生成 backlog
        $this->assertDatabaseMissing('warehouses_storage_commodities_backlogs', [
            'source_id' => $orderUnsufficiency->id,
        ]);
    }

    public function testHandleWhileTryLockItemsExceptionOrder()
    {
        list($commodity, $batch, $orderUnsufficiency) = $this->prepareOrderData();

        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, OutboundOrder::class);

        // 使 TryLockItems 异常
        Commodity::banByCommodityId($commodity->id);

        $job->handle();

        // 不会影响 stock_sufficiency
        $this->assertEquals(true, $orderUnsufficiency->refresh()->stock_sufficiency);

        // 但是不会生成 backlog
        $this->assertDatabaseMissing('warehouses_storage_commodities_backlogs', [
            'source_id' => $orderUnsufficiency->id,
        ]);
    }


    public function testHandleWhileTryLockItemsExceptionBulkOrder()
    {
        list($bulk, $batch, $orderUnsufficiency) = $this->prepareBulkOrderData();

        $job = new OrderLockJob([$orderUnsufficiency->id], $bulk, BulkOutboundOrder::class);

        // 使 TryLockItems 异常
        Commodity::banByCommodityId($bulk->id);

        $job->handle();

        // 不会影响 stock_sufficiency
        $this->assertEquals(true, $orderUnsufficiency->refresh()->stock_sufficiency);

        // 但是不会生成 backlog
        $this->assertDatabaseMissing('warehouses_storage_commodities_backlogs', [
            'source_id' => $orderUnsufficiency->id,
        ]);
    }

    /**
     * 测试异常情况下
     */
    public function testHandleWhileExceptionOrder()
    {
        list($commodity, $batch, $orderUnsufficiency) = $this->prepareOrderData();
        Commodity::banByCommodityId($commodity->id);

        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, OutboundOrder::class);
        $job->handle();
        $this->expectOutputString('');

        $log = storage_path('logs/item_lock.log');
        $this->assertFileExists($log);
        $logContent = file_get_contents($log);
        $this->assertStringContainsString("正在被操作库存，请稍后重试", $logContent);

        $this->assertEquals(true, $orderUnsufficiency->refresh()->stock_sufficiency);
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $orderUnsufficiency->state);
    }


    public function testHandleWhileExceptionBulkOrder()
    {
        list($bulk, $batch, $orderUnsufficiency) = $this->prepareBulkOrderData();
        Commodity::banByCommodityId($bulk->id);

        $job = new OrderLockJob([$orderUnsufficiency->id], $bulk, BulkOutboundOrder::class);
        $job->handle();
        $this->expectOutputString('');

        $log = storage_path('logs/item_lock.log');
        $this->assertFileExists($log);
        $logContent = file_get_contents($log);
        $this->assertStringContainsString("正在被操作库存，请稍后重试", $logContent);

        $this->assertEquals(true, $orderUnsufficiency->refresh()->stock_sufficiency);
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $orderUnsufficiency->state);
    }


    /**
     * 测试某个订单已经被锁定的情况
     */
    public function testHandleWhileAlreadyLockedOrder()
    {
        list($commodity, $batch, $orderUnsufficiency) = $this->prepareOrderData();
        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, OutboundOrder::class);
        // 此时假设该订单 已经被锁定了
        $orderUnsufficiency->stock_sufficiency = true;
        $orderUnsufficiency->save();
        $job->handle();
        // 断言没有异常
        $this->expectOutputString('');
    }

    public function testHandleWhileAlreadyLockedBulkOrder()
    {
        list($bulk, $batch, $orderUnsufficiency) = $this->prepareBulkOrderData();
        $job = new OrderLockJob([$orderUnsufficiency->id], $bulk, BulkOutboundOrder::class);
        // 此时假设该订单 已经被锁定了
        $orderUnsufficiency->stock_sufficiency = true;
        $orderUnsufficiency->save();
        $job->handle();
        // 断言没有异常
        $this->expectOutputString('');
    }


    /**
     * 测试：tryLockStockSufficiency 返回空数组的情况， 小包
     */
    public function testHandleWhileTryLockStockSufficiencyReturnEmptyArrayOrder()
    {
        list($commodity, $batch, $orderUnsufficiency) = $this->prepareOrderData();
        $batch->delete();
        // 因为没有库存，所以 tryLockStockSufficiency 返回空数组
        $this->assertEmpty($orderUnsufficiency->tryLockStockSufficiency());

        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, OutboundOrder::class);
        $job->handle();

        // stock_sufficiency 应当为 false
        $this->assertEquals(false, $orderUnsufficiency->refresh()->stock_sufficiency);
    }

    /**
     * 测试：tryLockStockSufficiency 返回空数组的情况，大宗
     */
    public function testHandleWhileTryLockStockSufficiencyReturnEmptyArrayBulk()
    {
        list($bulk, $batch, $orderUnsufficiency) = $this->prepareBulkOrderData();
        $batch->delete();
        // 因为没有库存，所以 tryLockStockSufficiency 返回空数组
        $this->assertEmpty($orderUnsufficiency->tryLockStockSufficiency());

        $job = new OrderLockJob([$orderUnsufficiency->id], $bulk, BulkOutboundOrder::class);
        $job->handle();

        // stock_sufficiency 应当为 false
        $this->assertEquals(false, $orderUnsufficiency->refresh()->stock_sufficiency);
    }

    public function testHandleWhileRetryOrder()
    {
        \Queue::fake();
        list($commodity, $batch, $orderUnsufficiency) = $this->prepareOrderData();
        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, OutboundOrder::class);

        // errorCount 不为0，应当抛出一个异常
        $this->setPrivateValue($job, 'errorCount', 1);
        $this->expectException(LogicException::class);
        $job->handle();

        // 抛出异常后，应当会重试，所以会 push 一个 OrderLockJob
        \Queue::assertPushedOn('inventory_2', OrderLockJob::class);

        // 假设重试，应当正常运行
        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, OutboundOrder::class);
        $job->handle();
        $this->assertEquals(true, $orderUnsufficiency->refresh()->stock_sufficiency);
    }

    public function testHandleWhileRetryBulkOrder()
    {
        \Queue::fake();
        list($bulk, $batch, $orderUnsufficiency) = $this->prepareBulkOrderData();
        $job = new OrderLockJob([$orderUnsufficiency->id], $bulk, BulkOutboundOrder::class);

        // errorCount 不为0，应当抛出一个异常
        $this->setPrivateValue($job, 'errorCount', 1);
        $this->expectException(LogicException::class);
        $job->handle();

        // 抛出异常后，应当会重试，所以会 push 一个 OrderLockJob
        \Queue::assertPushedOn('inventory_2', OrderLockJob::class);

        // 假设重试，应当正常运行
        $job = new OrderLockJob([$orderUnsufficiency->id], $bulk, BulkOutboundOrder::class);
        $job->handle();
        $this->assertEquals(true, $orderUnsufficiency->refresh()->stock_sufficiency);
    }

    /**
     * @return array
     */
    public function prepareOrderData(): array
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'type' => WarehousesStorage::TYPE_BOX,
        ]);
        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'box_id' => factory(StorageBox::class)->create([
                'container_id' => $container->id,
            ])->id,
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
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $container->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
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
        return array($commodity, $batch, $orderUnsufficiency);
    }


    public function prepareBulkOrderData()
    {
        $bulk = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $container = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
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
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
        ]);
        $container->take_batch_id = $item->id;
        $container->take_batch_time = $item->put_on_at;
        $container->save();

        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $bulk->id,
            'warehouse_id' => $container->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        // 这个订单为缺货，应当分发到 OrderLockJob
        $orderUnsufficiency = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'warehouse_id' => 1,
            'stock_sufficiency' => false,
        ]);
        $orderUnsufficiency->changeState(BulkOutboundOrder::STATE_WAITING_FOR_SORT);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $orderUnsufficiency,
        ]);

        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $bulk->id,
            'count' => 1,
        ]);

        return array($bulk, $item, $orderUnsufficiency);
    }
}
