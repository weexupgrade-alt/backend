<?php

namespace Tests\Feature\Admin;

use App\BackendTask;
use App\OutboundOrder;
use App\Jobs\Kafka\AdminBulkOutboundOrderGetLabels;
use App\Jobs\Kafka\AdminBulkOutboundOrderPrintLabels;
use App\Services\Business\BackendTask\BTaskAdminBulkOutboundOrderGetLabels;
use App\Services\Business\BackendTask\BTaskAdminBulkOutboundOrderPrintLabels;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;
use App\Helper;

// @codingStandardsIgnoreStart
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
            route("admin.outbound-orders.print-labels", ['ids' => ''])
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
            route("admin.outbound-orders.print-labels", ['ids' => '123'])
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

        $bulkOutboundOrder = factory(Outboundorder::class)->create([
            'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
            'label_image_url' => 'http://baidu.com/label-of-pdfs',
        ]);

        $this->adminSignIn()->get(route("admin.outbound-orders.print-labels", [
            'ids' => $bulkOutboundOrder->id,
        ]))->assertStatus(200);

        Queue::assertPushedOn('file-service', AdminBulkOutboundOrderPrintLabels::class);

        $taskHash = hash('sha256', BTaskAdminBulkOutboundOrderPrintLabels::TYPE . $bulkOutboundOrder->id);
        //检查是否存在同批次的后台任务
        $baskendTaskQuery = BackendTask::query();
        $baskendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);

        $taskCount = $baskendTaskQuery->count();
        $task = $baskendTaskQuery->first();

        $this->assertEquals(1, $taskCount);
        $this->assertNotNull($task->started_at);

        // 测试不重试
        $params = array_merge($task->params, [
            'progress' => [
                'result' => 0,
            ],
        ]);

        $task->params = $params;
        $task->status = BackendTask::STATUS_ENDED;
        $task->save();

        $response = $this->adminSignIn()->get(
            route("admin.outbound-orders.print-labels", ['ids' => $bulkOutboundOrder->id])
        )->assertStatus(200);
        $response->assertSeeText('进度0%');

        //测试强制重试
        $task->status = BackendTask::STATUS_ENDED;
        $task->save();

        $this->adminSignIn()->get(
            route("admin.outbound-orders.print-labels", ['ids' => $bulkOutboundOrder->id, 'retry' => $task->id])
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
            route("admin.outbound-orders.get-labels", ['id' => 1])
        )->assertStatus(422)->assertSeeText('\u672a\u627e\u5230\u8ba2\u5355\u8bb0\u5f55');// 未找到订单记录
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

        $bulkOutboundOrder = factory(Outboundorder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);

        $response = $this->adminSignIn()->get(
            route("admin.outbound-orders.get-labels", ['id' => $bulkOutboundOrder->id])
        );
        $response->assertStatus(422)->assertSeeText('no labels found');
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

        $bulkOutboundOrder = factory(Outboundorder::class)->create([
            'order_type' =>  OutboundOrder::TYPE_BILL_TO_THIRD,
            'label_image_url' => 'label-of-pdfs/test-get-labels',
        ]);

        $testResponse = $this->adminSignIn()->get(
            route("admin.outbound-orders.get-labels", ['id' => $bulkOutboundOrder->id])
        );
        $testResponse->assertStatus(200);
        Queue::assertPushedOn('file-service', AdminBulkOutboundOrderGetLabels::class);
        $imageUrls = [Helper::ossUrl('label-of-pdfs/test-get-labels')];
        $taskHash = hash('sha256', BTaskAdminBulkOutboundOrderGetLabels::TYPE . implode('', $imageUrls));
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
            route("admin.outbound-orders.get-labels", ['id' => $bulkOutboundOrder->id, 'retry' => $task->id])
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
            $bulkOutboundOrder = factory(Outboundorder::class)->create([
                'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
                'label_image_url' => 'http://baidu.com/label-of-pdfs',
            ]);
            $response =  $this->adminSignIn()->get(
                route("admin.outbound-orders.print-labels", ['ids' => $bulkOutboundOrder->id])
            );
        }
        $response->assertStatus(200)
            ->assertSeeText('已有' . $concurrency . '个同类型任务在进行中，已达上限，请稍后再试');
    }
}

// @codingStandardsIgnoreEnd
