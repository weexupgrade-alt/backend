<?php

namespace Tests\Feature\Admin;

use App\BackendTask;
use App\Commodity;
use App\Jobs\Kafka\AdminBatchOutboundOrderPrintLabels;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Services\Business\BackendTask\BTaskAdminBatchOutboundOrderPrintLabels;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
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
        )->assertStatus(400)
        ->assertExactJson([
            'message' => 'ids 字段必须填写',
            'code'    => 400
        ]);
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
        $response->assertStatus(400);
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

        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);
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


    public function testBulkPrintLabels()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $BulkBatchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'bulk_print_state' => OutboundOrderPickingBatch::BULK_PRINT_SUCCESS,
        ]);

        $bulk = factory(Commodity::class)->create();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id' => $BulkBatchOutboundOrder->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $outboundOrder->items()->save(new OrderItem([
            'commodity_id' => $bulk->id,
            'count' => 2,
            'lock_status' => OrderItem::SKU_INSUFFINCIENCY,
        ]));
        $outboundOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
        $outboundOrder->save();

        $response = $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [$BulkBatchOutboundOrder->id]])
        );
        $response->assertStatus(200);

        Queue::assertPushedOn('file-service', AdminBatchOutboundOrderPrintLabels::class);

        $taskHash = hash('sha256', BTaskAdminBatchOutboundOrderPrintLabels::TYPE . join('|', [$BulkBatchOutboundOrder->id]));
        //检查是否存在同批次的后台任务
        $backendTaskQuery = BackendTask::query();
        $backendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);

        $taskCount = $backendTaskQuery->count();
        $task = $backendTaskQuery->first();

        $this->assertEquals(1, $taskCount);
        $this->assertNotNull($task->started_at);

        //测试强制重试
        $task->status = BackendTask::STATUS_ENDED;
        $task->save();

        $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [$BulkBatchOutboundOrder->id], 'retry' => $task->id])
        )->assertStatus(200);

        $backendTaskQuery = BackendTask::query();
        $oldTask = $backendTaskQuery->find($task->id);

        $this->assertNull($oldTask);
    }

    public function testBulkPrintLabelsExists()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $BulkBatchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'bulk_print_state' => OutboundOrderPickingBatch::BULK_PRINT_SUCCESS,
        ]);

        $bulk = factory(Commodity::class)->create();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id' => $BulkBatchOutboundOrder->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $outboundOrder->items()->save(new OrderItem([
            'commodity_id' => $bulk->id,
            'count' => 2,
            'lock_status' => OrderItem::SKU_INSUFFINCIENCY,
        ]));
        $outboundOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
        $outboundOrder->save();

        $response = $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [$BulkBatchOutboundOrder->id]])
        );
        $response->assertStatus(200);

        Queue::assertPushedOn('file-service', AdminBatchOutboundOrderPrintLabels::class);

        $taskHash = hash('sha256', BTaskAdminBatchOutboundOrderPrintLabels::TYPE . join('|', [$BulkBatchOutboundOrder->id]));
        //检查是否存在同批次的后台任务
        $backendTaskQuery = BackendTask::query();
        $backendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);
        $taskCount = $backendTaskQuery->count();
        $task = $backendTaskQuery->first();

        $this->assertEquals(1, $taskCount);
        $this->assertNotNull($task->started_at);
        $task->status = BackendTask::STATUS_ENDED;
        $task->save();
        $response = $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [$BulkBatchOutboundOrder->id]])
        );
        $response->assertStatus(200);

        $oldTask = $backendTaskQuery->find($backendTaskQuery->first()->id);
        $this->assertEquals(1, $backendTaskQuery->count());
        $this->assertNotNull($oldTask);
        $response->assertJson([
            'data' => [
                'task' => [
                    'params' => [
                        'taskHash' => $taskHash,
                    ],
                ],
            ],
        ]);
    }


    /**
     * @test
     * @group feature/unit-demo
     * 平台自提 和 代发，可以同时打印
     */
    public function testCanPrintBulkOrderAndOrder()
    {
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
        ]);
        $commodity = factory(Commodity::class)->create();

        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'         => 80000,
            'warehouse_id'    => 1,
            'batch_id'        => $batchOutboundOrder->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder->id,
            'commodity_id' => $commodity->id
        ]);
        $BulkBatchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create();
        $outboundOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
        $outboundOrder->save();

        // 创建大宗订单
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'         => 80000,
            'warehouse_id'    => 1,
            'batch_id'        => $BulkBatchOutboundOrder->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $bulkOrder->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $bulkOrder->id,
            'commodity_id' => $commodity->id
        ]);
        $bulkOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
        $bulkOrder->save();
        $response = $this->adminSignIn()->get(
            route(
                "admin.batch-outbound-orders.print-labels",
                ['ids' => [$batchOutboundOrder->id, $BulkBatchOutboundOrder->id]],
            )
        );
        $response->assertStatus(200);
    }

    /**
     * @test
     * @group feature/unit-demo
     * 重复打印标签如果不重试，应该返回已有任务
     */
    public function testTaskExists()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id'        => $batchOutboundOrder->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $outboundOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
        $outboundOrder->save();

        $this->adminSignIn()->get(
            route(
                "admin.batch-outbound-orders.print-labels",
                ['ids' => [$batchOutboundOrder->id]],
            )
        )->assertStatus(200);

        Queue::assertPushedOn(
            'file-service',
            AdminBatchOutboundOrderPrintLabels::class,
        );

        $taskHash = hash(
            'sha256',
            BTaskAdminBatchOutboundOrderPrintLabels::TYPE
            . $batchOutboundOrder->id,
        );
        $backendTaskQuery = BackendTask::whereJsonContains(
            'params',
            ['taskHash' => $taskHash],
        );

        $this->assertEquals(1, $backendTaskQuery->count());
        $this->assertNotNull($backendTaskQuery->first()->started_at);

        $backendTaskQuery->update(['status' => BackendTask::STATUS_ENDED]);

        $response = $this->adminSignIn()->get(
            route(
                "admin.batch-outbound-orders.print-labels",
                ['ids' => [$batchOutboundOrder->id]],
            ),
        )->assertStatus(200);

        $oldTask = $backendTaskQuery->find($backendTaskQuery->first()->id);
        $this->assertEquals(1, $backendTaskQuery->count());
        $this->assertNotNull($oldTask);
        $response->assertJson([
            'data' => [
                'task' => [
                    'params' => [
                        'taskHash' => $taskHash,
                    ],
                ],
            ],
        ]);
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

        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);

        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $outboundOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
        $outboundOrder->save();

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
            $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);
            $outboundOrder = factory(OutboundOrder::class)->create([
                'batch_id' => $batchOutboundOrder->id,
            ]);
            factory(OrderAddress::class)->create([
                'orderable_id' => $outboundOrder->id,
            ]);
            factory(OrderItem::class)->create([
                'orderable_id' => $outboundOrder->id,
            ]);
            $outboundOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
            $outboundOrder->save();
            $response = $this->adminSignIn()->get(
                route("admin.batch-outbound-orders.print-labels", ['ids' => [$batchOutboundOrder->id]])
            );
        }
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'error' => '已有' . $concurrency . '个同类型任务在进行中，已达上限，请稍后再试'
                ]
            ]);
    }

    /**
     * 测试 PAC_SS 订单不能和其它渠道的订单一起创建批次
     */
    public function testPacSsUnique()
    {
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);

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
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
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
            route(
                "admin.batch-outbound-orders.store",
                [
                    'ids' => [$order1->id, $order2->id],
                    'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
                ]
            )
        )->assertStatus(422)->assertSeeText('PAC_SS \u6e20\u9053\u4e0d\u80fd\u548c\u5176\u5b83\u6e20\u9053\u8ba2\u5355\u4e00\u8d77\u5206\u62e3');
        // PAC_SS 渠道不能和其它渠道订单一起分拣
    }

    /**
     * 测试多个PAC_SS订单可以一起创建批次
     */
    public function testPacSsMultiple()
    {
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);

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
            route(
                "admin.batch-outbound-orders.store",
                [
                    'ids' => [$order1->id, $order2->id],
                    'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
                ]
            )
        )->assertStatus(200);
    }


    /**
     * 测试 ZIPTO_HD_LTL 渠道的订单不能和其它渠道的订单一起创建批次
     */
    public function testZiptoHdLtlUnique()
    {

        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);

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
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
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


        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);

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


        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);

        $userId = 80000;

        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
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
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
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
     * 测试创建批次时频繁发起请求
     */
    public function testTooManyRequests()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
        ]);
        $lockKey = 'lock:batch_order_creating:' . md5(implode(',', [$order->id]));
        // 模拟所占用
        Cache::lock($lockKey, 10)->get();
        $response = $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.store", [
                'ids' => [$order->id],
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
            ])
        );
        $response->assertStatus(422);
        $this->assertEquals($response->json('message'), "请求过于频繁，请稍后再试");
    }

    /**
     * 测试刷新订单item_count - 异步处理
     * @test
     */
    public function testRefreshItemCountAsync()
    {
        // Mock Artisan::queue 来避免真正调用队列
        Artisan::shouldReceive('queue')
            ->once()
            ->with('update:item-count')
            ->andReturnNull();

        // 创建测试订单
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => OutboundOrder::STATE_WAITING_FOR_SORT, // 等待分拣状态
            'item_count' => 0, // 初始为0，需要更新
        ]);

        // 创建订单项
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);

        // 调用刷新接口
        $response = $this->adminSignIn()->post(
            route('admin.batch-outbound-orders.refresh-item-count')
        );
        $response->assertStatus(200);
    }

}

// @codingStandardsIgnoreEnd
