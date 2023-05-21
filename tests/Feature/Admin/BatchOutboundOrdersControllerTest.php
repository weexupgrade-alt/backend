<?php

namespace Tests\Feature\Admin;

use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use App\OutboundOrder;
use App\BatchOutboundOrder;
use App\OrderItem;
use Illuminate\Support\Facades\Queue;
use App\Jobs\Kafka\AdminBatchOutboundOrderPrintLabels;
use App\BackendTask;
use APp\Services\BackendTask\BTaskAdminBatchOutboundOrderPrintLabels;

class BatchOutboundOrdersControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    /**
     * @test
     * @group feature/unit-demo
     * 测试没有批次ID传入的情况
     */
    public function testPrintLabelsNoId()
    {
        $this->seed(AdminUserSeeder::class);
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
        $this->seed(AdminUserSeeder::class);
        putenv("KAFKA_ENABLE=true");

        $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [123]])
        )->assertStatus(422)->assertSeeText('no orders found');
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试批次ID不存在的情况
     */
    public function testPrintLabelsNoImageUrlsFound()
    {
        $this->seed(AdminUserSeeder::class);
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
        $this->seed(AdminUserSeeder::class);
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
        $this->seed(AdminUserSeeder::class);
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
            $response =  $this->adminSignIn()->get(
                route("admin.batch-outbound-orders.print-labels", ['ids' => [$batchOutboundOrder->id]])
            );
        }
        $response->assertStatus(200)
            ->assertSeeText('已有' . $concurrency . '个同类型任务在进行中，已达上限，请稍后再试。');
    }
}
