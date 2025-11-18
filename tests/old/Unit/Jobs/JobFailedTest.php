<?php

namespace Tests\old\Unit\Jobs;

use App\OrderAddress;
use App\OutboundOrder;
use App\Queues\JobFailed;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

class JobFailedTest extends FeatureTestCase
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
     * @group test-jobfailed
     */
    public function testQueueFailing()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->state = OutboundOrder::STATE_CHARGING;
        $order->save();

        Queue::fake();
        $queueJob = new \App\Jobs\ChargeJob($order);
        $exceptionMsg = "has been attempted too many times or run too long. The job may have previously timed out.";
        $exception = new  \Illuminate\Queue\MaxAttemptsExceededException($exceptionMsg);
        //构造个假queue job
        $syncQueue = new SyncQueue();
        $payload = $this->invokePrivateMethod($syncQueue, 'createPayload', [$queueJob, 'ChargeJob']);
        $queue = new SyncJob($this->app, $payload, "", "ChargeJob");
        $queue = new \Illuminate\Queue\Events\JobFailed("ChargeJob", $queue, $exception);
        //事件触发失败调用方法
        JobFailed::queueFailing($queue);

        //验证是否发送飞书
        $debugPath = storage_path('logs/debug.log');
        $this->assertFileExists($debugPath);
        $debugContent = file_get_contents($debugPath);
        $this->assertStringContainsString($exceptionMsg, $debugContent);

        //验证job有调用failed
        $order->refresh();
        $this->assertEquals(OutboundOrder::STATE_UNCHARGED, $order->state);
    }
}
