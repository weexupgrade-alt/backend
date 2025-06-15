<?php

namespace Tests\Feature\Models;

use App\BulkOutboundOrder;
use App\Commodity;
use App\InventoryLog;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderPickingBatch;
use App\PackingMaterial;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class BulkOutboundOrderTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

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
        $this->user = $user;
    }

    /**
     * 测试自动分箱
     */
    public function testSubBoxes()
    {
        $commodity = factory(Commodity::class)->create([
            'weight' => $this->faker->numberBetween(1, 100),
            'length' => $this->faker->numberBetween(1, 100),
            'width' => $this->faker->numberBetween(1, 100),
            'height' => $this->faker->numberBetween(1, 100),
            'user_id' => $this->user->id,
        ]);

        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER,
            'user_id' => $this->user->id,
        ]);

        $packageWeight = 88;

        //初始化2个包材, 设置包材的长宽高刚好比商品的长宽高大一点， 又略有差异
        factory(PackingMaterial::class)->create([
            'weight' => $packageWeight,
            'length' => $commodity->length + 1,
            'width' => $commodity->width + 2,
            'height' => $commodity->height + 3
        ]);
        factory(PackingMaterial::class)->create([
            'weight' => $packageWeight,
            'length' => $commodity->length + 4,
            'width' => $commodity->width + 5,
            'height' => $commodity->height + 6,
        ]);

        // 初始化订单商品
        $order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $order->subBoxes();

        // 分箱之后的 box 的 weight字段，应当等于商品的 weight + 包材的 weight
        $box = OutboundOrderDeliveryBox::latest()->first();
        if ($box->packing_material_id) {
            $this->assertEquals($commodity->weight + $packageWeight, $box->getAttributes()['weight']);
        } else {
            $this->assertEquals($commodity->weight, $box->getAttributes()['weight']);
        }
    }
    /**
     * 测试标记对应机器人任务完成
     */
    public function testMarkRobotTaskSuccess()
    {
        $order = factory(BulkOutboundOrder::class)->create();
        $robotTask = factory(RobotOrderJobTask::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => BulkOutboundOrder::class,
            'state' => RobotOrderJobTask::STATE_OUTBOUND
        ]);
        $this->assertEquals(BulkOutboundOrder::class, get_class($robotTask->orderable));
        $this->assertFalse($robotTask->refresh()->order_completed);
        $order->markRobotOrderJobTasks();
        $this->assertEquals(RobotOrderJobTask::STATE_COMPLETED, $robotTask->refresh()->state);
        $this->assertEquals(RobotOrderJob::STATE_COMPLETED, $robotTask->job->refresh()->state);
        $this->assertTrue($robotTask->refresh()->order_completed);
    }

    /**
     * 测试标记对应混合拣货任务完成
     */
    public function testMarkHybridPickingTaskSuccess()
    {
        $order = factory(BulkOutboundOrder::class)->create();
        $robotTask = factory(HybridPickingOrderJobTask::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => BulkOutboundOrder::class,
            'state' => HybridPickingOrderJobTask::STATE_OUTBOUND
        ]);
        $this->assertEquals(BulkOutboundOrder::class, get_class($robotTask->orderable));
        $this->assertFalse($robotTask->refresh()->order_completed);
        $order->markHybridPickingOrderJobTasks();
        $this->assertEquals(HybridPickingOrderJobTask::STATE_COMPLETED, $robotTask->refresh()->state);
        $this->assertEquals(HybridPickingOrderJob::STATE_COMPLETED, $robotTask->job->refresh()->state);
        $this->assertTrue($robotTask->refresh()->order_completed);
    }

    /**
     * 测试大宗作废取消机器人拣货作业
     */
    public function testBulkOutboundOrderDeleteAndCancelRobotOrderJob()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create();
        $bulkOutbound = factory(BulkOutboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'robot_pick_failed_at' => Carbon::now(),
            'batch_id' => $batchOutboundOrder->id,
        ]);
        $bulkOutbound->changeState(BulkOutboundOrder::STATE_SORTING);
        $robotTask = factory(RobotOrderJobTask::class)->create([
            'orderable_id' => $bulkOutbound->id,
            'orderable_type' => BulkOutboundOrder::class
        ]);
        $robotTask->state = RobotOrderJobTask::STATE_PROCESSING;
        $robotTask->save();
        $robotJob = $robotTask->job;
        $robotJob->state = RobotOrderJob::STATE_PROCESSING;
        $robotJob->save();
        Queue::fake();
        $bulkOutbound->delete();
        $this->assertEquals(RobotOrderJob::STATE_CANCELING_FROM_PROCESSING, $robotJob->refresh()->state);
    }

    /**
     * 测试扣减库存
     */
    public function testDeduceInventorySuccess()
    {
        $bulk = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        // 构造有货大宗订单
        /** @var BulkOutboundOrder $bulkOrder */
        $bulkOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'label_image_url' => 'http://www.baidu.com'
        ]);

        $bulkOrder->items()->create([
            'commodity_id' => $bulk->id,
            'count' => 2,
        ]);

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $bulk->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulk->id,
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
        ]);

        $item = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $bulk->id,
            'box_id' => factory(WarehouseStorageBox::class)->create([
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

        $bulkCommodityWarehouse = $bulk->commodityWarehouse(1);
        $bulkCommodityWarehouse->total_mounted_count = 100;
        $bulkCommodityWarehouse->save();


        $bulkOrder->runEvent('to_lock_and_sort');
        $bulkOrder->runEvent('accounting_inventory');
        $bulkOrder->changeState(BulkOutboundOrder::STATE_SORTED);
        $bulkOrder->deduceInventory();


        // 断言大宗库存
        $this->assertEquals(98, $item->refresh()->mounted_count);
        $this->assertEquals(98, $bulkCommodityWarehouse->refresh()->total_mounted_count);

        // 断言出库日志
        $log = WarehouseInventoryLog::query()
            ->where('commodity_id', $bulk->id)
            ->where('change_method', InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER)
            ->latest()
            ->first();
        $this->assertEquals(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE, $log->event);
        $this->assertEquals(2, $log->deduce_quantity);
        $this->assertEquals(100, $log->before_quantity);
        $this->assertEquals(98, $log->after_quantity);
        $this->assertEquals($bulk->user_id, $log->user_id);
    }
}
