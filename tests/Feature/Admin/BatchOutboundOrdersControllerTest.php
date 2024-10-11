<?php

namespace Tests\Feature\Admin;

use App\BackendTask;
use App\BatchOutboundOrder;
use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Jobs\Kafka\AdminBatchOutboundOrderPrintLabels;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\OrderItem;
use App\OutboundOrder;
use APp\Services\BackendTask\BTaskAdminBatchOutboundOrderPrintLabels;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class BatchOutboundOrdersControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试没有批次ID传入的情况
     */
    public function testPrintLabelsNoId()
    {
        putenv("KAFKA_ENABLE=true");

        $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => []])
        )->assertStatus(422)->assertSeeText('no ids found');
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试批次ID不存在的情况
     */
    public function testPrintLabelsNoOrder()
    {
        putenv("KAFKA_ENABLE=true");
        $response = $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", [
                'ids' => [123],
            ])
        );
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '分拣批次不存在',
        ]);

    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试批次ID不存在的情况
     */
    public function testPrintLabelsNoImageUrlsFound()
    {
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $batchOutboundOrder = factory(BatchOutboundOrder::class)->create([]);
        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);

        $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [$batchOutboundOrder->id]])
        )->assertStatus(422)->assertSeeText('no image urls found');
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试批次ID不存在的情况
     */
    public function testPrintLabelsQueue()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $batchOutboundOrder = factory(BatchOutboundOrder::class)->create([]);


        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
            'label_image_url' => 'http://baidu.com/label-of-pdfs'
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);


        $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [$batchOutboundOrder->id]])
        )->assertStatus(200);

        Queue::assertPushedOn('file-service', AdminBatchOutboundOrderPrintLabels::class);

        $taskHash = hash('sha256', BTaskAdminBatchOutboundOrderPrintLabels::TYPE . join('|', [$batchOutboundOrder->id]));
        //检查是否存在同批次的后台任务
        $baskendTaskQuery = BackendTask::query();
        $baskendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);

        $taskCount = $baskendTaskQuery->count();
        $task = $baskendTaskQuery->first();

        $this->assertEquals(1, $taskCount);
        $this->assertNotNull($task->started_at);

        //测试强制重试
        $task->status = BackendTask::STATUS_ENDED;
        $task->save();

        $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [$batchOutboundOrder->id], 'retry' => $task->id])
        )->assertStatus(200);

        $baskendTaskQuery = BackendTask::query();
        $oldTask = $baskendTaskQuery->find($task->id);

        $this->assertNull($oldTask);
    }

    public function testConcurrency()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);
        $concurrency = BTaskAdminBatchOutboundOrderPrintLabels::$concurrency;
        for ($i = 0; $i <= $concurrency; $i++) {
            $batchOutboundOrder = factory(BatchOutboundOrder::class)->create([]);
            $outboundOrder = factory(OutboundOrder::class)->create([
                'batch_id' => $batchOutboundOrder->id,
                'label_image_url' => 'http://baidu.com/label-of-pdfs'
            ]);
            factory(OrderItem::class)->create([
                'orderable_id' => $outboundOrder->id,
            ]);
            $response = $this->adminSignIn()->get(
                route("admin.batch-outbound-orders.print-labels", ['ids' => [$batchOutboundOrder->id]])
            );
        }
        $response->assertStatus(200)
            ->assertSeeText('已有' . $concurrency . '个同类型任务在进行中，已达上限，请稍后再试。');
    }

    /**
     * 测试 PAC_SS 订单不能和其它渠道的订单一起创建批次
     */
    public function testPacSsUnique()
    {
        $batchOutboundOrder = factory(BatchOutboundOrder::class)->create([]);

        $userId = 80000;

        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'PAC_SS',
            'warehouse_id' => 1,
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->stock_sufficiency = true;
        $order1->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order1->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'UPS_GRD',
            'warehouse_id' => 1,
        ]);

        $order2->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order2->stock_sufficiency = true;
        $order2->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order2->id,
            'orderable_type' => OutboundOrder::class,
            // 'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.store",
                [
                    'ids' => [$order1->id, $order2->id],
                    'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
                ])
        )->assertStatus(422)->assertSeeText('PAC_SS \u81ea\u5b9a\u4e49\u6e20\u9053\u4e0d\u80fd\u548c\u5176\u5b83\u975e\u81ea\u5b9a\u4e49\u6e20\u9053\u8ba2\u5355\u4e00\u8d77\u5206\u62e3');
        // PAC_SS 自定义渠道不能和其它非自定义渠道订单一起分拣
    }

    /**
     * 测试多个PAC_SS订单可以一起创建批次
     */
    public function testPacSsMultiple()
    {
        $batchOutboundOrder = factory(BatchOutboundOrder::class)->create([]);

        $userId = 80000;

        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'PAC_SS',
            'warehouse_id' => 1,
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->stock_sufficiency = true;
        $order1->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order1->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'PAC_SS',
            'warehouse_id' => 1,
        ]);

        $order2->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order2->stock_sufficiency = true;
        $order2->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order2->id,
            'orderable_type' => OutboundOrder::class,
            // 'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.store",
                [
                    'ids' => [$order1->id, $order2->id],
                    'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
                ])
        )->assertStatus(200);
    }


    /**
     * 测试 ZIPTO_HD_LTL 渠道的订单不能和其它渠道的订单一起创建批次
     */
    public function testZiptoHdLtlUnique()
    {

        $batchOutboundOrder = factory(BatchOutboundOrder::class)->create([]);

        $userId = 80000;

        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'ZIPTO_HD_LTL',
            'warehouse_id' => 1,
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->stock_sufficiency = true;
        $order1->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order1->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'UPS_GRD',
            'warehouse_id' => 1,
        ]);

        $order2->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order2->stock_sufficiency = true;
        $order2->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order2->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.store", [
                'ids' => [$order1->id, $order2->id],
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
            ])
        )->assertStatus(422)->assertSeeText('ZIPTO_HD_LTL \u6e20\u9053\u4e0d\u80fd\u548c\u5176\u5b83\u6e20\u9053\u8ba2\u5355\u4e00\u8d77\u5206\u62e3');
        // ZIPTO_HD_LTL 渠道不能和其它渠道订单一起分拣
    }

    /**
     * 测试多个ZIPTO_HD_LTL订单一起创建批次
     */
    public function testZiptoHdLtlMultiple()
    {


        $batchOutboundOrder = factory(BatchOutboundOrder::class)->create([]);

        $userId = 80000;

        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'ZIPTO_HD_LTL',
            'warehouse_id' => 1,
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->stock_sufficiency = true;
        $order1->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order1->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'ZIPTO_HD_LTL',
            'warehouse_id' => 1,
        ]);

        $order2->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order2->stock_sufficiency = true;
        $order2->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order2->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.store", [
                'ids' => [$order1->id, $order2->id],
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
            ])
        )->assertStatus(200);
    }


    /**
     * 测试其它渠道可以混合创建分拣批次
     */
    public function testMixOtherChannels()
    {


        $batchOutboundOrder = factory(BatchOutboundOrder::class)->create([]);

        $userId = 80000;

        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'UPS_GRD',
            'warehouse_id' => 1,
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->stock_sufficiency = true;
        $order1->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order1->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'FedEx_GRD',
            'warehouse_id' => 1,
        ]);

        $order2->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order2->stock_sufficiency = true;
        $order2->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order2->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.store", [
                'ids' => [$order1->id, $order2->id],
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
            ])
        )->assertStatus(200);
    }


    /**
     * 测试在订单未打水印的情况下，应该无法创建订单，并且会分发一个打水印任务
     */
    public function testCreateBatchWithoutWatermark()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
        ]);
        $order->label_image_url = "/label-of-images/2023/10/label-image-of-3197-" . $order->orderId; //未打水印
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);
        \Queue::fake();
        $response = $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.store", [
                'ids' => [$order->id],
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
            ])
        );
        $response->assertStatus(422);
        $this->assertEquals($response->json('message'), "批次创建失败，订单 $order->orderId 正在打水印，请稍后再试");
        // 断言分发了一个打水印的 job
        \Queue::assertPushedOn('file-service', OutboundOrderLabelWatermark::class);

        // 假设是打了水印，则可以创建批次
        $order->label_image_url = "/label-of-pdfs/2023/10/5a88e506-16db-4b72-8666-e79d961e7e5b.pdf";
        $order->save();
        $response = $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.store", [
                'ids' => [$order->id],
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
            ])
        );
        $response->assertStatus(200);
    }

    /**
     * 测试小包创建分拣出库失败 - 提交机器人拣货失败的订单
     */
    public function testStoreRobotBatchOrderFail()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => $commodity->user_id,
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'robot_pick_failed_at' => Carbon::now()
        ]);
        $outboundOrder->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);

        $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.bulk-store"),
            ['ids' => [$outboundOrder->id], 'sortWith' => BatchOutboundOrder::SORT_WITH_ROBOT]
        )->assertStatus(422)
            //批次订单为机器人拣货失败订单 无法创建
            ->assertSee('\u6279\u6b21\u8ba2\u5355\u4e3a\u673a\u5668\u4eba\u62e3\u8d27\u5931\u8d25\u8ba2\u5355 \u65e0\u6cd5\u521b\u5efa');
    }

    /**
     * 测试大宗创建分拣出库(人工)
     */
    public function testBulkStoreBatchOrderSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bulkOutbound = factory(BulkOutboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
        ]);
        $bulkOutbound->changeState(BulkOutboundOrder::STATE_WAITING_FOR_SORT);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutbound->id
        ]);
        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'label_image_url' => "label-image-url",
        ]);
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'delivery_id' => $delivery->id,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => $bulkOutbound->warehouse_id,
            'commodity_id' => $bulkCommodity->id,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        Queue::fake();
        $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.bulk-store", ['ids' => [$bulkOutbound->id]])
        )->assertStatus(200)
            ->assertJsonFragment([
                'state' => BulkOutboundOrder::STATE_SORTING,
                'sort_with' => BatchOutboundOrder::SORT_WITH_MANUAL
            ]);
    }

    /**
     * 测试大宗创建分拣出库(机器人)
     */
    public function testBulkStoreRobotBatchOrderSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bulkOutbound = factory(BulkOutboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
        ]);
        $bulkOutbound->changeState(BulkOutboundOrder::STATE_WAITING_FOR_SORT);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutbound->id
        ]);
        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'label_image_url' => "label-image-url",
        ]);
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'delivery_id' => $delivery->id,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => $bulkOutbound->warehouse_id,
            'commodity_id' => $bulkCommodity->id,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        // 下架方案 - 校验储位ID是否可以使用机器人时使用
        $backlog = factory(WarehousesStorageCommoditiesBacklog::class)->make([
            'id' => $this->faker->unique()->randomNumber(),
            'source_id' => $bulkOutbound->id,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_ORDER,
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $bulkOutbound->warehouse_id,
            'status' => WarehousesStorageCommoditiesBacklog::STATUS_DRAFT,
            'count' => 1,
            'container_id' => 1,
            'batch_id' => 1,
            'warehouses_storages_id' => 1,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $backlog->saveQuietly();
        Queue::fake();
        $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.bulk-store"),
            ['ids' => [$bulkOutbound->id], 'sortWith' => BatchOutboundOrder::SORT_WITH_ROBOT]
        )->assertStatus(200)
            ->assertJsonFragment([
                'state' => BulkOutboundOrder::STATE_SORTING,
                'sort_with' => BatchOutboundOrder::SORT_WITH_ROBOT
            ]);
    }

    /**
     * 测试大宗创建分拣出库失败
     */
    public function testBulkStoreRobotBatchOrderFail()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bulkOutbound = factory(BulkOutboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'robot_pick_failed_at' => Carbon::now()
        ]);
        $bulkOutbound->changeState(BulkOutboundOrder::STATE_WAITING_FOR_SORT);

        $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.bulk-store"),
            ['ids' => [$bulkOutbound->id], 'sortWith' => BatchOutboundOrder::SORT_WITH_ROBOT]
        )->assertStatus(422)
            //批次订单为机器人拣货失败订单 无法创建
            ->assertSee('\u6279\u6b21\u8ba2\u5355\u4e3a\u673a\u5668\u4eba\u62e3\u8d27\u5931\u8d25\u8ba2\u5355 \u65e0\u6cd5\u521b\u5efa');
    }
}
