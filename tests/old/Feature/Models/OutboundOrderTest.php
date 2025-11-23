<?php

namespace Tests\Feature\Models;

use App\Commodity;
use App\InventoryLog;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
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
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

class OutboundOrderTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * 测试 appendShowAttribute 方法
     * @group 111v
     */
    public function testOutboundOrderAppendShowAttribute()
    {
        $this->mockUserPanel([]);
        $order = factory(OutboundOrder::class)->create([
            'label_image_url' => '/label-of-pdfs/creat',
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id
        ]);

        $order = OutboundOrder::query()->find($order->id);
        $order->appendShowAttribute();

        // 断言此时 $order 中对应这些值
        $orderArr = $order->toArray();
        $this->assertArrayHasKey('isUserDefinedChannelOrder', $orderArr);
        $this->assertArrayHasKey('label', $orderArr);
        $this->assertArrayHasKey('trackUrl', $orderArr);
        $this->assertArrayHasKey('shipping_channel_detail', $orderArr);
        $this->assertArrayHasKey('items', $orderArr);
        $this->assertArrayHasKey('totalCountByWarehouse', $orderArr['items'][0]['commodity']);
        $this->assertArrayHasKey('otherSortingCount', $orderArr['items'][0]);

        // 测试不同情况下，label 属性的赋值
        $order->label_image_url = "/label-of-pdfs/hello";
        $order->appendShowAttribute();
        $this->assertNotNull($order->label);
        $this->assertEquals($order->label, $order->getLabelImageUrlAttribute());
        $this->assertNotNull($order->label_image_url);
        $this->assertEquals($order->label_image_url, $order->getLabelImageUrlAttribute());

        // 测试不同情况下，label 属性的赋值
        $order->label_image_url = "abc";
        $order->appendShowAttribute();
        $this->assertNotNull($order->label);
        $this->assertEquals($order->label, $order->getLabelImageUrlAttribute());
        $this->assertNotNull($order->label_image_url);
        $this->assertEquals($order->label_image_url, $order->getLabelImageUrlAttribute());

        Queue::fake();
        $response = $this->adminSignIn()->json('GET', route('images-to-pdf'), ['image-urls' => ['https://zipto-stage.oss-cn-hongkong.aliyuncs.com//commodities/2023/11/5f2baa62-0a03-41ed-a7fe-893d536e5ae1']]);
        $response->assertStatus(302);
    }


    /**
     * @return void
     * 当 stock_sufficiency 为 false 时, 应当能标记出 库存不足的 sku
     */
    public function testGetSortDetailWhileNotStockSufficiency()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'stock_sufficiency' => false,
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        $orderItem1 = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => factory(Commodity::class)->create([
                'user_id' => $this->user->id,
            ]),
            'count' => 11,
        ]);
        $orderItem2 = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => factory(Commodity::class)->create([
                'user_id' => $this->user->id,
            ]),
            'count' => 1,
        ]);
        // 库存100，sortingCount 100 ，则该 item 应当标记为缺货
        $this->prepareStorage($orderItem1->commodity, $order->warehouse_id, 100);
        // 库存100，sortingCount 90 ，则该 item 应当标记为有货
        $this->prepareStorage($orderItem2->commodity, $order->warehouse_id, 90);
        $order->getSortDetail();

        foreach ($order->items as $item) {
            if ($item->id == $orderItem1->id) {
                $this->assertEquals(OrderItem::SKU_INSUFFINCIENCY, $item->status);
            } else {
                $this->assertEquals(OrderItem::SKU_SUFFINCIENCY, $item->status);
            }
        }
    }

    /**
     * @param $commodity
     * @param mixed $order
     * @return void
     */
    public function prepareStorage($commodity, $warehouseId, $sortingCount): void
    {
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $warehouseId,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        $commodity->warehouses()->updateOrCreate([
            'warehouse_id' => $warehouseId,
        ], [
            'sorting_count' => $sortingCount
        ]);
    }


    /**
     * @return void
     * 测试更新产品实重的方法
     */
    public function testCalCommodityWeight()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 100,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 3,
        ]);

        // 1. 没有 actual_weight 的情况下，商品的重量不会更新
        $order->calCommodityWeight();
        $this->assertEquals(100, $commodity->refresh()->weight);

        // 2. 有实重，但浮动超过 30% 的情况下，商品的重量不会更新
        $order->actual_weight = 1000;
        $order->save();
        $order->calCommodityWeight();
        $this->assertEquals(100, $commodity->refresh()->weight);

        // 3. 有实重，但实重比原先的重量小的情况下，商品的重量不会更新
        $order->actual_weight = 270;
        $order->save();
        $order->calCommodityWeight();
        $this->assertEquals(100, $commodity->refresh()->weight);

        // 4. 有实重，浮动在 30% 以内，且实重比原先的重量大的情况下，商品的重量会更新
        $order->actual_weight = 330;
        $order->save();
        $order->calCommodityWeight();
        $this->assertEquals(round(330 / 3, 2), $commodity->refresh()->weight);
    }

    /**
     * 测试有效的订单号格式
     */
    public function testValidOrderIdSuccess()
    {
        $orderIds = [
            'O123456789012345',
            'B123456789012345',
            'O1234567890123456',
            'B1234567890123456',
            'O000000000000001',
            'B000000000000001',
            'O9999999999999999',
            'B9999999999999999',
        ];

        foreach ($orderIds as $orderId) {
            $this->assertEquals(1, OutboundOrder::validOrderId($orderId));
        }
    }

    /**
     * 测试无效的订单号格式
     */
    public function testInvalidOrderIdSuccess()
    {
        $orderIds = [
            '',                    // 空字符串
            '123456789012345',     // 缺少O前缀
            'o123456789012345',    // 小写o前缀
            'O12345678901234',     // 只有14位数字
            'O12345678901234567',  // 17位数字
            'O12345678901234A',    // 包含非数字字符
            'OX23456789012345',    // 包含非数字字符
            ' O123456789012345',   // 前导空格
            'O123456789012345 ',   // 尾随空格
            123456789012345,       // 数字类型
            'O12345',              // 太短
            'ORDER1234567890',     // 前缀太长
        ];

        foreach ($orderIds as $orderId) {
            $this->assertEquals(0, OutboundOrder::validOrderId($orderId));
        }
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

        $order = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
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
        $order = factory(OutboundOrder::class)->create();
        $robotTask = factory(RobotOrderJobTask::class)->create([
            'orderable_id' => $order->id,
            'state' => RobotOrderJobTask::STATE_OUTBOUND
        ]);
        $this->assertEquals(OutboundOrder::class, get_class($robotTask->orderable));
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
        $order = factory(OutboundOrder::class)->create();
        $robotTask = factory(HybridPickingOrderJobTask::class)->create([
            'orderable_id' => $order->id,
            'state' => HybridPickingOrderJobTask::STATE_OUTBOUND
        ]);
        $this->assertEquals(OutboundOrder::class, get_class($robotTask->orderable));
        $this->assertFalse($robotTask->refresh()->order_completed);
        $order->markHybridPickingOrderJobTasks();
        $this->assertEquals(HybridPickingOrderJobTask::STATE_COMPLETED, $robotTask->refresh()->state);
        $this->assertEquals(HybridPickingOrderJob::STATE_COMPLETED, $robotTask->job->refresh()->state);
        $this->assertTrue($robotTask->refresh()->order_completed);
    }

    /**
     * 测试作废取消机器人拣货作业
     */
    public function testOrderDeleteAndCancelRobotOrderJob()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create();
        $bulkOutbound = factory(OutboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'pick_failed_at' => Carbon::now(),
            'batch_id' => $batchOutboundOrder->id,
        ]);
        $bulkOutbound->changeState(OutboundOrder::STATE_SORTING);
        $robotTask = factory(RobotOrderJobTask::class)->create([
            'orderable_id' => $bulkOutbound->id,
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
        /** @var OutboundOrder $bulkOrder */
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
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


        $bulkOrder->runEvent('confirming');
        $bulkOrder->changeState(OutboundOrder::STATE_SORTED);
        $bulkOrder->deduceInventory();


        // 断言大宗库存
        $this->assertEquals(98, $item->refresh()->mounted_count);
        $this->assertEquals(98, $bulkCommodityWarehouse->refresh()->total_mounted_count);

        // 断言出库日志
        $log = WarehouseInventoryLog::query()
            ->where('commodity_id', $bulk->id)
            ->where('change_method', InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER)
            ->latest()
            ->first();
        $this->assertEquals(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE, $log->event);
        $this->assertEquals(2, $log->deduce_quantity);
        $this->assertEquals(100, $log->before_quantity);
        $this->assertEquals(98, $log->after_quantity);
        $this->assertEquals($bulk->user_id, $log->user_id);
    }
}
