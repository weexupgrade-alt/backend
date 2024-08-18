<?php

namespace Tests\Feature\Admin;

use AdminBulkOutboundOrderGetLabelsTest;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use App\OutboundOrder;
use App\BatchOutboundOrder;
use App\OrderItem;
use Illuminate\Support\Facades\Queue;
use App\Jobs\Kafka\AdminBulkOutboundOrderGetLabels;
use App\BackendTask;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\Jobs\Kafka\AdminBulkOutboundOrderPrintLabels;
use APp\Services\BackendTask\BTaskAdminBulkOutboundOrderPrintLabels;
use APp\Services\BackendTask\BTaskAdminBulkOutboundOrderGetLabels;

class BulkOutboundOrdersControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    /**
     * @test
     * @group feature/unit-demo
     * 测试没有批次ID传入的情况
     */
    public function testPrintLabelsNoIdFound()
    {
        $this->seed(AdminUserSeeder::class);
        putenv("KAFKA_ENABLE=true");

        $this->adminSignIn()->get(
            route("admin.bulk-outbound-orders.print-labels", ['ids' => ''])
        )->assertStatus(422)->assertSeeText('no ids found');
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试没有批次ID传入的情况
     */
    public function testPrintLabelsNoOrderFound()
    {
        $this->seed(AdminUserSeeder::class);
        putenv("KAFKA_ENABLE=true");

        $this->adminSignIn()->get(
            route("admin.bulk-outbound-orders.print-labels", ['ids' => '123'])
        )->assertStatus(422)->assertSeeText('no orders found');
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试没有批次ID传入的情况
     */
    public function testPrintLabelsQueue()
    {
        Queue::fake();

        $this->seed(AdminUserSeeder::class);

        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);


        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $bulkOutboundOrderDelivery->id,
            'label_image_url' => 'http://baidu.com/label-of-pdfs',
            'meta' => ['ups_label' => true]
        ]);

        $this->adminSignIn()->get(
            route("admin.bulk-outbound-orders.print-labels", ['ids' => $bulkOutboundOrder->id])
        )->assertStatus(200);
        Queue::assertPushedOn('file-service', AdminBulkOutboundOrderPrintLabels::class);

        $taskHash = hash('sha256', BTaskAdminBulkOutboundOrderPrintLabels::TYPE . $bulkOutboundOrder->id);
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
            route("admin.bulk-outbound-orders.print-labels", ['ids' => $bulkOutboundOrder->id, 'retry' => $task->id])
        )->assertStatus(200);

        $baskendTaskQuery = BackendTask::query();
        $oldTask = $baskendTaskQuery->find($task->id);

        $this->assertNull($oldTask);
    }

    /**
     * 测试找不到订单
     * @test
     * @group feature/admin
     */
    public function testGetLabelsNoOrderFound()
    {
        $this->seed(AdminUserSeeder::class);
        putenv("KAFKA_ENABLE=true");

        $this->adminSignIn()->get(
            route("admin.bulk-outbound-orders.get-labels", ['id' => 1])
        )->assertStatus(400)->assertSeeText('no order found');
    }

    /**
     * 测试找不到Label
     * @test
     * @group feature/admin
     */
    public function testGetLabelsNoLabelsFound()
    {
        $this->seed(AdminUserSeeder::class);

        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();

        $this->adminSignIn()->get(
            route("admin.bulk-outbound-orders.get-labels", ['id' => $bulkOutboundOrder->id])
        )->assertStatus(400)->assertSeeText('no labels found');
    }

    /**
     * 测试找不到Label
     * @test
     * @group feature/admin
     */
    public function testGetLabelsQueue()
    {
        Queue::fake();

        $this->seed(AdminUserSeeder::class);

        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);


        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $bulkOutboundOrderDelivery->id,
            'label_image_url' => 'http://baidu.com/label-of-pdfs',
            'meta' => ['ups_label' => true]
        ]);

        $this->adminSignIn()->get(
            route("admin.bulk-outbound-orders.get-labels", ['id' => $bulkOutboundOrder->id])
        )->assertStatus(200);
        Queue::assertPushedOn('file-service', AdminBulkOutboundOrderGetLabels::class);

        $taskHash = hash('sha256', BTaskAdminBulkOutboundOrderGetLabels::TYPE . $bulkOutboundOrder->id);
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
            route("admin.bulk-outbound-orders.get-labels", ['id' => $bulkOutboundOrder->id, 'retry' => $task->id])
        )->assertStatus(200);

        $baskendTaskQuery = BackendTask::query();
        $oldTask = $baskendTaskQuery->find($task->id);

        $this->assertNull($oldTask);
    }

    public function testConcurrency()
    {
        Queue::fake();
        $this->seed(AdminUserSeeder::class);
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);
        $concurrency = BTaskAdminBulkOutboundOrderPrintLabels::$concurrency;
        for ($i = 0; $i <= $concurrency; $i++) {
            $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
                'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD
            ]);
            $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $bulkOutboundOrder->id
            ]);
            factory(BulkOutboundOrderDeliveryBox::class)->create([
                'delivery_id' => $bulkOutboundOrderDelivery->id,
                'label_image_url' => 'http://baidu.com/label-of-pdfs',
                'meta' => ['ups_label' => true]
            ]);

            $response =  $this->adminSignIn()->get(
                route("admin.bulk-outbound-orders.print-labels", ['ids' => $bulkOutboundOrder->id])
            );
        }
        $response->assertStatus(200)
            ->assertSeeText('已有' . $concurrency . '个同类型任务在进行中，已达上限，请稍后再试。');
    }
}
