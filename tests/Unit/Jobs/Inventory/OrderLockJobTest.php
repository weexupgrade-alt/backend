<?php

namespace Tests\Unit\Jobs\Inventory;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Jobs\Inventory\OrderLockJob;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Cache;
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

        $this->assertEquals(true, $orderUnsufficiency->refresh()->stock_sufficiency, $orderUnsufficiency->order_type);

        // 断言生成了 backlog
        $this->assertDatabaseHas('warehouse_storage_commodity_backlogs', [
            'source_id' => $orderUnsufficiency->id,
            'batch_id' => $batch->id,
            'count' => 1,
        ]);
    }

    public function testHandleWhileStockUnSuffiencyOrder()
    {
        list($commodity, $batch, $orderUnsufficiency) = $this->prepareOrderData();
        $batch->delete();

        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, null);
        $job->handle();

        $this->assertEquals(false, $orderUnsufficiency->refresh()->stock_sufficiency);

        // 没有生成 backlog
        $this->assertDatabaseMissing('warehouse_storage_commodity_backlogs', [
            'source_id' => $orderUnsufficiency->id,
        ]);
    }

    public function testHandleWhileTryLockItemsExceptionOrder()
    {
        list($commodity, $batch, $orderUnsufficiency) = $this->prepareOrderData();

        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, null);

        // 这里先获得锁， 这样使 TryLockItems 异常
        $lock = Cache::lock($commodity->id . '-TRANSFER', 22);
        $lock->get();

        $job->handle();

        // 不会影响 stock_sufficiency
        $this->assertEquals(true, $orderUnsufficiency->refresh()->stock_sufficiency);

        // 但是不会生成 backlog
        $this->assertDatabaseMissing('warehouse_storage_commodity_backlogs', [
            'source_id' => $orderUnsufficiency->id,
        ]);
        $lock->release();
    }


    /**
     * 测试异常情况下
     */
    public function testHandleWhileExceptionOrder()
    {
        list($commodity, $batch, $orderUnsufficiency) = $this->prepareOrderData();
        Commodity::banByCommodityId($commodity->id);

        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, null);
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
        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, null);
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

        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, null);
        $job->handle();

        // stock_sufficiency 应当为 false
        $this->assertEquals(false, $orderUnsufficiency->refresh()->stock_sufficiency);
    }


    public function testHandleWhileRetryOrder()
    {
        \Queue::fake();
        list($commodity, $batch, $orderUnsufficiency) = $this->prepareOrderData();
        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, null);

        // errorCount 不为0，应当抛出一个异常
        $this->setPrivateValue($job, 'errorCount', 1);
        $this->expectException(LogicException::class);
        $job->handle();

        // 抛出异常后，应当会重试，所以会 push 一个 OrderLockJob
        \Queue::assertPushedOn('inventory_2', OrderLockJob::class);

        // 假设重试，应当正常运行
        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, null);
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

        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'type' => WarehouseStorage::TYPE_BOX,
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
        // 这个订单为缺货，应当分发到 OrderLockJob
        $orderUnsufficiency = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => '',
            'stock_sufficiency' => false,
            'order_type' =>  $this->faker->randomElement([
                OutboundOrder::TYPE_OUTBOUND_ORDER,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_CUSTOMER_LABEL,
            ])
        ]);
        $orderUnsufficiency->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $orderUnsufficiency['id'],
            'orderable_type' => $orderUnsufficiency->isBulkOrder() ? BulkOutboundOrder::class : OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        if ($orderUnsufficiency->isBulkOrder()) {
            $orderUnsufficiency = BulkOutboundOrder::find($orderUnsufficiency->id);
        }
        return array($commodity, $batch, $orderUnsufficiency);
    }
}
